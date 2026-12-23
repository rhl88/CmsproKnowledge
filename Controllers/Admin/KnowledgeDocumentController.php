<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Services\KnowledgeBaseService;
use App\Apps\CmsproKnowledge\Services\KnowledgeDocumentService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 知识库文档管理
 *
 * 页面：文档列表 / 新增 / 编辑 / 上传
 * 接口：列表、详情、保存、文件上传、重新索引、删除
 */
class KnowledgeDocumentController
{
    use AdminApi;

    public function __construct(
        private readonly KnowledgeDocumentService $service,
        private readonly KnowledgeBaseService $baseService
    ) {
    }

    public function index(Request $request)
    {
        $this->guardPage('cmspro.knowledge.document.view');

        return view('cmspro.knowledge::Admin.documents.index', [
            'bases' => $this->baseService->options(false),
            'filterKbId' => (int) $request->input('kb_id', 0),
        ]);
    }

    public function create(Request $request)
    {
        $this->guardPage('cmspro.knowledge.document.create');

        return view('cmspro.knowledge::Admin.documents.form', [
            'document' => null,
            'bases' => $this->baseService->options(false),
            'defaultKbId' => (int) $request->input('kb_id', 0),
        ]);
    }

    public function edit(int $id)
    {
        $this->guardPage('cmspro.knowledge.document.edit');

        $document = $this->service->find($id);
        if ($document === null) {
            abort(404, '文档不存在');
        }

        return view('cmspro.knowledge::Admin.documents.form', [
            'document' => $document,
            'bases' => $this->baseService->options(false),
            'defaultKbId' => (int) $document->kb_id,
        ]);
    }

    public function uploadPage(Request $request)
    {
        $this->guardPage('cmspro.knowledge.document.create');

        return view('cmspro.knowledge::Admin.documents.upload', [
            'bases' => $this->baseService->options(false),
            'defaultKbId' => (int) $request->input('kb_id', 0),
            'allowedExtensions' => KnowledgeDocumentService::ALLOWED_EXTENSIONS,
            'maxFileBytes' => KnowledgeDocumentService::MAX_FILE_BYTES,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.view')) {
            return $this->deny();
        }

        $paginator = $this->service->paginate([
            'kb_id' => $request->input('kb_id', 0),
            'keyword' => $request->input('keyword', ''),
            'status' => $request->input('status', ''),
        ], $this->perPage($request));

        $rows = new LengthAwarePaginator(
            $this->service->presentRows($paginator),
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $request->url(), 'pageName' => 'page']
        );

        return response()->json(ApiResponse::paginate($rows));
    }

    public function show(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.view')) {
            return $this->deny();
        }

        $doc = $this->service->find($id);
        if ($doc === null) {
            return $this->fail('文档不存在', 40401, 404);
        }

        return $this->ok($this->presentDocument($doc));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.create')) {
            return $this->deny();
        }

        try {
            $doc = $this->service->create([
                'kb_id' => $request->input('kb_id', 0),
                'title' => $request->input('title', ''),
                'content' => $request->input('content', ''),
                'source_type' => KnowledgeDocument::SOURCE_TEXT,
            ]);

            return $this->ok($this->presentDocument($doc), $this->resultMessage($doc));
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function upload(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.create')) {
            return $this->deny();
        }

        $file = $request->file('file');
        if ($file === null || ! $file->isValid()) {
            return $this->fail('请选择要上传的文件');
        }

        if ((int) $file->getSize() > KnowledgeDocumentService::MAX_FILE_BYTES) {
            return $this->fail('文件大小不能超过 5MB');
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, KnowledgeDocumentService::ALLOWED_EXTENSIONS, true)) {
            return $this->fail('仅支持上传 ' . implode(' / ', KnowledgeDocumentService::ALLOWED_EXTENSIONS) . ' 格式的文本文件');
        }

        try {
            $raw = (string) file_get_contents($file->getRealPath());
            $doc = $this->service->createFromFile((int) $request->input('kb_id', 0), [
                'name' => (string) $file->getClientOriginalName(),
                'content' => $raw,
                'size' => (int) $file->getSize(),
            ]);

            return $this->ok($this->presentDocument($doc), $this->resultMessage($doc));
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.edit')) {
            return $this->deny();
        }

        $existing = $this->service->find($id);
        if ($existing === null) {
            return $this->fail('文档不存在', 40401, 404);
        }

        try {
            $doc = $this->service->update($id, [
                'kb_id' => $request->input('kb_id', $existing->kb_id),
                'title' => $request->input('title', $existing->title),
                'content' => $request->input('content', $existing->content),
            ]);

            return $this->ok($this->presentDocument($doc), $this->resultMessage($doc));
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function reindex(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.reindex')) {
            return $this->deny();
        }

        try {
            $doc = $this->service->reindex($id);

            return $this->ok($this->presentDocument($doc), $this->resultMessage($doc));
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function batchReindex(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.reindex')) {
            return $this->deny();
        }

        try {
            $result = $this->service->batchReindex(
                trim((string) $request->input('status', '')),
                (int) $request->input('after_id', 0),
                (int) $request->input('kb_id', 0),
                (int) $request->input('batch_size', 10)
            );

            $message = ! empty($result['done']) ? '批量索引完成' : '正在批量索引';

            return $this->ok($result, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('批量索引失败：' . $e->getMessage(), 50001);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.document.delete')) {
            return $this->deny();
        }

        try {
            $this->service->delete($id);

            return $this->ok(null, '文档已删除');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * @return array<string,mixed>
     */
    protected function presentDocument(KnowledgeDocument $doc): array
    {
        return [
            'id' => (int) $doc->id,
            'kb_id' => (int) $doc->kb_id,
            'title' => (string) $doc->title,
            'source_type' => (string) $doc->source_type,
            'source_label' => $doc->source_label,
            'file_name' => (string) $doc->file_name,
            'read_only' => $doc->isReadOnly(),
            'content' => (string) $doc->content,
            'status' => (string) $doc->status,
            'status_label' => $doc->status_label,
            'chunk_count' => (int) $doc->chunk_count,
            'char_count' => (int) $doc->char_count,
            'error_message' => (string) $doc->error_message,
            'last_index_at' => $doc->last_index_at ? $doc->last_index_at->format('Y-m-d H:i:s') : '',
            'create_time' => $doc->create_time ? $doc->create_time->format('Y-m-d H:i:s') : '',
            'update_time' => $doc->update_time ? $doc->update_time->format('Y-m-d H:i:s') : '',
        ];
    }

    protected function resultMessage(KnowledgeDocument $doc): string
    {
        if ($doc->status === KnowledgeDocument::STATUS_READY) {
            return '文档已保存并完成索引，共 ' . (int) $doc->chunk_count . ' 个片段';
        }

        if ($doc->status === KnowledgeDocument::STATUS_KEYWORD) {
            if (str_contains((string) $doc->error_message, '不支持 Embedding 协议')) {
                return '已降级为关键词检索：' . $doc->error_message;
            }

            return '文档已保存，未配置向量模型，已启用关键词检索';
        }

        return '文档已保存，但索引失败：' . ($doc->error_message !== '' ? $doc->error_message : '未知原因');
    }
}