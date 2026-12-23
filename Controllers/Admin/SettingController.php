<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin;

use App\Apps\CmsproKnowledge\Controllers\Admin\Concerns\AdminApi;
use App\Apps\CmsproKnowledge\Services\ConnectorTaskService;
use App\Apps\CmsproKnowledge\Services\ContentSyncService;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use App\Apps\CmsproKnowledge\Services\ModelCatalog;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 应用设置
 *
 * 页面：检索设置（配置组 + 配置项，由 manifest.json 同步）
 * 接口：读取设置、保存设置
 */
class SettingController
{
    use AdminApi;

    private const ALLOWED_KEYS = [
        'embedding_model',
        'rerank_enabled',
        'chunk_size',
        'chunk_overlap',
        'default_limit',
    ];

    public function __construct(
        private readonly ModelCatalog $catalog,
        private readonly MarkdownSyncService $connector,
        private readonly ContentSyncService $contentConnector,
        private readonly ConnectorTaskService $connectorTasks
    ) {
    }

    public function index()
    {
        $this->guardPage('cmspro.knowledge.settings.manage');

        return view('cmspro.knowledge::Admin.settings.index', [
            'groupList' => $this->groupList(),
            'connectorPanel' => $this->connector->panelData(),
            'contentConnectorPanel' => $this->contentConnector->panelData(),
            'taskmgrInstalled' => $this->connectorTasks->available(),
        ]);
    }

    public function show(): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        $configs = [];
        foreach ($this->configItems() as $name => $item) {
            $configs[$name] = (string) ($item->value ?? '');
        }

        return $this->ok([
            'configs' => $configs,
            'groupList' => $this->groupList(),
            'connector' => $this->connector->panelData(),
            'content_connector' => $this->contentConnector->panelData(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        if (! $this->adminCan('cmspro.knowledge.settings.manage')) {
            return $this->deny();
        }

        $configs = $request->input('configs', []);
        if (is_string($configs)) {
            $decoded = json_decode($configs, true);
            $configs = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($configs)) {
            return $this->fail('配置数据格式不正确');
        }

        $items = [];
        foreach ($this->configItems() as $name => $item) {
            $items[$name] = $item;
        }

        if ($items === []) {
            return $this->fail('配置项尚未初始化，请重新安装或升级应用');
        }

        $normalized = [];

        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $configs)) {
                $normalized[$key] = (string) ($items[$key]->value ?? '');
                continue;
            }

            $value = trim((string) $configs[$key]);
            $normalized[$key] = $value;
        }

        // 向量模型：留空或选择 AI 基座当前启用的向量模型；保留原配置值不受模型下架影响
        $currentModel = (string) ($items['embedding_model']->value ?? '');
        $available = $this->catalog->embeddingOptions('');
        if ($normalized['embedding_model'] !== ''
            && ! isset($available[$normalized['embedding_model']])
            && $normalized['embedding_model'] !== $currentModel) {
            return $this->fail('选择的向量模型不可用，请刷新页面后重试');
        }

        $normalized['rerank_enabled'] = $normalized['rerank_enabled'] === '1' ? '1' : '0';

        $chunkSize = (int) $normalized['chunk_size'];
        if ($chunkSize < 100 || $chunkSize > 4000) {
            return $this->fail('切片长度需在 100 ~ 4000 之间');
        }
        $normalized['chunk_size'] = (string) $chunkSize;

        $overlap = (int) $normalized['chunk_overlap'];
        if ($overlap < 0 || $overlap > 500) {
            return $this->fail('片段重叠需在 0 ~ 500 之间');
        }
        $normalized['chunk_overlap'] = (string) $overlap;

        $limit = (int) $normalized['default_limit'];
        if ($limit < 1 || $limit > 20) {
            return $this->fail('召回数量需在 1 ~ 20 之间');
        }
        $normalized['default_limit'] = (string) $limit;

        foreach ($normalized as $key => $value) {
            if (isset($items[$key])) {
                $items[$key]->value = $value;
                $items[$key]->save();
            }
        }

        return $this->ok(['configs' => $normalized], '设置已保存');
    }

    /**
     * @return array<int,array{name:string,title:string,items:array<int,array<string,mixed>>}>
     */
    protected function groupList(): array
    {
        $groups = ConfigGroup::where('app_id', 'cmspro.knowledge')
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $groupList = [];

        foreach ($groups as $group) {
            $items = $group->items()
                ->where('status', 1)
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $rows = [];
            foreach ($items as $item) {
                $name = $this->itemName((string) $item->code);
                $value = (string) ($item->value ?? '');
                $options = is_array($item->options) ? $item->options : [];

                if ($name === 'embedding_model') {
                    $options = $this->catalog->embeddingOptions($value);
                }

                $rows[] = [
                    'name' => $name,
                    'title' => (string) $item->name,
                    'type' => (string) ($item->type ?: 'text'),
                    'value' => $value,
                    'options' => $options,
                    'tips' => (string) ($item->tips ?? ''),
                ];
            }

            $groupList[] = [
                'name' => (string) $group->code,
                'title' => (string) $group->name,
                'items' => $rows,
            ];
        }

        return $groupList;
    }

    /**
     * @return \Illuminate\Support\Collection<int,ConfigItem>
     */
    protected function configItems()
    {
        return ConfigItem::where('code', 'like', 'app_cmspro_knowledge_%')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->keyBy(fn (ConfigItem $item) => $this->itemName((string) $item->code));
    }

    protected function itemName(string $code): string
    {
        $prefix = 'app_cmspro_knowledge_';

        return str_starts_with($code, $prefix) ? substr($code, strlen($prefix)) : $code;
    }
}