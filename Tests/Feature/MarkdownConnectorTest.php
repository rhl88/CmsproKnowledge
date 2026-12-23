<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnector;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;
use App\Apps\CmsproKnowledge\Services\MarkdownSourceAdapter;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use App\Apps\CmsproKnowledge\Tests\FakeMarkdownSourceAdapter;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use Illuminate\Support\Carbon;

/**
 * Markdown 文档连接器同步测试
 */
class MarkdownConnectorTest extends KnowledgeTestCase
{
    protected FakeMarkdownSourceAdapter $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new FakeMarkdownSourceAdapter();
        $this->app->instance(MarkdownSourceAdapter::class, $this->source);
    }

    public function test_设置页展示拓展功能与默认映射规则(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $response = $this->get('/admin/cmspro/knowledge/settings');

        $response->assertOk();
        $response->assertSee('拓展功能');
        $response->assertSee('Markdown 文档同步');
        $response->assertSee('lay-filter="settingsTab"', false);
        $response->assertSee('lay-filter="extensionTab"', false);
        $response->assertDontSee('layui-col-md3');
        $response->assertSee('layui-col-md8');
        $response->assertSee('layui-col-md4');
        $response->assertSee('定时任务');
        $response->assertSee('任务管理注册');
        $response->assertSee('系统文档');
        $response->assertSee('应用文档');
        $response->assertSee('立即同步');

        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.installed', true)
            ->assertJsonPath('data.rules.0.source_path', '系统文档')
            ->assertJsonPath('data.rules.1.source_path', '应用文档');
    }

    public function test_无权限用户不可操作连接器(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', ['sync_frequency' => 0])->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync')->assertStatus(403);
    }

    public function test_未安装或未启用文档应用时同步被拒绝(): void
    {
        $this->actingAdmin();
        $this->source->installed = false;
        $this->source->files = ['系统文档/说明.md' => "# 说明\n\n正文"];

        $this->getJson('/api/admin/cmspro/knowledge/connectors/mddoc')
            ->assertOk()
            ->assertJsonPath('data.installed', false);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync')
            ->assertOk()
            ->assertJsonPath('code', 40901);

        $this->assertSame(0, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
    }

    public function test_立即同步按一级目录映射并跳过未匹配文件(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/系统指南.md' => "# 系统指南\n\n系统级使用说明，包含关键词星辰甲。",
            '应用文档/公众号助手/使用指南.md' => "# 公众号指南\n\n公众号助手使用说明，包含关键词星辰乙。",
            '应用文档/公众号助手/高级/嵌套说明.md' => "# 嵌套说明\n\n递归目录文档，包含关键词星辰丙。",
            'LICENSE.md' => "MIT License",
            'README.md' => "# 根目录说明\n\n不应进入知识库",
            '其他目录/忽略.md' => "# 忽略文档\n\n未匹配一级目录",
        ];

        $result = $this->syncAll();

        $systemBase = KnowledgeBase::where('name', '系统文档知识库')->first();
        $appBase = KnowledgeBase::where('name', '应用文档知识库')->first();
        $this->assertNotNull($systemBase);
        $this->assertNotNull($appBase);
        $this->assertSame(3, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
        $this->assertSame(1, KnowledgeDocument::where('kb_id', $systemBase->id)->count());
        $this->assertSame(2, KnowledgeDocument::where('kb_id', $appBase->id)->count());

        $doc = KnowledgeDocument::where('title', '公众号指南')->first();
        $this->assertNotNull($doc);
        $this->assertSame(KnowledgeDocument::SOURCE_MDDOC, $doc->source_type);
        $this->assertSame('应用文档/公众号助手/使用指南.md', $doc->file_name);
        $this->assertSame(KnowledgeDocument::STATUS_READY, $doc->status);
        $this->assertSame(2, (int) $doc->chunk_count);
        $this->assertTrue($doc->isReadOnly());
        $this->assertSame(3, (int) ($result['progress']['total'] ?? 0));

        $this->assertSame('同步成功', KnowledgeConnector::where('type', KnowledgeConnector::TYPE_MDDOC)->first()->status_label);
    }

    public function test_增量同步跳过未变文档并更新变更文档(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/使用说明.md' => "# 使用说明\n\n第一版正文内容。",
            '应用文档/示例应用/指南.md' => "# 示例指南\n\n示例应用正文内容。",
        ];

        $first = $this->syncAll();
        $this->assertSame(2, (int) ($first['progress']['stats']['created'] ?? 0));
        $this->assertSame(0, (int) ($first['progress']['stats']['skipped'] ?? 0));

        $second = $this->syncAll();
        $this->assertSame(0, (int) ($second['progress']['stats']['created'] ?? 0));
        $this->assertSame(0, (int) ($second['progress']['stats']['updated'] ?? 0));
        $this->assertSame(2, (int) ($second['progress']['stats']['skipped'] ?? 0));

        $this->source->files['系统文档/使用说明.md'] = "# 使用说明新版\n\n第二版正文内容，新增段落。";
        $third = $this->syncAll();
        $this->assertSame(1, (int) ($third['progress']['stats']['updated'] ?? 0));
        $this->assertSame(1, (int) ($third['progress']['stats']['skipped'] ?? 0));

        $doc = KnowledgeDocument::where('file_name', '系统文档/使用说明.md')->first();
        $this->assertSame('使用说明新版', $doc->title);
        $this->assertSame(hash('sha256', "# 使用说明新版\n\n第二版正文内容，新增段落。"), $doc->content_hash);
    }

    public function test_源文档缺失标记并从检索排除恢复后重新同步(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/检索指南.md' => "# 检索指南\n\n这里包含独角兽关键词，用于验证检索。",
        ];

        $this->syncAll();
        $doc = KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->first();
        $this->assertNotNull($doc);

        $search = $this->app->make(KnowledgeSearchService::class);
        $before = $search->search('独角兽', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(1, $before['count']);

        unset($this->source->files['系统文档/检索指南.md']);
        $missing = $this->syncAll();
        $this->assertSame(1, (int) ($missing['progress']['stats']['missing'] ?? 0));

        $doc->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $doc->status);
        $this->assertSame(0, (int) $doc->chunk_count);
        $this->assertNotEmpty($this->gateway->forgottenDocuments);

        $after = $search->search('独角兽', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(0, $after['count']);

        $this->source->files['系统文档/检索指南.md'] = "# 检索指南恢复\n\n这里包含独角兽关键词，恢复后可以检索。";
        $restore = $this->syncAll();
        $this->assertSame(1, (int) ($restore['progress']['stats']['updated'] ?? 0));
        $this->assertSame(0, (int) ($restore['progress']['stats']['missing'] ?? 0));

        $doc->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_READY, $doc->status);
        $restored = $search->search('独角兽', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(1, $restored['count']);
    }

    public function test_同步文档只读禁止编辑与删除(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/只读文档.md' => "# 只读文档\n\n原正文内容。",
        ];
        $this->syncAll();

        $doc = KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->first();
        $this->assertNotNull($doc);

        $this->getJson('/api/admin/cmspro/knowledge/documents/' . $doc->id)
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.read_only', true);

        $this->putJson('/api/admin/cmspro/knowledge/documents/' . $doc->id, [
            'kb_id' => $doc->kb_id,
            'title' => '试图修改标题',
            'content' => '试图修改正文',
        ])->assertOk()->assertJsonPath('code', 40001);

        $this->deleteJson('/api/admin/cmspro/knowledge/documents/' . $doc->id)
            ->assertOk()
            ->assertJsonPath('code', 40001);

        $doc->refresh();
        $this->assertSame('只读文档', $doc->title);
        $this->assertStringContainsString('原正文内容', $doc->content);

        $this->get('/admin/cmspro/knowledge/documents/' . $doc->id . '/edit')
            ->assertOk()
            ->assertSee('同步文档为只读');
    }

    public function test_最长路径前缀优先与保存配置(): void
    {
        $this->actingAdmin();
        $custom = $this->createBase(['name' => '专项知识库']);
        $this->source->files = [
            '系统文档/系统.md' => "# 系统\n\n系统正文",
            '应用文档/专项/专项说明.md' => "# 专项说明\n\n专项正文",
            '应用文档/普通/普通说明.md' => "# 普通说明\n\n普通正文",
        ];

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 15,
            'rules' => [
                ['source_path' => '系统文档', 'kb_id' => 0],
                ['source_path' => '应用文档', 'kb_id' => 0],
                ['source_path' => '应用文档/专项', 'kb_id' => $custom->id],
            ],
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.connector.sync_frequency', 15);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 7,
            'rules' => [],
        ])->assertOk()->assertJsonPath('code', 40001);

        $this->syncAll();

        $special = KnowledgeDocument::where('file_name', '应用文档/专项/专项说明.md')->first();
        $normal = KnowledgeDocument::where('file_name', '应用文档/普通/普通说明.md')->first();
        $system = KnowledgeDocument::where('file_name', '系统文档/系统.md')->first();
        $this->assertSame($custom->id, (int) $special->kb_id);
        $this->assertSame(KnowledgeBase::where('name', '应用文档知识库')->value('id'), (int) $normal->kb_id);
        $this->assertSame(KnowledgeBase::where('name', '系统文档知识库')->value('id'), (int) $system->kb_id);
        $this->assertSame(15, (int) KnowledgeConnector::where('type', KnowledgeConnector::TYPE_MDDOC)->value('sync_frequency'));
    }

    public function test_定时任务按频率触发并续跑(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/定时一.md' => "# 定时一\n\n定时任务文档一。",
        ];

        $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/config', [
            'sync_frequency' => 15,
            'rules' => [
                ['source_path' => '系统文档', 'kb_id' => 0],
                ['source_path' => '应用文档', 'kb_id' => 0],
            ],
        ])->assertOk();

        $service = $this->app->make(MarkdownSyncService::class);
        $service->runScheduled();

        $connector = KnowledgeConnector::where('type', KnowledgeConnector::TYPE_MDDOC)->first();
        $this->assertSame(KnowledgeConnector::STATUS_SUCCESS, $connector->last_sync_status);
        $this->assertNotNull($connector->last_sync_at);
        $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

        // 未到下次同步间隔：新增文档不应立即同步
        $this->source->files['系统文档/定时二.md'] = "# 定时二\n\n定时任务文档二。";
        $service->runScheduled();
        $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

        // 模拟间隔已到：再次执行应同步新增文档
        $connector->last_sync_at = now()->subMinutes(20);
        $connector->save();
        $service->runScheduled();
        $this->assertSame(2, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
    }

    public function test_每天同步按指定执行时间触发(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/每日一.md' => "# 每日一\n\n每日定时文档一。",
        ];

        $service = $this->app->make(MarkdownSyncService::class);
        $service->saveConfig(['sync_frequency' => 1440, 'sync_time' => '08:30']);

        try {
            // 当天执行时间之前不触发
            Carbon::setTestNow(Carbon::parse('2026-12-23 08:00:00'));
            $service->runScheduled();
            $this->assertSame(0, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

            // 到达执行时间后触发一次
            Carbon::setTestNow(Carbon::parse('2026-12-23 08:31:00'));
            $service->runScheduled();
            $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

            // 当天已执行过，晚间不再重复触发
            $this->source->files['系统文档/每日二.md'] = "# 每日二\n\n每日定时文档二。";
            Carbon::setTestNow(Carbon::parse('2026-12-23 18:00:00'));
            $service->runScheduled();
            $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

            // 次日执行时间之前仍不触发
            Carbon::setTestNow(Carbon::parse('2026-12-24 08:29:00'));
            $service->runScheduled();
            $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());

            // 次日到达 08:30 再次触发
            Carbon::setTestNow(Carbon::parse('2026-12-24 08:30:00'));
            $service->runScheduled();
            $this->assertSame(2, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_同步间隔按配置对实际同步文档生效(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/限流一.md' => "# 限流一\n\n限流测试文档一。",
            '系统文档/限流二.md' => "# 限流二\n\n限流测试文档二。",
        ];

        $service = $this->app->make(MarkdownSyncService::class);
        $service->saveConfig(['sync_frequency' => 0]);
        $service->saveSyncRules(['sync_interval_ms' => 60]);

        $start = hrtime(true);
        $result = $service->runBatch();
        $elapsedSeconds = (hrtime(true) - $start) / 1e9;

        $this->assertTrue((bool) ($result['progress']['done'] ?? false));
        $this->assertSame(2, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
        // 两篇实际同步文档各等待 60ms，耗时至少约 0.1s
        $this->assertGreaterThanOrEqual(0.10, $elapsedSeconds);
    }

    public function test_任务管理同步命令忽略频率节流执行一次同步(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/命令同步.md' => "# 命令同步\n\n由任务管理命令同步的正文。",
        ];

        $service = $this->app->make(MarkdownSyncService::class);
        $service->saveConfig(['sync_frequency' => 1440]);

        $connector = KnowledgeConnector::where('type', KnowledgeConnector::TYPE_MDDOC)->first();
        $connector->last_sync_at = now();
        $connector->last_sync_status = KnowledgeConnector::STATUS_SUCCESS;
        $connector->save();

        $this->assertSame(0, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
        $this->artisan('knowledge:mddoc-sync')->assertSuccessful();
        $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->count());
    }

    public function test_批量索引源缺失同步文档计入失败并继续处理其余文档(): void
    {
        $this->actingAdmin();
        $this->source->files = [
            '系统文档/待缺失.md' => "# 待缺失\n\n即将被删除的源文档。",
            '系统文档/正常文档.md' => "# 正常文档\n\n仍然存在的源文档。",
        ];
        $this->syncAll();

        unset($this->source->files['系统文档/待缺失.md']);

        $response = $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'ready',
            'batch_size' => 10,
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.batch_processed', 2)
            ->assertJsonPath('data.indexed', 1)
            ->assertJsonPath('data.failed', 1)
            ->assertJsonPath('data.done', true);

        $missing = KnowledgeDocument::where('file_name', '系统文档/待缺失.md')->first();
        $normal = KnowledgeDocument::where('file_name', '系统文档/正常文档.md')->first();
        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $missing->status);
        $this->assertSame(KnowledgeDocument::STATUS_READY, $normal->status);
        $this->assertStringContainsString('源文档不存在', (string) $response->json('data.errors.0.message'));
    }

    /**
     * 循环调用同步接口直到完成
     *
     * @return array<string,mixed>
     */
    protected function syncAll(): array
    {
        for ($i = 0; $i < 50; $i++) {
            $response = $this->postJson('/api/admin/cmspro/knowledge/connectors/mddoc/sync');
            $response->assertOk()->assertJsonPath('code', 0);
            $data = (array) $response->json('data');
            if (! empty($data['progress']['done'])) {
                return $data;
            }
        }

        $this->fail('同步任务未在预期批次内完成');
    }
}