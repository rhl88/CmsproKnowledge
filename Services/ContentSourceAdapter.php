<?php

namespace App\Apps\CmsproKnowledge\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 系统内容管理（contents）来源适配器
 *
 * 仅读取后台「内容管理」中的已发布内容与内容分类树，不直接修改内容数据；
 * 内容下线、删除或改为草稿后，检索与重连同步会自动判定为源缺失。
 */
class ContentSourceAdapter
{
    /**
     * 内容管理数据表是否可用
     */
    public function installed(): bool
    {
        try {
            return Schema::hasTable('contents') && Schema::hasTable('content_categories');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 读取内容分类并按树形顺序展开为「分类路径」列表
     *
     * @return array<int,array{id:int,parent_id:int,name:string,path:string}>
     */
    public function categories(): array
    {
        if (! $this->installed()) {
            return [];
        }

        try {
            $rows = DB::table('content_categories')
                ->orderBy('sort')
                ->orderBy('id')
                ->get(['id', 'parent_id', 'name'])
                ->all();
        } catch (\Throwable) {
            return [];
        }

        $children = [];
        $exists = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $parentId = (int) $row->parent_id;
            $exists[$id] = true;
            $children[$parentId][] = [
                'id' => $id,
                'parent_id' => $parentId,
                'name' => trim((string) $row->name) ?: ('分类 #' . $id),
            ];
        }

        $result = [];
        $visited = [];
        $walk = function (int $parentId, string $prefix) use (&$walk, &$result, &$visited, $children): void {
            foreach ($children[$parentId] ?? [] as $category) {
                $id = $category['id'];
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $path = $prefix !== '' ? $prefix . ' / ' . $category['name'] : $category['name'];
                $result[] = [
                    'id' => $id,
                    'parent_id' => (int) $category['parent_id'],
                    'name' => $category['name'],
                    'path' => $path,
                ];
                $walk($id, $path);
            }
        };
        $walk(0, '');

        // 父分类不存在的历史分类作为根分类补充，避免内容无法映射
        foreach ($rows as $row) {
            $id = (int) $row->id;
            if (isset($visited[$id])) {
                continue;
            }
            $name = trim((string) $row->name) ?: ('分类 #' . $id);
            $visited[$id] = true;
            $result[] = [
                'id' => $id,
                'parent_id' => (int) $row->parent_id,
                'name' => $name,
                'path' => $name,
            ];
            $walk($id, $name);
        }

        return $result;
    }

    /**
     * 读取顶层内容分类（按树形顺序，子分类内容跟随顶层分类映射）
     *
     * @return array<int,array{id:int,parent_id:int,name:string,path:string}>
     */
    public function topLevelCategories(): array
    {
        $categories = $this->categories();
        $ids = [];
        foreach ($categories as $category) {
            $ids[(int) $category['id']] = true;
        }

        return array_values(array_filter($categories, static function ($category) use ($ids) {
            $parentId = (int) ($category['parent_id'] ?? 0);

            return $parentId === 0 || ! isset($ids[$parentId]);
        }));
    }

    /**
     * 列出全部已发布内容（仅轻量字段，正文在同步单篇时再读取）
     *
     * @return array<int,array{id:int,category_id:int,title:string}>
     */
    public function publishedContents(): array
    {
        if (! $this->installed()) {
            return [];
        }

        try {
            return DB::table('contents')
                ->where('status', 1)
                ->orderBy('id')
                ->get(['id', 'category_id', 'title'])
                ->map(static fn ($row) => [
                    'id' => (int) $row->id,
                    'category_id' => (int) $row->category_id,
                    'title' => (string) $row->title,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * 读取单篇内容完整字段（仅已发布内容）
     *
     * @return object|null
     */
    public function findPublishedContent(int $id): ?object
    {
        if ($id <= 0 || ! $this->installed()) {
            return null;
        }

        try {
            return DB::table('contents')
                ->where('id', $id)
                ->where('status', 1)
                ->first(['id', 'category_id', 'title', 'content', 'summary', 'keywords', 'author', 'source']);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 检索前判断已同步的内容是否仍存在且为已发布状态
     *
     * 内容管理表不可用时保留已有快照，不因数据表异常清空检索结果。
     */
    public function sourceExistsByDocumentKey(string $documentKey): bool
    {
        if (! $this->installed()) {
            return true;
        }

        if (! preg_match('/^content_(\d+)$/', $documentKey, $match)) {
            return true;
        }

        try {
            return DB::table('contents')
                ->where('id', (int) $match[1])
                ->where('status', 1)
                ->exists();
        } catch (\Throwable) {
            return true;
        }
    }
}