<?php

namespace App\Apps\CmsproKnowledge\Console\Commands;

use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use Illuminate\Console\Command;

/**
 * AI 知识库 · Markdown 文档定时同步命令
 *
 * 可由任务管理（cmspro.taskmgr）Artisan 任务调度执行。
 * 与内建调度不同：忽略「距上次同步是否满足频率」节流，但自动同步频率为「仅手动同步」时不执行。
 */
class MddocSyncCommand extends Command
{
    protected $signature = 'knowledge:mddoc-sync';

    protected $description = '按自动同步频率执行 Markdown 文档到 AI 知识库的同步';

    public function handle(MarkdownSyncService $service): int
    {
        $service->runScheduled(true, 240);
        $this->info('Markdown 文档同步任务执行完成');

        return self::SUCCESS;
    }
}