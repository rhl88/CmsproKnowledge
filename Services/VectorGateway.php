<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\ModelResolver;
use App\Apps\CmsproAibase\Services\RagService;
use App\Apps\CmsproAibase\Support\Ai;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * AI 基座 RAG 能力网关
 *
 * 知识库不重复实现向量引擎与余弦检索，只通过本网关调用 AI 基座 RagService：
 * - ingest：切分 + 向量化 + 写入 app_cmspro_aibase_vectors
 * - search：向量召回 + 可选重排
 * - buildContext：把检索片段拼装为提示词上下文
 * - forgetDocument / forgetCollection：清理文档或知识库向量
 *
 * 返回的容量标识（collection）由知识库表持有，消费方标识固定为 cmspro.knowledge。
 */
class VectorGateway
{
    public const CONSUMER = 'cmspro.knowledge';

    public const BIZ_DOCUMENT = 'knowledge_document';

    /**
     * AI 基座是否具备可用向量模型
     *
     * 不能只调用 Ai::available('embedding')：AI 基座的模型解析器在显式
     * model_id / model_key 未命中目标类型时会退化为不限类型匹配，若默认
     * 向量模型被误配成语言模型，会向 /embeddings 发送语言模型请求，
     * 上游返回「Protocol conversion is not supported」。这里二次校验解析
     * 结果的类型必须为 embedding，避免把语言模型当作向量模型使用。
     */
    public function available(): bool
    {
        if (! class_exists(Ai::class) || ! class_exists(RagService::class)) {
            return false;
        }

        try {
            if (! Ai::installed()) {
                return false;
            }

            if (! class_exists(ModelResolver::class) || ! class_exists(Model::class)) {
                return Ai::available('embedding');
            }

            $modelKey = trim((string) cmspro_knowledge_setting('embedding_model', ''));
            $model = app(ModelResolver::class)->tryResolve(Model::TYPE_EMBEDDING, 0, $modelKey);

            return $model !== null && $model->type === Model::TYPE_EMBEDDING;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * AI 基座不可用原因（供后台提示）
     */
    public function unavailableReason(): string
    {
        if (! class_exists(Ai::class) || ! class_exists(RagService::class)) {
            return '未安装「AI基座」应用，请先安装并启用 AI 基座，再配置向量模型。';
        }

        if (! Ai::installed()) {
            return '未安装或未启用「AI基座」应用，请在应用管理中安装并启用 AI 基座。';
        }

        if (! $this->available()) {
            return 'AI 基座未启用或尚未配置可用的向量模型（Embedding），请在「AI基座 - 模型管理」中添加并启用向量模型。';
        }

        return '';
    }

    public function ingest(string $content, array $options): int
    {
        return (int) $this->rag()->ingest($content, $options);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function search(string $query, array $options): array
    {
        return $this->rag()->search($query, $options);
    }

    public function buildContext(array $items, int $maxChars = 6000): string
    {
        return $this->rag()->buildContext($items, $maxChars);
    }

    /**
     * 删除单篇文档的向量片段（best effort）
     */
    public function forgetDocument(string $collection, string $documentKey, int $documentId): void
    {
        try {
            if (! class_exists(RagService::class)) {
                return;
            }

            $rag = $this->rag();
            if ($documentKey !== '') {
                $rag->forget($documentKey, $collection);
            }

            if ($documentId > 0) {
                $rag->forgetBiz(self::BIZ_DOCUMENT, $documentId, $collection);
            }
        } catch (\Throwable $e) {
            Log::warning('[cmspro.knowledge] 清理文档向量失败', [
                'collection' => $collection,
                'document_key' => $documentKey,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 删除整个知识库集合的向量片段（best effort）
     */
    public function forgetCollection(string $collection): void
    {
        try {
            $vectorClass = \App\Apps\CmsproAibase\Models\Vector::class;

            if (! class_exists($vectorClass) || ! Schema::hasTable('app_cmspro_aibase_vectors')) {
                return;
            }

            $vectorClass::where('collection', $collection)->delete();
        } catch (\Throwable $e) {
            Log::warning('[cmspro.knowledge] 清理知识库向量失败', [
                'collection' => $collection,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function rag(): RagService
    {
        return app(RagService::class);
    }
}