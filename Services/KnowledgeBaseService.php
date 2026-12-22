<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * 知识库管理服务
 *
 * 负责知识库 CRUD、启停、下拉选项及文档/片段计数刷新。
 * 删除知识库时同步清理其全部文档记录与向量集合。
 */
class KnowledgeBaseService
{
    public function __construct(private readonly VectorGateway $gateway)
    {
    }

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = KnowledgeBase::query();

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%');
            });
        }

        $status = $filters['status'] ?? '';
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        return $query->orderBy('id', 'desc')->paginate($perPage);
    }

    public function find(int $id): ?KnowledgeBase
    {
        return KnowledgeBase::find($id);
    }

    public function create(array $data): KnowledgeBase
    {
        $name = $this->normalizeName($data['name'] ?? '');
        $description = $this->normalizeDescription($data['description'] ?? '');
        $status = (int) ($data['status'] ?? KnowledgeBase::STATUS_ENABLED) === KnowledgeBase::STATUS_ENABLED
            ? KnowledgeBase::STATUS_ENABLED
            : KnowledgeBase::STATUS_DISABLED;

        return KnowledgeBase::create([
            'name' => $name,
            'description' => $description,
            'collection' => $this->generateCollection(),
            'status' => $status,
            'document_count' => 0,
            'chunk_count' => 0,
        ]);
    }

    public function update(int $id, array $data): KnowledgeBase
    {
        $base = $this->find($id);
        if ($base === null) {
            throw new \InvalidArgumentException('知识库不存在');
        }

        $base->name = $this->normalizeName($data['name'] ?? $base->name);
        $base->description = $this->normalizeDescription($data['description'] ?? $base->description);

        if (array_key_exists('status', $data)) {
            $base->status = (int) $data['status'] === KnowledgeBase::STATUS_ENABLED
                ? KnowledgeBase::STATUS_ENABLED
                : KnowledgeBase::STATUS_DISABLED;
        }

        $base->save();

        return $base->refresh();
    }

    public function toggle(int $id): KnowledgeBase
    {
        $base = $this->find($id);
        if ($base === null) {
            throw new \InvalidArgumentException('知识库不存在');
        }

        $base->status = (int) $base->status === KnowledgeBase::STATUS_ENABLED
            ? KnowledgeBase::STATUS_DISABLED
            : KnowledgeBase::STATUS_ENABLED;
        $base->save();

        return $base->refresh();
    }

    public function delete(int $id): void
    {
        $base = $this->find($id);
        if ($base === null) {
            throw new \InvalidArgumentException('知识库不存在');
        }

        $this->gateway->forgetCollection($base->collection);
        KnowledgeDocument::where('kb_id', $base->id)->delete();
        $base->delete();
    }

    /**
     * 启用知识库选项（下拉框用）
     *
     * @return array<int,array{id:int,name:string,status:int}>
     */
    public function options(bool $onlyEnabled = false): array
    {
        $query = KnowledgeBase::query()->orderBy('id', 'desc');
        if ($onlyEnabled) {
            $query->where('status', KnowledgeBase::STATUS_ENABLED);
        }

        return $query->get(['id', 'name', 'status'])->map(static fn (KnowledgeBase $b) => [
            'id' => (int) $b->id,
            'name' => (string) $b->name,
            'status' => (int) $b->status,
        ])->all();
    }

    /**
     * 重新统计知识库的已索引文档数与片段数
     */
    public function refreshCounters(int $kbId): void
    {
        $base = KnowledgeBase::find($kbId);
        if ($base === null) {
            return;
        }

        $base->document_count = KnowledgeDocument::where('kb_id', $kbId)
            ->whereIn('status', [KnowledgeDocument::STATUS_READY, KnowledgeDocument::STATUS_KEYWORD])
            ->count();
        $base->chunk_count = (int) KnowledgeDocument::where('kb_id', $kbId)
            ->where('status', KnowledgeDocument::STATUS_READY)
            ->sum('chunk_count');
        $base->save();
    }

    protected function normalizeName(mixed $value): string
    {
        $name = trim((string) $value);
        if ($name === '') {
            throw new \InvalidArgumentException('请输入知识库名称');
        }

        if (mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('知识库名称不能超过 100 个字');
        }

        return $name;
    }

    protected function normalizeDescription(mixed $value): string
    {
        $description = trim((string) $value);
        if (mb_strlen($description) > 500) {
            throw new \InvalidArgumentException('知识库说明不能超过 500 个字');
        }

        return $description;
    }

    protected function generateCollection(): string
    {
        do {
            $collection = 'kb_' . Str::lower(Str::random(16));
        } while (KnowledgeBase::where('collection', $collection)->exists());

        return $collection;
    }
}