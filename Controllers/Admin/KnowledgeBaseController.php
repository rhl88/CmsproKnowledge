<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Services\KnowledgeBaseService;
use App\Apps\CmsproKnowledge\Services\VectorGateway;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 知识库管理
 *
 * 页面：列表 / 新增 / 编辑
 * 接口：列表、下拉选项、详情、保存、启停、删除
 */
class KnowledgeBaseController
{
    use AdminApi;

    public function __construct(
        private readonly KnowledgeBaseService $service,
        private readonly VectorGateway $gateway
    ) {
    }

    public function index()
    {
        $this->guardPage('cmspro.knowledge.base.view');

        return view('cmspro.knowledge::Admin.bases.index', [
            'aiAvailable' => $this->gateway->available(),
            'aiReason' => $this->gateway->unavailableReason(),
        ]);
    }

    public function create()
    {
        $this->guardPage('cmspro.knowledge.base.create');

        return view('cmspro.knowledge::Admin.bases.form', [
            'base' => null,
        ]);
    }

    public function edit(int $id)
    {
        $this->guardPage('cmspro.knowledge.base.edit');

        $base = $this->service->find($id);
        if ($base === null) {
            abort(404, '知识库不存在');
        }

        return view('cmspro.knowledge::Admin.bases.form', [
            'base' => $base,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.view')) {
            return $this->deny();
        }

        $perPage = $this->perPage($request);
        $paginator = $this->service->paginate([
            'keyword' => $request->input('keyword', ''),
            'status' => $request->input('status', ''),
        ], $perPage);

        $items = collect($paginator->items())->map(function (KnowledgeBase $base) {
            return [
                'id' => (int) $base->id,
                'name' => (string) $base->name,
                'description' => (string) $base->description,
                'collection' => (string) $base->collection,
                'status' => (int) $base->status,
                'status_label' => $base->status_label,
                'document_count' => (int) $base->document_count,
                'chunk_count' => (int) $base->chunk_count,
                'create_time' => $base->create_time ? $base->create_time->format('Y-m-d H:i:s') : '',
                'update_time' => $base->update_time ? $base->update_time->format('Y-m-d H:i:s') : '',
            ];
        })->all();

        $rows = new LengthAwarePaginator(
            $items,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $request->url(), 'pageName' => 'page']
        );

        return response()->json(ApiResponse::paginate($rows));
    }

    public function options(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.view') && ! $this->adminCan('cmspro.knowledge.document.view')) {
            return $this->deny();
        }

        return $this->ok([
            'items' => $this->service->options((string) $request->input('only_enabled', '0') === '1'),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.view')) {
            return $this->deny();
        }

        $base = $this->service->find($id);
        if ($base === null) {
            return $this->fail('知识库不存在', 40401, 404);
        }

        return $this->ok([
            'id' => (int) $base->id,
            'name' => (string) $base->name,
            'description' => (string) $base->description,
            'collection' => (string) $base->collection,
            'status' => (int) $base->status,
            'status_label' => $base->status_label,
            'document_count' => (int) $base->document_count,
            'chunk_count' => (int) $base->chunk_count,
            'create_time' => $base->create_time ? $base->create_time->format('Y-m-d H:i:s') : '',
            'update_time' => $base->update_time ? $base->update_time->format('Y-m-d H:i:s') : '',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.create')) {
            return $this->deny();
        }

        try {
            $base = $this->service->create([
                'name' => $request->input('name', ''),
                'description' => $request->input('description', ''),
                'status' => $request->input('status', KnowledgeBase::STATUS_ENABLED),
            ]);

            return $this->ok($base, '知识库已创建');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.edit')) {
            return $this->deny();
        }

        try {
            $base = $this->service->update($id, [
                'name' => $request->input('name', ''),
                'description' => $request->input('description', ''),
                'status' => $request->input('status', KnowledgeBase::STATUS_ENABLED),
            ]);

            return $this->ok($base, '知识库已更新');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function toggle(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.edit')) {
            return $this->deny();
        }

        try {
            $base = $this->service->toggle($id);

            return $this->ok($base, (int) $base->status === KnowledgeBase::STATUS_ENABLED ? '知识库已启用' : '知识库已停用');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function destroy(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.base.delete')) {
            return $this->deny();
        }

        try {
            $this->service->delete($id);

            return $this->ok(null, '知识库已删除');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }
}