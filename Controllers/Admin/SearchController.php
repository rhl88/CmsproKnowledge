<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Services\KnowledgeBaseService;
use App\Apps\CmsproKnowledge\Services\KnowledgeChatService;
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;
use App\Apps\CmsproKnowledge\Services\ModelCatalog;
use App\Apps\CmsproKnowledge\Services\VectorGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 知识库检索测试
 *
 * 页面：检索测试（检索测试 / 对话测试 Tab）
 * 接口：执行检索、对话测试（真实调用 AI 基座语言模型与知识库机制）
 */
class SearchController
{
    use AdminApi;

    public function __construct(
        private readonly KnowledgeSearchService $searchService,
        private readonly KnowledgeBaseService $baseService,
        private readonly VectorGateway $gateway,
        private readonly KnowledgeChatService $chatService,
        private readonly ModelCatalog $modelCatalog
    ) {
    }

    public function index()
    {
        $this->guardPage('cmspro.knowledge.search.query');

        return view('cmspro.knowledge::Admin.search.index', [
            'bases' => $this->baseService->options(true),
            'defaultLimit' => max(1, min(20, (int) cmspro_knowledge_setting('default_limit', 5))),
            'aiAvailable' => $this->gateway->available(),
            'aiReason' => $this->gateway->unavailableReason(),
            'chatAiAvailable' => $this->chatService->aiAvailable(),
            'chatAiReason' => $this->chatService->aiUnavailableReason(),
            'chatModels' => $this->modelCatalog->options('language', 'AI 基座默认模型'),
        ]);
    }

    public function query(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.search.query')) {
            return $this->deny();
        }

        $query = trim((string) $request->input('query', ''));
        if ($query === '') {
            return $this->fail('请输入检索内容');
        }

        $kbIds = $this->parseKbIds($request->input('kb_ids', []));

        $options = [];
        if ($request->filled('limit')) {
            $options['limit'] = (int) $request->input('limit');
        }
        if ($request->filled('min_score')) {
            $options['min_score'] = (float) $request->input('min_score');
        }
        if ($request->has('rerank')) {
            $options['rerank'] = filter_var($request->input('rerank'), FILTER_VALIDATE_BOOLEAN);
        }

        $mode = (string) $request->input('mode', KnowledgeSearchService::MODE_AUTO);
        if (! in_array($mode, [KnowledgeSearchService::MODE_AUTO, KnowledgeSearchService::MODE_KEYWORD], true)) {
            $mode = KnowledgeSearchService::MODE_AUTO;
        }
        $options['mode'] = $mode;

        try {
            $result = $this->searchService->search($query, $kbIds, $options);
            $message = $result['mode'] === 'keyword' ? '检索完成（关键词模式）' : '检索完成';

            return $this->ok($result, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage() !== '' ? $e->getMessage() : '检索失败', 40002);
        }
    }

    /**
     * 对话测试：真实调用 AI 基座语言模型，验证预检索 / 工具调用 / 普通对话效果
     */
    public function chat(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.search.query')) {
            return $this->deny();
        }

        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            return $this->fail('请输入要测试的问题');
        }

        $kbIds = $this->parseKbIds($request->input('kb_ids', []));
        $mode = (string) $request->input('mode', KnowledgeChatService::MODE_PREFETCH);
        $systemPrompt = mb_substr(trim((string) $request->input('system_prompt', '')), 0, 2000);
        $model = mb_substr(trim((string) $request->input('model', '')), 0, 100);

        $history = [];
        $rawHistory = $request->input('history', []);
        if (is_array($rawHistory)) {
            foreach (array_slice($rawHistory, -12) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $role = (string) ($item['role'] ?? '');
                $content = trim((string) ($item['content'] ?? ''));
                if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                    $history[] = ['role' => $role, 'content' => mb_substr($content, 0, 4000)];
                }
            }
        }

        try {
            $result = $this->chatService->chat($message, $kbIds, $mode, $history, $systemPrompt, $model);

            return $this->ok($result, '对话完成');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage() !== '' ? $e->getMessage() : '对话测试失败', 40002);
        }
    }

    /**
     * @param mixed $raw
     * @return array<int,int>
     */
    protected function parseKbIds(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $raw)));
        } elseif (is_int($raw)) {
            $raw = [$raw];
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $id): bool => $id > 0)));
    }
}