<?php

namespace App\Apps\CmsproKnowledge;

use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AI 知识库 · 安装 / 卸载 / 升级脚本
 *
 * 生命周期：
 * - install()   迁移兜底 → 配置三向同步
 * - upgrade()   迁移兜底 → 配置三向同步
 * - uninstall() 清理配置 → 回滚迁移（删表）
 *
 * 关键规范：
 * 1. 所有动作幂等，可重复执行
 * 2. 迁移兜底：glob 迁移文件手工 require + up()，并写 migrations 表去重
 * 3. 卸载走 rollbackMigrations()（逆序 down + 删 migrations 记录），不手写 dropIfExists
 * 4. 配置三向同步以 manifest.json 为唯一基准：新增写默认值、已有保留用户值、已删清理残留
 */
class Install
{
    private const APP_ID = 'cmspro.knowledge';

    private const LOG_TAG = '[cmspro.knowledge][install] ';

    // ══════════════════════════════════════════════════════════════
    // 一、生命周期入口
    // ══════════════════════════════════════════════════════════════

    public function install(): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();

        Log::info(self::LOG_TAG . '安装完成');
    }

    public function uninstall(): void
    {
        $this->cleanupVectors();
        $this->removeConfigs();
        $this->rollbackMigrations();

        Log::info(self::LOG_TAG . '卸载完成');
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();

        Log::info(self::LOG_TAG . "升级完成：{$fromVersion} → {$toVersion}");
    }

    // ══════════════════════════════════════════════════════════════
    // 二、数据库迁移（兜底机制）
    // ══════════════════════════════════════════════════════════════

    protected function runMigrations(): void
    {
        $files = glob(__DIR__ . '/Migrations/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! is_object($migration) || ! method_exists($migration, 'up')) {
                continue;
            }

            try {
                $migration->up();

                DB::table('migrations')->insert([
                    'migration' => $migrationName,
                    'batch' => (int) DB::table('migrations')->max('batch') + 1,
                ]);
            } catch (\Throwable $e) {
                Log::error(self::LOG_TAG . '迁移执行失败', [
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected function rollbackMigrations(): void
    {
        $files = glob(__DIR__ . '/Migrations/*.php') ?: [];
        sort($files);

        foreach (array_reverse($files) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (! DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! is_object($migration) || ! method_exists($migration, 'down')) {
                continue;
            }

            try {
                $migration->down();

                DB::table('migrations')->where('migration', $migrationName)->delete();
            } catch (\Throwable $e) {
                Log::error(self::LOG_TAG . '迁移回滚失败', [
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    // ══════════════════════════════════════════════════════════════
    // 三、卸载前清理向量集合（AI 基座向量表）
    // ══════════════════════════════════════════════════════════════

    /**
     * 卸载前尽力清理本应用写入 AI 基座向量表的片段，避免残留孤儿向量
     */
    protected function cleanupVectors(): void
    {
        try {
            $vectorClass = \App\Apps\CmsproAibase\Models\Vector::class;

            if (! class_exists($vectorClass)
                || ! \Illuminate\Support\Facades\Schema::hasTable('app_cmspro_knowledge_bases')
                || ! \Illuminate\Support\Facades\Schema::hasTable('app_cmspro_aibase_vectors')) {
                return;
            }

            $collections = DB::table('app_cmspro_knowledge_bases')->pluck('collection')->filter()->all();
            if ($collections !== []) {
                $vectorClass::whereIn('collection', $collections)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning(self::LOG_TAG . '清理向量集合失败（继续卸载）', ['error' => $e->getMessage()]);
        }
    }

    // ══════════════════════════════════════════════════════════════
    // 四、配置项三向同步
    // ══════════════════════════════════════════════════════════════

    protected function seedDefaultConfigs(): void
    {
        $manifest = $this->readManifest();
        if ($manifest === null) {
            return;
        }

        $manifestCodes = [];

        foreach (($manifest['config_groups'] ?? []) as $groupIndex => $groupDef) {
            $group = ConfigGroup::updateOrCreate(
                ['code' => $this->buildGroupCode((string) $groupDef['name'])],
                [
                    'name' => (string) $groupDef['title'],
                    'app_id' => self::APP_ID,
                    'sort' => (int) ($groupDef['sort'] ?? $groupIndex),
                    'status' => 1,
                ]
            );

            foreach (($groupDef['items'] ?? []) as $index => $item) {
                $code = $this->buildItemCode((string) $item['name']);
                $manifestCodes[] = $code;

                $this->upsertConfigItem((int) $group->id, $item, $code, (int) ($item['sort'] ?? $index));
            }
        }

        $this->cleanupOrphanItems($manifestCodes);
        $this->cleanupOrphanGroups();
    }

    /**
     * @param array<string,mixed> $item manifest 中的配置项定义
     */
    protected function upsertConfigItem(int $groupId, array $item, string $code, int $sort): void
    {
        $options = $item['options'] ?? null;
        $structure = [
            'group_id' => $groupId,
            'name' => (string) $item['title'],
            'type' => (string) ($item['type'] ?? 'text'),
            'options' => is_array($options) ? $options : null,
            'tips' => (string) ($item['tips'] ?? ''),
            'sort' => $sort,
            'status' => 1,
        ];

        $existing = ConfigItem::where('code', $code)->first();

        if ($existing !== null) {
            // 已存在：只同步结构，不覆盖管理员保存的 value
            $existing->update($structure);

            return;
        }

        ConfigItem::create(array_merge($structure, [
            'code' => $code,
            'value' => (string) ($item['value'] ?? ''),
        ]));
    }

    /**
     * @param array<int,string> $manifestCodes
     */
    protected function cleanupOrphanItems(array $manifestCodes): void
    {
        ConfigItem::where('code', 'like', 'app_' . $this->normalizedAppId() . '_%')
            ->whereNotIn('code', $manifestCodes)
            ->delete();
    }

    protected function cleanupOrphanGroups(): void
    {
        ConfigGroup::where('app_id', self::APP_ID)
            ->whereDoesntHave('items')
            ->delete();
    }

    protected function removeConfigs(): void
    {
        $groupIds = ConfigGroup::where('app_id', self::APP_ID)->pluck('id')->all();

        if (! empty($groupIds)) {
            ConfigItem::whereIn('group_id', $groupIds)->delete();
        }

        ConfigItem::where('code', 'like', 'app_' . $this->normalizedAppId() . '_%')->delete();
        ConfigGroup::where('app_id', self::APP_ID)->delete();
    }

    // ══════════════════════════════════════════════════════════════
    // 四、内部工具
    // ══════════════════════════════════════════════════════════════

    /**
     * @return array<string,mixed>|null
     */
    protected function readManifest(): ?array
    {
        $path = __DIR__ . '/manifest.json';

        if (! file_exists($path)) {
            Log::error(self::LOG_TAG . 'manifest.json 不存在', ['path' => $path]);

            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            Log::error(self::LOG_TAG . 'manifest.json 解析失败', ['path' => $path]);

            return null;
        }

        return $decoded;
    }

    protected function normalizedAppId(): string
    {
        return str_replace('.', '_', self::APP_ID);
    }

    protected function buildGroupCode(string $groupName): string
    {
        return 'app_' . $this->normalizedAppId() . '_' . $groupName;
    }

    protected function buildItemCode(string $itemName): string
    {
        return 'app_' . $this->normalizedAppId() . '_' . $itemName;
    }
}