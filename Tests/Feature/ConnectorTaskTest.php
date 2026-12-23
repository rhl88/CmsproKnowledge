<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Services\ContentSyncService;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use App\Models\AppModel;
use Illuminate\Support\Facades\DB;

/**
 * 连接器自动同步注册到任务管理测试
 */
class ConnectorTaskTest extends KnowledgeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (glob(base_path('app/Apps/CmsproTaskmgr/Migrations/*.php')) ?: [] as $file) {
            $migration = require $file;
            if (is_object($migration) && method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    public function test_设置页展示左右分栏定时任务与注册入口(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $this->installTaskmgr();

        $page = $this->get('/admin/cmspro/knowledge/settings');

        $page->assertOk();
        $page->assertSee('layui-col-md8');
        $page->assertSee('layui-col-md4');
        $page->assertSee('定时任务');
        $page->assertSee('任务管理注册');
        $page->assertSee('同步设置');
        $page->assertSee('syncSettingsBtn', false);
        $page->assertSee('全局生效');
        $page->assertDontSee('同步来源');
        $page->assertSee('connectorDailyTimeRow', false);
        $page->assertSee('contentConnectorDailyTimeRow', false);
        $page->assertSee('.connector-pane .layui-form-select.layui-form-selected', false);
        $page->assertDontSee('overflow-y: auto; padding-right: 4px', false);
        $page->assertSee('connectorHour', false);
        $page->assertSee('contentConnectorMinute', false);
        $page->assertSee('connectorRegisterTaskBtn', false);
        $page->assertSee('contentConnectorRegisterTaskBtn', false);
    }

    public function test_无权限用户不可查询或注册连接器定时任务(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/connectors/sync-settings')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/sync-settings')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync-settings')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync-settings')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/knowledge/connectors/content/sync-settings')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/sync-settings')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc/task')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/knowledge/connectors/content/task')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/task/register')->assertStatus(403);
    }

    public function test_任务管理未安装时拒绝注册并返回不可用状态(): void
    {
        $this->actingAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc/task')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.registered', false);

        $response = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register');
        $response->assertOk()->assertJsonPath('code', 50001);
        $this->assertStringContainsString('未安装或未启用', (string) $response->json('message'));
    }

    public function test_仅手动同步频率不可注册定时任务(): void
    {
        $this->actingAdmin();
        $this->installTaskmgr();

        $markdown = $this->app->make(MarkdownSyncService::class);
        $markdown->saveConfig(['sync_frequency' => 0]);

        $response = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register');
        $response->assertOk()->assertJsonPath('code', 40902);
        $this->assertStringContainsString('仅手动同步', (string) $response->json('message'));
        $this->assertSame(0, DB::table('app_cmspro_taskmgr_tasks')->count());
    }

    public function test_注册连接器定时任务并按频率更新执行周期(): void
    {
        $this->actingAdmin();
        $this->installTaskmgr();

        $markdown = $this->app->make(MarkdownSyncService::class);
        $markdown->saveConfig(['sync_frequency' => 15]);

        $first = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register');
        $first->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.task.cron_expression', '*/15 * * * *')
            ->assertJsonPath('data.task.timeout', 300);

        $this->assertDatabaseHas('app_cmspro_taskmgr_tasks', [
            'name' => 'AI知识库-Markdown文档同步',
            'type' => 1,
            'command' => 'knowledge:mddoc-sync',
            'cron_expression' => '*/15 * * * *',
            'status' => 1,
            'without_overlapping' => 1,
        ]);

        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc/task')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.registered', true)
            ->assertJsonPath('data.task.command', 'knowledge:mddoc-sync')
            ->assertJsonPath('data.task.cron_expression', '*/15 * * * *');

        // 保存新频率后再次注册：复用同一任务并更新 Cron
        $markdown->saveConfig(['sync_frequency' => 60]);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.updated', true)
            ->assertJsonPath('data.task.cron_expression', '0 * * * *');

        $this->assertSame(
            1,
            DB::table('app_cmspro_taskmgr_tasks')->where('command', 'knowledge:mddoc-sync')->count()
        );

        // 站点内容连接器独立注册
        $content = $this->app->make(ContentSyncService::class);
        $content->saveConfig(['sync_frequency' => 1440]);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/task/register')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.task.cron_expression', '0 0 * * *');

        $this->assertDatabaseHas('app_cmspro_taskmgr_tasks', [
            'name' => 'AI知识库-站点内容同步',
            'command' => 'knowledge:content-sync',
            'cron_expression' => '0 0 * * *',
            'status' => 1,
        ]);

        $this->getJson('/api/admin/cmspro/knowledge/connectors/content/task')
            ->assertOk()
            ->assertJsonPath('data.registered', true)
            ->assertJsonPath('data.task.command', 'knowledge:content-sync');
    }

    public function test_每天同步支持选择执行时间并换算任务周期(): void
    {
        $this->actingAdmin();
        $this->installTaskmgr();

        $save = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 1440,
            'sync_time' => '08:30',
            'rules' => [
                ['source_path' => '系统文档', 'kb_id' => 0],
                ['source_path' => '应用文档', 'kb_id' => 0],
            ],
        ]);
        $save->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.connector.sync_frequency', 1440)
            ->assertJsonPath('data.connector.sync_time', '08:30');

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.task.cron_expression', '30 8 * * *');

        // 修改执行时间后重新注册：Cron 同步更新
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 1440,
            'sync_time' => '21:05',
            'rules' => [
                ['source_path' => '系统文档', 'kb_id' => 0],
                ['source_path' => '应用文档', 'kb_id' => 0],
            ],
        ])->assertOk()->assertJsonPath('data.connector.sync_time', '21:05');

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/task/register')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.updated', true)
            ->assertJsonPath('data.task.cron_expression', '5 21 * * *');

        // 非法时间被拒绝
        $invalid = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 1440,
            'sync_time' => '25:61',
            'rules' => [
                ['source_path' => '系统文档', 'kb_id' => 0],
                ['source_path' => '应用文档', 'kb_id' => 0],
            ],
        ]);
        $invalid->assertOk()->assertJsonPath('code', 40001);
        $this->assertStringContainsString('时间格式不正确', (string) $invalid->json('message'));
    }

    public function test_保存与读取全局同步间隔并应用到两个同步源(): void
    {
        $this->actingAdmin();

        $this->postJson('/api/admin/cmspro/knowledge/connectors/sync-settings', [
            'sync_interval_ms' => 350,
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.sync_interval_ms', 350);

        $this->getJson('/api/admin/cmspro/knowledge/connectors/sync-settings')
            ->assertOk()
            ->assertJsonPath('data.sync_interval_ms', 350);

        $this->assertDatabaseHas('app_cmspro_knowledge_connectors', [
            'type' => 'mddoc',
            'sync_interval_ms' => 350,
        ]);
        $this->assertDatabaseHas('app_cmspro_knowledge_connectors', [
            'type' => 'content',
            'sync_interval_ms' => 350,
        ]);

        // 通过任一连接器旧路径保存仍为全局规则，两个同步源同时更新
        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/sync-settings', [
            'sync_interval_ms' => 1200,
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.sync_interval_ms', 1200);

        $this->getJson('/api/admin/cmspro/knowledge/connectors/sync-settings')
            ->assertOk()
            ->assertJsonPath('data.sync_interval_ms', 1200);
        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync-settings')
            ->assertOk()
            ->assertJsonPath('data.sync_interval_ms', 1200);

        $this->assertDatabaseHas('app_cmspro_knowledge_connectors', [
            'type' => 'mddoc',
            'sync_interval_ms' => 1200,
        ]);
        $this->assertDatabaseHas('app_cmspro_knowledge_connectors', [
            'type' => 'content',
            'sync_interval_ms' => 1200,
        ]);

        foreach ([-1, 10001, 'abc'] as $invalid) {
            $response = $this->postJson('/api/admin/cmspro/knowledge/connectors/sync-settings', [
                'sync_interval_ms' => $invalid,
            ]);
            $response->assertOk()->assertJsonPath('code', 40001);
            $this->assertStringContainsString('0~10000', (string) $response->json('message'));
        }
    }

    protected function installTaskmgr(): void
    {
        AppModel::create([
            'app_id' => 'cmspro.taskmgr',
            'name' => '任务管理',
            'description' => '测试任务管理应用',
            'version' => '1.0.0',
            'author' => 'CmsPro',
            'icon' => 'fa fa-clock-o',
            'path' => 'app/Apps/CmsproTaskmgr',
            'status' => 1,
            'is_system' => 0,
            'install_time' => now(),
        ]);
    }
}