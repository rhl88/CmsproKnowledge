<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Services\ConnectorSchedule;
use App\Apps\CmsproKnowledge\Services\ConnectorTaskService;
use App\Apps\CmsproKnowledge\Services\ContentSyncService;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 外部数据连接器管理
 *
 * 页面设置页顶部「拓展功能」Tab 下对应子 Tab 调用：
 * - 读取连接器状态与映射规则（Markdown 文档 / 站点内容）
 * - 保存同步频率 / 映射目标
 * - 立即同步（每次处理一批，前端循环调用直至 done=true）
 */
class ConnectorController
{
    use AdminApi;

    public function __construct(
        private readonly MarkdownSyncService $markdownService,
        private readonly ContentSyncService $contentService,
        private readonly ConnectorTaskService $connectorTasks
    ) {
    }

    public function panel(): JsonResponse
    {
        return $this->panelOf($this->markdownService);
    }

    public function contentPanel(): JsonResponse
    {
        return $this->panelOf($this->contentService);
    }

    public function saveConfig(Request $request): JsonResponse
    {
        return $this->saveOf($this->markdownService, $request, 'Markdown 文档');
    }

    public function contentSaveConfig(Request $request): JsonResponse
    {
        return $this->saveOf($this->contentService, $request, '站点内容');
    }

    public function sync(): JsonResponse
    {
        return $this->syncOf($this->markdownService, 'Markdown 文档');
    }

    public function contentSync(): JsonResponse
    {
        return $this->syncOf($this->contentService, '站点内容');
    }

    public function markdownSyncSettings(): JsonResponse
    {
        return $this->syncSettingsOf($this->markdownService);
    }

    public function markdownSaveSyncSettings(Request $request): JsonResponse
    {
        return $this->saveSyncSettingsOf($this->markdownService, $request, 'Markdown 文档');
    }

    public function markdownTaskStatus(): JsonResponse
    {
        return $this->taskStatusOf(ConnectorTaskService::TYPE_MDDOC);
    }

    public function markdownRegisterTask(): JsonResponse
    {
        $connector = $this->markdownService->connector();

        return $this->registerTaskOf(
            ConnectorTaskService::TYPE_MDDOC,
            (int) $connector->sync_frequency,
            (string) ($connector->sync_time ?: ConnectorSchedule::DEFAULT_TIME),
            'Markdown 文档'
        );
    }

    public function contentSyncSettings(): JsonResponse
    {
        return $this->syncSettingsOf($this->contentService);
    }

    public function contentSaveSyncSettings(Request $request): JsonResponse
    {
        return $this->saveSyncSettingsOf($this->contentService, $request, '站点内容');
    }

    public function contentTaskStatus(): JsonResponse
    {
        return $this->taskStatusOf(ConnectorTaskService::TYPE_CONTENT);
    }

    public function contentRegisterTask(): JsonResponse
    {
        $connector = $this->contentService->connector();

        return $this->registerTaskOf(
            ConnectorTaskService::TYPE_CONTENT,
            (int) $connector->sync_frequency,
            (string) ($connector->sync_time ?: ConnectorSchedule::DEFAULT_TIME),
            '站点内容'
        );
    }

    private function syncSettingsOf(MarkdownSyncService|ContentSyncService $service): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        $connector = $service->connector();

        return $this->ok([
            'sync_interval_ms' => (int) ($connector->sync_interval_ms ?? 0),
        ]);
    }

    private function saveSyncSettingsOf(
        MarkdownSyncService|ContentSyncService $service,
        Request $request,
        string $label
    ): JsonResponse {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        try {
            $connector = $service->saveSyncRules([
                'sync_interval_ms' => $request->input('sync_interval_ms'),
            ]);

            return $this->ok([
                'sync_interval_ms' => (int) ($connector['sync_interval_ms'] ?? 0),
            ], '同步规则已保存');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 保存' . $label . '同步规则失败', ['error' => $e->getMessage()]);

            return $this->fail('保存同步规则失败：' . $e->getMessage(), 50001);
        }
    }

    private function taskStatusOf(string $type): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        try {
            return $this->ok($this->connectorTasks->status($type));
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 查询连接器定时任务状态失败', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return $this->fail('查询定时任务状态失败：' . $e->getMessage(), 50001);
        }
    }

    private function registerTaskOf(string $type, int $frequency, string $syncTime, string $label): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        try {
            $result = $this->connectorTasks->register($type, $frequency, $syncTime);

            return $this->ok([
                'registered' => true,
                'created' => $result['created'],
                'updated' => $result['updated'],
                'task' => $result['task'],
            ], $result['message']);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 40902);
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 注册' . $label . '定时任务失败', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return $this->fail('注册定时任务失败：' . $e->getMessage(), 50001);
        }
    }

    private function panelOf(MarkdownSyncService|ContentSyncService $service): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        return $this->ok($service->panelData());
    }

    private function saveOf(
        MarkdownSyncService|ContentSyncService $service,
        Request $request,
        string $label
    ): JsonResponse {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        $rules = $this->normalizeRules($request);

        try {
            $panel = $service->saveConfig([
                'sync_frequency' => (int) $request->input('sync_frequency', 0),
                'sync_time' => $request->input('sync_time'),
                'rules' => $rules,
            ]);

            return $this->ok($panel, '连接器配置已保存');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 保存' . $label . '连接器配置失败', ['error' => $e->getMessage()]);

            return $this->fail('保存连接器配置失败：' . $e->getMessage(), 50001);
        }
    }

    private function syncOf(
        MarkdownSyncService|ContentSyncService $service,
        string $label
    ): JsonResponse {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        try {
            $result = $service->runBatch();
            $done = ! empty($result['progress']['done']);
            $message = $done
                ? (string) ($result['connector']['last_sync_message'] ?? '同步完成')
                : '正在同步 ' . (int) $result['progress']['offset'] . ' / ' . (int) $result['progress']['total'];

            return $this->ok($result, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 40901);
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 手动同步' . $label . '失败', ['error' => $e->getMessage()]);

            return $this->fail('同步失败：' . $e->getMessage(), 50001);
        }
    }

    /**
     * @return array<int,mixed>
     */
    private function normalizeRules(Request $request): array
    {
        $rules = $request->input('rules', []);
        if (is_string($rules)) {
            $decoded = json_decode($rules, true);
            $rules = is_array($decoded) ? $decoded : [];
        }

        return is_array($rules) ? $rules : [];
    }
}