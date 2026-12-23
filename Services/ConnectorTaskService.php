<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproTaskmgr\Models\Task;
use App\Apps\CmsproTaskmgr\Services\TaskService;
use App\Models\AppModel;
use Illuminate\Support\Facades\Log;

/**
 * 连接器「自动同步」注册到任务管理（cmspro.taskmgr）
 *
 * 每个连接器对应一个固定名称 + 固定 Artisan 命令的任务：
 * - Markdown 文档：knowledge:mddoc-sync
 * - 站点内容：knowledge:content-sync
 *
 * 任务的 Cron 表达式由连接器当前保存的自动同步频率换算；重复注册会更新已有任务的执行周期并重新启用。
 */
class ConnectorTaskService
{
    public const TYPE_MDDOC = 'mddoc';

    public const TYPE_CONTENT = 'content';

    /**
     * 自动同步频率（分钟）→ Cron 表达式
     */
    public const CRON_BY_FREQUENCY = [
        15 => '*/15 * * * *',
        60 => '0 * * * *',
        1440 => '0 0 * * *',
    ];

    protected const DEFINITIONS = [
        self::TYPE_MDDOC => [
            'name' => 'AI知识库-Markdown文档同步',
            'command' => 'knowledge:mddoc-sync',
            'timeout' => 300,
            'description' => 'AI 知识库：按「拓展功能 → Markdown 文档同步」中保存的自动同步频率执行同步，同步文档只读',
        ],
        self::TYPE_CONTENT => [
            'name' => 'AI知识库-站点内容同步',
            'command' => 'knowledge:content-sync',
            'timeout' => 300,
            'description' => 'AI 知识库：按「拓展功能 → 站点内容同步」中保存的自动同步频率执行同步，同步文档只读',
        ],
    ];

    /**
     * 任务管理应用是否已安装并可用
     */
    public function available(): bool
    {
        if (! class_exists(TaskService::class) || ! class_exists(Task::class)) {
            return false;
        }

        try {
            return AppModel::where('app_id', 'cmspro.taskmgr')
                ->installed()
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 查询连接器任务注册状态
     *
     * @return array<string,mixed>
     */
    public function status(string $type): array
    {
        $definition = $this->definition($type);
        $task = $this->find($type);

        return [
            'available' => $this->available(),
            'registered' => $task !== null,
            'task' => $task ? $this->taskRow($task) : null,
            'command' => $definition['command'],
        ];
    }

    /**
     * 注册或更新连接器的自动同步任务
     *
     * @return array{created:bool,updated:bool,task:array<string,mixed>,message:string}
     */
    public function register(string $type, int $frequency): array
    {
        $definition = $this->definition($type);

        if (! $this->available()) {
            throw new \RuntimeException('任务管理应用（cmspro.taskmgr）未安装或未启用，无法注册定时任务');
        }

        $cron = self::CRON_BY_FREQUENCY[$frequency] ?? null;
        if ($cron === null) {
            throw new \InvalidArgumentException('当前为仅手动同步，请先选择自动同步频率并保存配置后再注册到任务管理');
        }

        $payload = [
            'cron_expression' => $cron,
            'status' => Task::STATUS_ENABLED,
            'without_overlapping' => 1,
            'timeout' => $definition['timeout'],
            'description' => $definition['description'],
        ];

        $taskService = app(TaskService::class);
        $existing = $this->find($type);

        if ($existing !== null) {
            $changed = (string) $existing->cron_expression !== $cron
                || (int) $existing->status !== Task::STATUS_ENABLED;
            $task = $taskService->updateTask($existing, $payload);

            Log::info('[cmspro.knowledge] 连接器定时任务已更新', [
                'task_id' => $task->id,
                'type' => $type,
                'cron' => $cron,
            ]);

            return [
                'created' => false,
                'updated' => $changed,
                'task' => $this->taskRow($task),
                'message' => '定时任务已注册（任务ID：' . $task->id . '），执行周期：' . $cron,
            ];
        }

        $task = $taskService->createTask(array_merge([
            'name' => $definition['name'],
            'type' => Task::TYPE_ARTISAN,
            'command' => $definition['command'],
        ], $payload));

        Log::info('[cmspro.knowledge] 连接器定时任务已注册', [
            'task_id' => $task->id,
            'type' => $type,
            'cron' => $cron,
        ]);

        return [
            'created' => true,
            'updated' => false,
            'task' => $this->taskRow($task),
            'message' => '定时任务注册成功（任务ID：' . $task->id . '），执行周期：' . $cron,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    protected function definition(string $type): array
    {
        if (! isset(self::DEFINITIONS[$type])) {
            throw new \InvalidArgumentException('连接器类型不正确');
        }

        return self::DEFINITIONS[$type];
    }

    /**
     * 按固定任务名 + 命令查找任务
     */
    protected function find(string $type)
    {
        $definition = $this->definition($type);

        try {
            return Task::where('name', $definition['name'])
                ->where('command', $definition['command'])
                ->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<string,mixed>
     */
    protected function taskRow($task): array
    {
        return [
            'id' => (int) $task->id,
            'name' => (string) $task->name,
            'command' => (string) $task->command,
            'status' => (int) $task->status,
            'cron_expression' => (string) $task->cron_expression,
            'timeout' => (int) $task->timeout,
            'next_run_at' => $task->next_run_at ? $task->next_run_at->format('Y-m-d H:i:s') : '',
            'last_run_at' => $task->last_run_at ? $task->last_run_at->format('Y-m-d H:i:s') : '',
        ];
    }
}