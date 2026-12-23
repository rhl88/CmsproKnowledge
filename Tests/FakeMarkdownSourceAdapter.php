<?php

namespace App\Apps\CmsproKnowledge\Tests;

use App\Apps\CmsproKnowledge\Services\MarkdownSourceAdapter;

/**
 * Markdown 文档来源适配器测试替身
 */
class FakeMarkdownSourceAdapter extends MarkdownSourceAdapter
{
    public bool $installed = true;

    /** @var array<string,string> 相对路径 => Markdown 正文 */
    public array $files = [];

    public function installed(): bool
    {
        return $this->installed;
    }

    public function listMarkdownFiles(): array
    {
        $paths = array_keys($this->files);
        sort($paths, SORT_STRING);

        return $paths;
    }

    public function content(string $path): ?string
    {
        return $this->files[$path] ?? null;
    }

    public function exists(string $path): bool
    {
        return array_key_exists($path, $this->files);
    }
}