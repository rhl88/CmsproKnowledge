<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Services\KnowledgeBaseService;
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;
use App\Apps\CmsproKnowledge\Services\VectorGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 知识库检索测试
 *
 * 页面：检索测试
 * 接口：执行检索（返回片段列表、拼装上下文与耗时）
 */
class SearchController
{
    use AdminApi;

    public function __construct(
        private readonly KnowledgeSearchService $searchService,
        private readonly KnowledgeBaseService $baseService,
        private readonly VectorGateway $gateway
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

        $kbIds = $request->input('kb_ids', []);
        if (is_string($kbIds)) {
            $decoded = json_decode($kbIds, true);
            $kbIds = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $kbIds)));
        } elseif (is_int($kbIds) || is_string($kbIds)) {
            $kbIds = [$kbIds];
        }
        if (! is_array($kbIds)) {
            $kbIds = [];
        }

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
}