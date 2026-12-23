<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;

/**
 * 知识库检索服务
 *
 * 检索策略：
 * 1. 自动模式（auto）：AI 基座向量能力可用时走向量检索（可选重排）；缺少向量模型或向量检索异常时自动降级为关键词检索
 * 2. 关键词模式（keyword）：直接按标题与正文关键词匹配知识库原文，不依赖向量模型
 *
 * 向量检索按知识库 collection 逐个调用 AI 基座 RagService，再合并结果按 score 倒序截断；
 * 关键词检索在应用层对候选文档评分并截取命中片段，返回结构与向量检索保持一致。
 */
class KnowledgeSearchService
{
    public const MODE_AUTO = 'auto';

    public const MODE_KEYWORD = 'keyword';

    /** 关键词检索单次最多扫描的候选文档数 */
    private const KEYWORD_CANDIDATE_LIMIT = 200;

    /** 关键词检索最多使用的词项数量 */
    private const KEYWORD_TERM_LIMIT = 16;

    /** 关键词检索每批加载正文的文档数，避免大文档一次性占满内存 */
    private const KEYWORD_DOC_CHUNK = 5;

    public function __construct(
        private readonly VectorGateway $gateway,
        private readonly MarkdownSourceAdapter $markdownSource,
        private readonly ContentSourceAdapter $contentSource
    ) {
    }

