<?php

namespace App\Apps\CmsproKnowledge\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 知识库工具服务（供对话模型 Function Calling 与其它应用接入）
 *
 * 把知识库检索包装成标准的 OpenAI tools 定义 + 执行器：
 * - definition()：返回工具 schema（name = knowledge_search）
 * - run()：执行工具调用，返回适合回传给模型的精简结果（含 context）
 *
 * 工具本身不依赖向量模型：自动模式下由 KnowledgeSearchService 决定走向量或关键词检索。
 */
class KnowledgeToolService
{
    public const TOOL_NAME = 'knowledge_search';

    /**
     * 知识库应用数据表是否就绪（安装并迁移后即可用）
     */
    public function available(): bool
    {
        try {
            return Schema::hasTable('app_cmspro_knowledge_bases')
                && Schema::hasTable('app_cmspro_knowledge_documents');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 工具定义（OpenAI Function Calling 形状）
     *
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::TOOL_NAME,
                'description' => '检索 AI 知识库中的资料片段。当用户问题涉及产品说明、业务政策、常见问题、内部资料等需要依据资料回答的内容时调用；返回最相关的资料片段与可直接引用的上下文。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => '检索问题或关键词，尽量使用用户问题中的核心词',
                        ],
                        'kb_ids' => [
                            'type' => 'array',
                            'items' => ['type' => 'integer'],
                            'description' => '可选，限定检索的知识库 ID 列表；为空表示检索全部启用的知识库',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => '返回片段数量，范围 1-20，默认 5',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];
    }

    /**
     * 执行工具调用
     *
     * @param array<string,mixed> $arguments 模型返回的工具参数
     * @return array<string,mixed> 可 JSON 序列化、适合回传给模型的结果
     */
    public function run(string $name, array $arguments): array
    {
        if ($name !== self::TOOL_NAME) {
            throw new \InvalidArgumentException('未知的知识库工具：' . $name);
        }

        if (! $this->available()) {
            throw new \RuntimeException('AI 知识库应用未安装或数据表未初始化');
        }

        $query = trim((string) ($arguments['query'] ?? ''));
        if ($query === '') {
            throw new \InvalidArgumentException('缺少检索参数 query');
        }

        $rawKbIds = $arguments['kb_ids'] ?? [];
        if (! is_array($rawKbIds)) {
            $rawKbIds = [$rawKbIds];
        }
        $kbIds = array_values(array_unique(array_filter(array_map('intval', $rawKbIds), static fn ($id) => $id > 0)));

        $limit = (int) ($arguments['limit'] ?? cmspro_knowledge_setting('default_limit', 5));
        $limit = max(1, min(20, $limit));

        /** @var KnowledgeSearchService $searchService */
        $searchService = app(KnowledgeSearchService::class);
        $result = $searchService->search($query, $kbIds, ['limit' => $limit, 'mode' => KnowledgeSearchService::MODE_AUTO]);

        // 只回传模型需要的字段，避免把检索元数据全部塞进上下文
        $items = [];
        foreach (($result['items'] ?? []) as $item) {
            $items[] = [
                'title' => (string) ($item['title'] ?? ''),
                'content' => (string) ($item['content'] ?? ''),
                'score' => (float) ($item['score'] ?? 0),
                'kb_name' => (string) ($item['kb_name'] ?? ''),
                'match_type' => (string) ($item['match_type'] ?? ''),
            ];
        }

        return [
            'query' => $query,
            'count' => count($items),
            'mode' => (string) ($result['mode'] ?? ''),
            'fallback_reason' => (string) ($result['fallback_reason'] ?? ''),
            'items' => $items,
            'context' => (string) ($result['context'] ?? ''),
            'hint' => count($items) > 0
                ? '请优先依据 context 中的资料回答；资料未覆盖的内容请如实说明。'
                : '知识库未检索到相关资料，请基于通用知识回答并说明资料未覆盖。',
        ];
    }

    /**
     * 知识库下拉选项（id => 名称），供其它应用设置页使用
     *
     * @param string $current 当前已保存的知识库 ID（兼容不可用/已停用的历史值）
     * @return array<string,string>
     */
    public function kbOptions(string $current = ''): array
    {
        if (! $this->available()) {
            return ['' => '未安装 AI 知识库（全部启用知识库不可用）'];
        }

        $options = ['' => '全部启用知识库'];

        try {
            $rows = DB::table('app_cmspro_knowledge_bases')
                ->orderBy('id')
                ->get(['id', 'name', 'status']);

            foreach ($rows as $row) {
                $id = (string) $row->id;
                $name = trim((string) $row->name);
                $options[$id] = ($name !== '' ? $name : '知识库 #' . $id)
                    . ((int) $row->status !== 1 ? '（已停用）' : '');
            }
        } catch (\Throwable) {
            // 读取异常时保留默认选项，不阻塞调用方设置页
        }

        $current = trim($current);
        if ($current !== '' && ! isset($options[$current])) {
            $options[$current] = '知识库 #' . $current . '（当前配置，已不可用）';
        }

        return $options;
    }
}