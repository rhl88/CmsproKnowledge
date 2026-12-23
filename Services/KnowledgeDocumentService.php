<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

/**
 * 知识库文档服务
 *
 * 负责文档 CRUD、文件文本解析、向量索引 / 重新索引、计数刷新。
 * 索引失败时保留文档原文并将状态标记为 failed，管理员修正 AI 基座后可一键重新索引。
 */
class KnowledgeDocumentService
{
    public const ALLOWED_EXTENSIONS = ['txt', 'md', 'markdown', 'csv', 'json'];

    public const MAX_FILE_BYTES = 5242880;

    /** 批量索引可选择的文档状态（all 表示全部可索引状态，不含源缺失） */
    public const BATCH_REINDEX_STATUSES = [
        'pending',
        'failed',
        'keyword',
        'ready',
        'all',
    ];

    /** 批量索引单批最多处理文档数 */
    public const BATCH_REINDEX_MAX_SIZE = 20;

    public function __construct(
        private readonly VectorGateway $gateway,
        private readonly KnowledgeBaseService $baseService,
        private readonly MarkdownSourceAdapter $markdownSource,
        private readonly ContentSourceAdapter $contentSource
    ) {
    }

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = KnowledgeDocument::query();

        $kbId = (int) ($filters['kb_id'] ?? 0);
        if ($kbId > 0) {
            $query->where('kb_id', $kbId);
        }

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where('title', 'like', '%' . $keyword . '%');
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query->orderBy('id', 'desc')->paginate($perPage);
    }

    /**
     * 构造带知识库名称与状态文案的列表行
     *
     * @return array<int,array<string,mixed>>
     */
    public function presentRows(LengthAwarePaginator $paginator): array
    {
        $kbIds = collect($paginator->items())->pluck('kb_id')->unique()->values()->all();
        $kbNames = KnowledgeBase::whereIn('id', $kbIds)->pluck('name', 'id')->all();

        return collect($paginator->items())->map(function (KnowledgeDocument $doc) use ($kbNames) {
            return [
                'id' => (int) $doc->id,
                'kb_id' => (int) $doc->kb_id,
                'kb_name' => (string) ($kbNames[$doc->kb_id] ?? ''),
                'title' => (string) $doc->title,
                'source_type' => (string) $doc->source_type,
                'source_label' => $doc->source_label,
                'file_name' => (string) $doc->file_name,
                'read_only' => $doc->isReadOnly(),
                'status' => (string) $doc->status,
                'status_label' => $doc->status_label,
                'chunk_count' => (int) $doc->chunk_count,
                'char_count' => (int) $doc->char_count,
                'error_message' => (string) $doc->error_message,
                'last_index_at' => $doc->last_index_at ? $doc->last_index_at->format('Y-m-d H:i:s') : '',
                'create_time' => $doc->create_time ? $doc->create_time->format('Y-m-d H:i:s') : '',
                'update_time' => $doc->update_time ? $doc->update_time->format('Y-m-d H:i:s') : '',
            ];
        })->all();
    }

    public function find(int $id): ?KnowledgeDocument
    {
        return KnowledgeDocument::find($id);
    }

    /**
     * 新建文档并尝试建立向量索引
     */
    public function create(array $data): KnowledgeDocument
    {
        $base = $this->resolveBase((int) ($data['kb_id'] ?? 0));
        $title = $this->normalizeTitle($data['title'] ?? '');
        $content = $this->normalizeContent($data['content'] ?? '');
        $sourceType = ($data['source_type'] ?? KnowledgeDocument::SOURCE_TEXT) === KnowledgeDocument::SOURCE_FILE
            ? KnowledgeDocument::SOURCE_FILE
            : KnowledgeDocument::SOURCE_TEXT;

        $doc = KnowledgeDocument::create([
            'kb_id' => $base->id,
            'title' => $title,
            'source_type' => $sourceType,
            'file_name' => mb_substr(trim((string) ($data['file_name'] ?? '')), 0, 255),
            'content' => $content,
            'content_hash' => hash('sha256', $content),
            'document_key' => $this->generateDocumentKey(),
            'status' => KnowledgeDocument::STATUS_PENDING,
            'chunk_count' => 0,
            'char_count' => mb_strlen($content),
            'error_message' => '',
        ]);

        return $this->indexDocument($doc);
    }

    /**
     * 更新文档：若切换知识库则清理旧集合向量，保存后重新索引
     */
    public function update(int $id, array $data): KnowledgeDocument
    {
        $doc = $this->find($id);
        if ($doc === null) {
            throw new \InvalidArgumentException('文档不存在');
        }

        if ($doc->isReadOnly()) {
            $sourceName = (string) $doc->source_type === KnowledgeDocument::SOURCE_CONTENT ? '内容管理' : 'Markdown 文档应用';
            throw new \InvalidArgumentException('同步文档为只读，请在' . $sourceName . '中修改后重新同步');
        }

        $oldKbId = (int) $doc->kb_id;
        $oldBase = KnowledgeBase::find($oldKbId);
        $newBase = $this->resolveBase((int) ($data['kb_id'] ?? $oldKbId));
        $title = $this->normalizeTitle($data['title'] ?? $doc->title);
        $content = $this->normalizeContent($data['content'] ?? $doc->content);

        $doc->kb_id = $newBase->id;
        $doc->title = $title;
        $doc->content = $content;
        $doc->content_hash = hash('sha256', $content);
        $doc->char_count = mb_strlen($content);
        $doc->save();

        if ($oldKbId !== (int) $newBase->id) {
            if ($oldBase !== null) {
                $this->gateway->forgetDocument($oldBase->collection, (string) $doc->document_key, (int) $doc->id);
            }
            $doc->chunk_count = 0;
            $doc->save();
        }

        $doc = $this->indexDocument($doc->refresh());

        if ($oldKbId !== (int) $newBase->id) {
            $this->baseService->refreshCounters($oldKbId);
        }

        return $doc;
    }

    /**
     * 强制重新索引
     */
    public function reindex(int $id): KnowledgeDocument
    {
        $doc = $this->find($id);
        if ($doc === null) {
            throw new \InvalidArgumentException('文档不存在');
        }

        if ($doc->isReadOnly()) {
            $missingMessage = '';
            if ((string) $doc->source_type === KnowledgeDocument::SOURCE_MDDOC
                && $this->markdownSource->installed()
                && ! $this->markdownSource->exists((string) $doc->file_name)) {
                $missingMessage = '源文档不存在或已重命名，请检查 Markdown 文档';
            } elseif ((string) $doc->source_type === KnowledgeDocument::SOURCE_CONTENT
                && $this->contentSource->installed()
                && ! $this->contentSource->sourceExistsByDocumentKey((string) $doc->document_key)) {
                $missingMessage = '源内容不存在、已下线或未发布，请检查内容管理';
            }

            if ($missingMessage !== '') {
                $base = KnowledgeBase::find($doc->kb_id);
                if ($base !== null) {
                    $this->gateway->forgetDocument($base->collection, (string) $doc->document_key, (int) $doc->id);
                }
                $doc->status = KnowledgeDocument::STATUS_MISSING;
                $doc->chunk_count = 0;
                $doc->error_message = $missingMessage;
                $doc->save();
                $this->baseService->refreshCounters((int) $doc->kb_id);

                throw new \InvalidArgumentException($missingMessage . '，已标记为源缺失');
            }
        }

        return $this->indexDocument($doc);
    }

    /**
     * 批量重建索引：按状态（可叠加知识库范围）游标分批处理
     *
     * 每批最多处理 batchSize 篇，返回本批统计、下一个游标与是否完成；
     * 单篇失败不中断整批，源缺失文档会由 reindex() 自动标记并计入失败说明。
     *
     * @param string $status pending / failed / keyword / ready / all
     * @return array<string,mixed>
     */
    public function batchReindex(string $status, int $afterId = 0, int $kbId = 0, int $batchSize = 10): array
    {
        $status = trim($status);
        if (! in_array($status, self::BATCH_REINDEX_STATUSES, true)) {
            throw new \InvalidArgumentException('请选择要索引的文档状态');
        }

        $afterId = max(0, $afterId);
        $kbId = max(0, $kbId);
        $batchSize = max(1, min(self::BATCH_REINDEX_MAX_SIZE, $batchSize));

        $total = $this->batchQuery($status, $kbId)->count();
        $docs = $this->batchQuery($status, $kbId)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($batchSize)
            ->get();

        $processed = 0;
        $indexed = 0;
        $keyword = 0;
        $failed = 0;
        $errors = [];
        $nextId = $afterId;

        foreach ($docs as $doc) {
            $nextId = (int) $doc->id;
            $processed++;

            try {
                $result = $this->reindex((int) $doc->id);
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = [
                    'id' => (int) $doc->id,
                    'title' => (string) $doc->title,
                    'message' => mb_substr($e->getMessage(), 0, 200),
                ];
                continue;
            }

            if ((string) $result->status === KnowledgeDocument::STATUS_READY) {
                $indexed++;
            } elseif ((string) $result->status === KnowledgeDocument::STATUS_KEYWORD) {
                $keyword++;
            } else {
                $failed++;
                $errors[] = [
                    'id' => (int) $doc->id,
                    'title' => (string) $doc->title,
                    'message' => mb_substr((string) $result->error_message !== '' ? (string) $result->error_message : '索引失败', 0, 200),
                ];
            }
        }

        $remaining = $this->batchQuery($status, $kbId)
            ->where('id', '>', $nextId)
            ->count();

        return [
            'status' => $status,
            'kb_id' => $kbId,
            'total' => $total,
            'batch_processed' => $processed,
            'indexed' => $indexed,
            'keyword' => $keyword,
            'failed' => $failed,
            'errors' => $errors,
            'next_id' => $nextId,
            'remaining' => $remaining,
            'done' => $remaining === 0,
        ];
    }

    /**
     * 批量索引筛选条件：默认排除 source_missing，避免无效重建
     */
    protected function batchQuery(string $status, int $kbId)
    {
        $query = KnowledgeDocument::query();
        if ($kbId > 0) {
            $query->where('kb_id', $kbId);
        }

        if ($status === 'all') {
            $query->whereIn('status', [
                KnowledgeDocument::STATUS_PENDING,
                KnowledgeDocument::STATUS_FAILED,
                KnowledgeDocument::STATUS_KEYWORD,
                KnowledgeDocument::STATUS_READY,
            ]);
        } else {
            $query->where('status', $status);
        }

        return $query;
    }

    public function delete(int $id): void
    {
        $doc = $this->find($id);
        if ($doc === null) {
            throw new \InvalidArgumentException('文档不存在');
        }

        if ($doc->isReadOnly()) {
            throw new \InvalidArgumentException('同步文档为只读，不允许在知识库中删除；源文档删除后同步会自动标记源缺失');
        }

        $base = KnowledgeBase::find($doc->kb_id);
        if ($base !== null) {
            $this->gateway->forgetDocument($base->collection, (string) $doc->document_key, (int) $doc->id);
        }

        $kbId = (int) $doc->kb_id;
        $doc->delete();
        $this->baseService->refreshCounters($kbId);
    }

    /**
     * 解析上传文件并创建文档
     *
     * @param array{name?:string,content?:string,size?:int} $file 已读取的文件信息
     */
    public function createFromFile(int $kbId, array $file): KnowledgeDocument
    {
        $base = $this->resolveBase($kbId);
        $fileName = trim((string) ($file['name'] ?? ''));
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new \InvalidArgumentException('仅支持上传 ' . implode(' / ', self::ALLOWED_EXTENSIONS) . ' 格式的文本文件');
        }

        $content = $this->extractText((string) ($file['content'] ?? ''));
        if ($content === '') {
            throw new \InvalidArgumentException('文件内容为空或无法解析为文本');
        }

        $title = trim(pathinfo($fileName, PATHINFO_FILENAME));
        if ($title === '') {
            $title = '未命名文档';
        }

        return $this->create([
            'kb_id' => $base->id,
            'title' => $title,
            'content' => $content,
            'source_type' => KnowledgeDocument::SOURCE_FILE,
            'file_name' => $fileName,
        ]);
    }

    /**
     * 执行向量索引（不抛出业务异常，失败写入文档状态与错误信息）
     */
    public function indexDocument(KnowledgeDocument $doc): KnowledgeDocument
    {
        $base = KnowledgeBase::find($doc->kb_id);

        if ($base === null) {
            return $this->markFailed($doc, '所属知识库不存在', 0);
        }

        $reason = $this->gateway->unavailableReason();
        if ($reason !== '' || ! $this->gateway->available()) {
            return $this->markKeyword($doc, $reason !== '' ? $reason : '未配置可用向量模型', (int) $base->id);
        }

        $doc->status = KnowledgeDocument::STATUS_PENDING;
        $doc->error_message = '';
        $doc->save();

        // 先清理旧片段，避免重新索引失败时检索返回过期内容
        $this->gateway->forgetDocument($base->collection, (string) $doc->document_key, (int) $doc->id);

        $options = [
            'collection' => (string) $base->collection,
            'consumer' => VectorGateway::CONSUMER,
            'biz_type' => VectorGateway::BIZ_DOCUMENT,
            'biz_id' => (int) $doc->id,
            'title' => (string) $doc->title,
            'document_key' => (string) $doc->document_key,
            'chunk_size' => (int) cmspro_knowledge_setting('chunk_size', 800),
            'overlap' => (int) cmspro_knowledge_setting('chunk_overlap', 100),
            'metadata' => ['kb_id' => (int) $base->id],
        ];

        $model = trim((string) cmspro_knowledge_setting('embedding_model', ''));
        if ($model !== '') {
            $options['model'] = $model;
        }

        try {
            $chunks = $this->gateway->ingest((string) $doc->content, $options);

            if ($chunks <= 0) {
                return $this->markFailed($doc, '文档未能切分出有效片段，请检查正文内容', (int) $base->id);
            }

            $doc->status = KnowledgeDocument::STATUS_READY;
            $doc->chunk_count = $chunks;
            $doc->char_count = mb_strlen((string) $doc->content);
            $doc->content_hash = hash('sha256', (string) $doc->content);
            $doc->error_message = '';
            $doc->last_index_at = now();
            $doc->save();

            $this->baseService->refreshCounters((int) $base->id);

            return $doc->refresh();
        } catch (\Throwable $e) {
            if ($this->isEmbeddingProtocolUnsupported($e)) {
                Log::warning('[cmspro.knowledge] 向量模型不支持 Embedding 协议，已降级关键词检索', [
                    'document_id' => $doc->id,
                    'kb_id' => $doc->kb_id,
                    'error' => $e->getMessage(),
                ]);

                return $this->markKeyword(
                    $doc,
                    '当前向量模型不支持 Embedding 协议，已降级为关键词检索（' . $e->getMessage() . '），请更换可用的向量模型。',
                    (int) $base->id
                );
            }

            Log::warning('[cmspro.knowledge] 文档索引失败', [
                'document_id' => $doc->id,
                'kb_id' => $doc->kb_id,
                'error' => $e->getMessage(),
            ]);

            return $this->markFailed($doc, $e->getMessage(), (int) $base->id);
        }
    }

    /**
     * 判断异常是否为向量模型协议不支持（如上游返回 Protocol conversion is not supported）
     *
     * 这类错误说明当前配置的模型不能执行 Embedding，而非临时网络抖动；
     * 与「未配置向量模型」一致降级为关键词检索，保证文档重建索引后仍可被检索命中。
     */
    protected function isEmbeddingProtocolUnsupported(\Throwable $e): bool
    {
        $message = mb_strtolower(trim($e->getMessage()));

        if ($message === '') {
            return false;
        }

        foreach ([
            'protocol conversion is not supported',
            'conversion is not supported',
            'embedding is not supported',
            'embeddings is not supported',
            'does not support embedding',
            'do not support embedding',
            '不支持协议转换',
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 未配置向量模型：文档进入关键词模式，原文可直接被关键词检索命中
     */
    protected function markKeyword(KnowledgeDocument $doc, string $message, int $kbId): KnowledgeDocument
    {
        $doc->status = KnowledgeDocument::STATUS_KEYWORD;
        $doc->chunk_count = 0;
        $doc->error_message = mb_substr(trim($message) !== '' ? trim($message) : '未配置可用向量模型，已启用关键词检索', 0, 500);
        $doc->last_index_at = now();
        $doc->save();

        if ($kbId > 0) {
            $this->baseService->refreshCounters($kbId);
        }

        return $doc->refresh();
    }

    protected function markFailed(KnowledgeDocument $doc, string $message, int $kbId): KnowledgeDocument
    {
        $doc->status = KnowledgeDocument::STATUS_FAILED;
        $doc->chunk_count = 0;
        $doc->error_message = mb_substr(trim($message) !== '' ? trim($message) : '索引失败', 0, 500);
        $doc->last_index_at = now();
        $doc->save();

        if ($kbId > 0) {
            $this->baseService->refreshCounters($kbId);
        }

        return $doc->refresh();
    }

    protected function resolveBase(int $kbId): KnowledgeBase
    {
        $base = KnowledgeBase::find($kbId);
        if ($base === null) {
            throw new \InvalidArgumentException('请选择有效的知识库');
        }

        return $base;
    }

    protected function normalizeTitle(mixed $value): string
    {
        $title = trim((string) $value);
        if ($title === '') {
            throw new \InvalidArgumentException('请输入文档标题');
        }

        if (mb_strlen($title) > 200) {
            throw new \InvalidArgumentException('文档标题不能超过 200 个字');
        }

        return $title;
    }

    protected function normalizeContent(mixed $value): string
    {
        $content = str_replace(["\r\n", "\r"], "\n", trim((string) $value));
        if ($content === '') {
            throw new \InvalidArgumentException('请输入文档正文');
        }

        return $content;
    }

    /**
     * 将不同格式的文件内容归一化为可读纯文本
     */
    protected function extractText(string $raw): string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        // JSON 文档按格式化字符串保留语义，不强行展开键路径
        return trim($raw);
    }

    protected function generateDocumentKey(): string
    {
        do {
            $key = 'kbdoc_' . bin2hex(random_bytes(10));
        } while (KnowledgeDocument::where('document_key', $key)->exists());

        return $key;
    }
}