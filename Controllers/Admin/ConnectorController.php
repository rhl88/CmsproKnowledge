<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 外部文档连接器管理
 *
 * 页面设置页右侧「拓展功能」卡片调用：
 * - 读取连接器状态与映射规则
 * - 保存同步频率 / 映射目标
 * - 立即同步（每次处理一批，前端循环调用直至 done=true）
 */
class ConnectorController
{
    use AdminApi;

    public function __construct(private readonly MarkdownSyncService $syncService)
    {
    }

    public function panel(): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        return $this->ok($this->syncService->panelData());
    }

    public function saveConfig(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        $rules = $request->input('rules', []);
        if (is_string($rules)) {
            $decoded = json_decode($rules, true);
            $rules = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($rules)) {
            $rules = [];
        }

        try {
            $panel = $this->syncService->saveConfig([
                'sync_frequency' => (int) $request->input('sync_frequency', 0),
                'rules' => $rules,
            ]);

            return $this->ok($panel, '连接器配置已保存');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 保存连接器配置失败', ['error' => $e->getMessage()]);

            return $this->fail('保存连接器配置失败：' . $e->getMessage(), 50001);
        }
    }

    public function sync(): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        try {
            $result = $this->syncService->runBatch();
            $done = ! empty($result['progress']['done']);
            $message = $done
                ? (string) ($result['connector']['last_sync_message'] ?? '同步完成')
                : '正在同步 ' . (int) $result['progress']['offset'] . ' / ' . (int) $result['progress']['total'];

            return $this->ok($result, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 40901);
        } catch (\Throwable $e) {
            Log::error('[cmspro.knowledge] 手动同步 Markdown 文档失败', ['error' => $e->getMessage()]);

            return $this->fail('同步失败：' . $e->getMessage(), 50001);
        }
    }
}