    /**
     * @param array<int,int|string> $kbIds
     * @param array<string,mixed> $options limit / min_score / rerank / mode / max_context_chars
     * @return array{items:array<int,array<string,mixed>>,context:string,count:int,took_ms:int,mode:string,fallback_reason:string,keyword_terms:array<int,string>}
     */
    public function search(string $query, array $kbIds = [], array $options = []): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new \InvalidArgumentException('请输入检索内容');
        }

        $limit = (int) ($options['limit'] ?? cmspro_knowledge_setting('default_limit', 5));
        $limit = max(1, min(20, $limit));
        $minScore = max(0.0, min(1.0, (float) ($options['min_score'] ?? 0.0)));
        $rerank = array_key_exists('rerank', $options)
            ? (bool) $options['rerank']
            : (string) cmspro_knowledge_setting('rerank_enabled', '0') === '1';
        $maxContextChars = max(500, min(20000, (int) ($options['max_context_chars'] ?? 6000)));
        $mode = (string) ($options['mode'] ?? self::MODE_AUTO);
        if (! in_array($mode, [self::MODE_AUTO, self::MODE_KEYWORD], true)) {
            $mode = self::MODE_AUTO;
        }

        $bases = $this->resolveBases($kbIds);
        if ($bases === []) {
            return [
                'items' => [],
                'context' => '',
                'count' => 0,
                'took_ms' => 0,
                'mode' => 'none',
                'fallback_reason' => '',
                'keyword_terms' => [],
            ];
        }

        $started = microtime(true);
        $fallbackReason = '';

        // 1. 向量检索（仅自动模式且 AI 基座向量能力可用时）
        if ($mode !== self::MODE_KEYWORD && $this->gateway->available()) {
            try {
                $items = $this->vectorSearch($query, $bases, $limit, $minScore, $rerank);
                $context = $items === [] ? '' : $this->gateway->buildContext($items, $maxContextChars);

                return [
                    'items' => $items,
                    'context' => $context,
                    'count' => count($items),
                    'took_ms' => (int) round((microtime(true) - $started) * 1000),
                    'mode' => 'vector',
                    'fallback_reason' => '',
                    'keyword_terms' => [],
                ];
            } catch (\Throwable $e) {
                $fallbackReason = '向量检索调用失败，已降级为关键词检索：' . $e->getMessage();
            }
        } elseif ($mode !== self::MODE_KEYWORD) {
            $reason = $this->gateway->unavailableReason();
            $fallbackReason = $reason !== '' ? $reason : '未配置可用向量模型，已自动降级为关键词检索';
        }

        // 2. 关键词检索（无向量模型 / 向量异常 / 显式指定关键词模式）
        $keywordTerms = $this->extractTerms($query);
        $items = $this->keywordSearch($query, $keywordTerms, $bases, $limit, $minScore);
        $context = $items === [] ? '' : $this->buildKeywordContext($items, $maxContextChars);

        return [
            'items' => $items,
            'context' => $context,
            'count' => count($items),
            'took_ms' => (int) round((microtime(true) - $started) * 1000),
            'mode' => 'keyword',
            'fallback_reason' => $fallbackReason,
            'keyword_terms' => $keywordTerms,
        ];
    }

    /**
     * 向量检索：逐知识库检索后合并排序
     *
     * @param array<int,KnowledgeBase> $bases
     * @return array<int,array<string,mixed>>
     */
    protected function vectorSearch(string $query, array $bases, int $limit, float $minScore, bool $rerank): array
    {
        $merged = [];
        $model = trim((string) cmspro_knowledge_setting('embedding_model', ''));

        foreach ($bases as $base) {
            $searchOptions = [
                'collection' => (string) $base->collection,
                'consumer' => VectorGateway::CONSUMER,
                'limit' => $limit,
                'min_score' => $minScore,
                'rerank' => $rerank,
            ];
            if ($model !== '') {
                $searchOptions['model'] = $model;
            }

            $results = $this->gateway->search($query, $searchOptions);
            foreach ($results as $item) {
                $docId = (int) ($item['biz_id'] ?? 0);
                $doc = $docId > 0 ? KnowledgeDocument::find($docId) : null;
                if (! $this->isDocumentSearchable($doc)) {
                    continue;
                }

                $merged[] = [
                    'content' => (string) ($item['content'] ?? ''),
                    'title' => (string) ($item['title'] ?? ''),
                    'score' => round((float) ($item['score'] ?? 0), 4),
                    'kb_id' => (int) $base->id,
                    'kb_name' => (string) $base->name,
                    'document_id' => $docId,
                    'biz_type' => (string) ($item['biz_type'] ?? ''),
                    'biz_id' => $docId,
                    'metadata' => is_array($item['metadata'] ?? null) ? $item['metadata'] : [],
                    'document_status' => $doc ? (string) $doc->status : '',
                    'match_type' => 'vector',
                ];
            }
        }

        usort($merged, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($merged, 0, $limit);
    }

    /**
     * 关键词检索：按标题与正文命中词项评分，不依赖 AI 基座
     *
     * @param array<int,string> $terms
     * @param array<int,KnowledgeBase> $bases
     * @return array<int,array<string,mixed>>
     */
    protected function keywordSearch(string $query, array $terms, array $bases, int $limit, float $minScore): array
    {
        if ($terms === []) {
            return [];
        }

        $kbIds = array_map(static fn (KnowledgeBase $base) => (int) $base->id, $bases);
        $kbMap = [];
        foreach ($bases as $base) {
            $kbMap[(int) $base->id] = $base;
        }

        // 先只取候选文档 ID（轻量且数量受限），避免一次把 200 篇大文档正文全部载入内存
        $candidateIds = KnowledgeDocument::whereIn('kb_id', $kbIds)
            ->where('status', '!=', KnowledgeDocument::STATUS_MISSING)
            ->where(function ($builder) use ($terms) {
                foreach ($terms as $term) {
                    $like = '%' . $this->escapeLike($term) . '%';
                    $builder->orWhere('title', 'like', $like)
                        ->orWhere('content', 'like', $like);
                }
            })
            ->orderByDesc('id')
            ->limit(self::KEYWORD_CANDIDATE_LIMIT)
            ->pluck('id')
            ->all();

        if ($candidateIds === []) {
            return [];
        }

        $items = [];
        $termCount = count($terms);

        // 分批加载正文并逐批扫描评分，单篇大文档只在当前批次内占用内存
        foreach (array_chunk($candidateIds, self::KEYWORD_DOC_CHUNK) as $chunkIds) {
            $docs = KnowledgeDocument::whereIn('id', $chunkIds)
                ->get(['id', 'kb_id', 'title', 'content', 'status', 'source_type', 'file_name', 'document_key']);

            foreach ($docs as $doc) {
                if (! $this->isDocumentSearchable($doc)) {
                    continue;
                }

                $titleLower = mb_strtolower((string) $doc->title);
                $contentLower = mb_strtolower((string) $doc->content);
                $matchedTerms = 0;
                $weightedHits = 0;
                $firstTerm = '';

                foreach ($terms as $term) {
                    $titleHits = mb_substr_count($titleLower, $term);
                    $contentHits = mb_substr_count($contentLower, $term);
                    if ($titleHits + $contentHits <= 0) {
                        continue;
                    }

                    $matchedTerms++;
                    $weightedHits += $titleHits * 3 + $contentHits;
                    if ($firstTerm === '') {
                        $firstTerm = $term;
                    }
                }

                if ($matchedTerms === 0) {
                    continue;
                }

                // 命中词项覆盖率 65% + 词频强度 35%，映射到 0~1 之间便于与向量分数统一展示
                $score = ($matchedTerms / $termCount) * 0.65 + min(1.0, $weightedHits / 8) * 0.35;
                $score = round(max(0.0, min(1.0, $score)), 4);

                if ($score < $minScore) {
                    continue;
                }

                $base = $kbMap[(int) $doc->kb_id];

                $items[] = [
                    'content' => $this->buildSnippet((string) $doc->content, $firstTerm !== '' ? $firstTerm : $query),
                    'title' => (string) $doc->title,
                    'score' => $score,
                    'kb_id' => (int) $base->id,
                    'kb_name' => (string) $base->name,
                    'document_id' => (int) $doc->id,
                    'biz_type' => VectorGateway::BIZ_DOCUMENT,
                    'biz_id' => (int) $doc->id,
                    'metadata' => ['kb_id' => (int) $base->id, 'match_type' => 'keyword'],
                    'document_status' => (string) $doc->status,
                    'match_type' => 'keyword',
                ];
            }

            unset($docs);
        }

        usort($items, static function ($a, $b) {
            if ($a['score'] === $b['score']) {
                return $b['document_id'] <=> $a['document_id'];
            }

            return $b['score'] <=> $a['score'];
        });

        return array_slice($items, 0, $limit);
    }

    /**
     * 关键词检索上下文拼装（与 AI 基座 buildContext 输出格式保持一致）
     *
     * @param array<int,array<string,mixed>> $items
     */
    protected function buildKeywordContext(array $items, int $maxChars): string
    {
        $parts = [];
        foreach ($items as $index => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $label = '[片段' . ($index + 1) . ']' . ($title !== '' ? ' ' . $title : '');
            $parts[] = $label . "\n" . trim((string) ($item['content'] ?? ''));
        }

        return mb_substr(implode("\n\n", $parts), 0, $maxChars);
    }

    /**
     * 提取关键词项：完整分段 + 中文二元组 + 去停用词
     *
     * @return array<int,string>
     */
    protected function extractTerms(string $query): array
    {
        $lower = mb_strtolower(trim($query));
        if ($lower === '') {
            return [];
        }

        $stopWords = [
            '如何', '怎么', '怎样', '什么', '是否', '可以', '能否', '请问', '一下', '这个', '那个',
            '我们', '你们', '他们', '以及', '或者', '然后', '但是', '因为', '所以', '如果', '就是',
            '的', '了', '吗', '呢', '吧', '啊', '是', '在', '有', '和', '与', '及', '请', '问', '我', '你',
        ];
        $stopMap = array_fill_keys($stopWords, true);

        $rawSegments = preg_split('/[\s\p{P}\p{S}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = [];

        foreach ($rawSegments as $segment) {
            $segment = trim($segment);
            $length = mb_strlen($segment);
            if ($segment === '' || $length > 40) {
                continue;
            }

            if (! isset($stopMap[$segment])) {
                $terms[$segment] = true;
            }

            if (preg_match('/\p{Han}/u', $segment) && $length >= 2) {
                for ($i = 0; $i < $length - 1; $i++) {
                    $bigram = mb_substr($segment, $i, 2);
                    if (! isset($stopMap[$bigram])) {
                        $terms[$bigram] = true;
                    }
                }
            }
        }

        $result = array_keys($terms);
        if ($result === []) {
            $result = [$lower];
        }

        return array_slice($result, 0, self::KEYWORD_TERM_LIMIT);
    }

    /**
     * 文档是否可参与检索：同步文档源缺失时立即排除
     */
    protected function isDocumentSearchable(?KnowledgeDocument $doc): bool
    {
        if ($doc === null) {
            return true;
        }

        if ((string) $doc->status === KnowledgeDocument::STATUS_MISSING) {
            return false;
        }

        if ((string) $doc->source_type === KnowledgeDocument::SOURCE_MDDOC
            && ! $this->markdownSource->sourceExists((string) $doc->file_name)) {
            return false;
        }

        if ((string) $doc->source_type === KnowledgeDocument::SOURCE_CONTENT
            && ! $this->contentSource->sourceExistsByDocumentKey((string) $doc->document_key)) {
            return false;
        }

        return true;
    }

    /**
     * 截取命中词附近的文本片段，避免把整篇长文塞进上下文
     */
    protected function buildSnippet(string $content, string $term): string
    {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        $maxLength = 360;
        if (mb_strlen($content) <= $maxLength) {
            return $content;
        }

        $lower = mb_strtolower($content);
        $position = $term !== '' ? mb_strpos($lower, mb_strtolower($term)) : false;
        if ($position === false) {
            return mb_substr($content, 0, $maxLength) . '…';
        }

        $start = max(0, $position - 80);
        $snippet = mb_substr($content, $start, $maxLength);

        return ($start > 0 ? '…' : '') . $snippet . ($start + $maxLength < mb_strlen($content) ? '…' : '');
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * 解析参与检索的知识库：显式指定时按指定顺序，否则取全部启用知识库
     *
     * @param array<int,int|string> $kbIds
     * @return array<int,KnowledgeBase>
     */
    protected function resolveBases(array $kbIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $kbIds), static fn ($id) => $id > 0)));

        if ($ids !== []) {
            return KnowledgeBase::whereIn('id', $ids)
                ->where('status', KnowledgeBase::STATUS_ENABLED)
                ->orderBy('id')
                ->get()
                ->all();
        }

        return KnowledgeBase::where('status', KnowledgeBase::STATUS_ENABLED)
            ->orderBy('id')
            ->limit(20)
            ->get()
            ->all();
    }
}