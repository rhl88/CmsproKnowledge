<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;

/**
 * 知识库检索服务
 *
 * 复用 AI 基座 RagService 的向量召回与重排能力：
 * 1. 按知识库 collection 逐个调用 search（每个知识库检索一次）
 * 2. 合并结果按 score 倒序截断为 limit
 * 3. 补充知识库名称、文档 ID 等展示字段，并拼装 context 供上层 AI 应用直接使用
 */
class KnowledgeSearchService
{
    public function __construct(private readonly VectorGateway $gateway)
    {
    }

    /**
     * @param array<int,int|string> $kbIds
     * @param array<string,mixed> $options limit / min_score / rerank / max_context_chars
     * @return array{items:array<int,array<string,mixed>>,context:string,count:int,took_ms:int}
     */
    public function search(string $query, array $kbIds = [], array $options = []): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new \InvalidArgumentException('请输入检索内容');
        }

        $reason = $this->gateway->unavailableReason();
        if ($reason !== '' || ! $this->gateway->available()) {
            throw new \RuntimeException($reason !== '' ? $reason : 'AI 基座向量能力不可用');
        }

        $limit = (int) ($options['limit'] ?? cmspro_knowledge_setting('default_limit', 5));
        $limit = max(1, min(20, $limit));
        $minScore = max(0.0, min(1.0, (float) ($options['min_score'] ?? 0.0)));
        $rerank = array_key_exists('rerank', $options)
            ? (bool) $options['rerank']
            : (string) cmspro_knowledge_setting('rerank_enabled', '0') === '1';
        $maxContextChars = max(500, min(20000, (int) ($options['max_context_chars'] ?? 6000)));

        $bases = $this->resolveBases($kbIds);
        if ($bases === []) {
            return ['items' => [], 'context' => '', 'count' => 0, 'took_ms' => 0];
        }

        $started = microtime(true);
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
                ];
            }
        }

        usort($merged, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $items = array_slice($merged, 0, $limit);

        $context = $items === [] ? '' : $this->gateway->buildContext($items, $maxContextChars);

        return [
            'items' => $items,
            'context' => $context,
            'count' => count($items),
            'took_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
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