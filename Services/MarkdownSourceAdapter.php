<?php

namespace App\Apps\CmsproKnowledge\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Markdown 文档应用（CmsproMddoc）来源适配器
 *
 * 仅通过 CmsproMddoc 的 DocService 读取目录树与正文，不直接修改其文件；
 * 应用未安装/未启用时同步入口禁用，检索时保留知识库中已同步的快照。
 */
class MarkdownSourceAdapter
{
    public const APP_ID = 'cmspro.mddoc';

    /**
     * Markdown 文档应用是否已安装且启用
     */
    public function installed(): bool
    {
        if (! class_exists(\App\Apps\CmsproMddoc\Services\DocService::class)) {
            return false;
        }

        try {
            if (! Schema::hasTable('apps')) {
                return false;
            }

            return DB::table('apps')
                ->where('app_id', self::APP_ID)
                ->where('status', 1)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 列出全部 Markdown 文件相对路径（递归展开目录树）
     *
     * @return array<int,string>
     */
    public function listMarkdownFiles(): array
    {
        if (! class_exists(\App\Apps\CmsproMddoc\Services\DocService::class)) {
            return [];
        }

        try {
            $tree = app(\App\Apps\CmsproMddoc\Services\DocService::class)->getDirectoryTree('');
        } catch (\Throwable $e) {
            throw new \RuntimeException('读取 Markdown 文档目录树失败：' . $e->getMessage(), 0, $e);
        }

        $paths = [];
        $this->flattenTree(is_array($tree) ? $tree : [], $paths);
        sort($paths, SORT_STRING);

        return array_values(array_unique($paths));
    }

    /**
     * 读取 Markdown 文件正文
     */
    public function content(string $path): ?string
    {
        if (! class_exists(\App\Apps\CmsproMddoc\Services\DocService::class)) {
            return null;
        }

        try {
            $content = app(\App\Apps\CmsproMddoc\Services\DocService::class)->getFileContent($path);
        } catch (\Throwable) {
            return null;
        }

        return is_string($content) ? $content : null;
    }

    /**
     * 源文件是否存在且可读取
     */
    public function exists(string $path): bool
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || Str::contains($path, '..') || ! Str::endsWith($path, '.md')) {
            return false;
        }

        try {
            $basePath = trim((string) config('apps.cmspro.mddoc.storage_path', 'mddoc'), '/');

            return Storage::disk('local')->exists($basePath . '/' . $path);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 检索前判断来源是否仍可读取
     *
     * 文档应用未安装/停用时保留已同步快照，不因来源应用下线而清空检索结果；
     * 应用启用但文件读取不到（删除/重命名）时立即判定为源缺失。
     */
    public function sourceExists(string $path): bool
    {
        if (! $this->installed()) {
            return true;
        }

        return $this->exists($path);
    }

    /**
     * 从 Markdown 正文提取标题（首个一级标题），否则回退文件名
     */
    public function title(string $path, string $content): string
    {
        if (preg_match('/^#\s+(.+)$/m', $content, $match)) {
            $title = trim((string) $match[1]);
            if ($title !== '') {
                return mb_substr($title, 0, 200);
            }
        }

        $name = pathinfo($path, PATHINFO_FILENAME);
        $name = trim(str_replace(['-', '_'], ' ', (string) $name));

        return mb_substr($name !== '' ? $name : '未命名文档', 0, 200);
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     * @param array<int,string>              $paths
     */
    protected function flattenTree(array $nodes, array &$paths): void
    {
        foreach ($nodes as $node) {
            $type = (string) ($node['type'] ?? '');
            $path = (string) ($node['path'] ?? '');

            if ($type === 'file') {
                if ($path !== '' && Str::endsWith(strtolower($path), '.md')) {
                    $paths[] = $path;
                }
                continue;
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $this->flattenTree($node['children'], $paths);
            }
        }
    }
}