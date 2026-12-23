<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnector;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Services\ContentSyncService;
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 站点内容连接器同步测试
 */
class ContentConnectorTest extends KnowledgeTestCase
{
    public function test_设置页展示站点内容同步与顶层分类映射(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $child = $this->makeCategory('售后', $root);

        $page = $this->get('/admin/cmspro/knowledge/settings');
        $page->assertOk();
        $page->assertSee('站点内容同步');
        $page->assertSee('全部内容（默认）');
        $page->assertSee('帮助中心');
        $page->assertSee('contentConnectorSyncBtn', false);

        $this->getJson('/api/admin/cmspro/knowledge/connectors/content')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.installed', true)
            ->assertJsonPath('data.rules.0.source_path', '*')
            ->assertJsonPath('data.rules.1.source_path', 'category:' . $root)
            ->assertJsonPath('data.rules.1.label', '帮助中心')
            ->assertJsonPath('data.rules.1.auto_kb_name', '帮助中心内容知识库')
            ->assertJsonCount(2, 'data.rules');
    }

    public function test_无权限用户不可操作内容连接器(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/connectors/content')->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', ['sync_frequency' => 0])->assertStatus(403);
        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/sync')->assertStatus(403);
    }

    public function test_仅同步已发布内容并按顶层分类映射知识库(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $child = $this->makeCategory('售后', $root);
        $otherRoot = $this->makeCategory('新闻公告');

        $published = $this->makeContent($child, '退换货政策', '<p>支持 7 天无理由退换。</p><script>alert(1)</script>', 1, [
            'summary' => '售后摘要',
            'keywords' => '退货,换货',
        ]);
        $news = $this->makeContent($otherRoot, '版本发布公告', '<div>新版本已经发布。</div>', 1);
        $this->makeContent($child, '未发布草稿', '草稿正文不应进入知识库', 0);
        $this->makeContent($child, '已下线内容', '下线正文不应进入知识库', 2);

        $result = $this->syncAll();

        $this->assertSame(2, (int) ($result['progress']['total'] ?? 0));
        $this->assertSame(2, (int) ($result['progress']['stats']['created'] ?? 0));
        $this->assertSame(0, (int) ($result['progress']['stats']['skipped'] ?? 0));

        $doc = KnowledgeDocument::where('document_key', 'content_' . $published)->first();
        $this->assertNotNull($doc);
        $this->assertSame(KnowledgeDocument::SOURCE_CONTENT, $doc->source_type);
        $this->assertSame('站点内容', $doc->source_label);
        $this->assertTrue($doc->isReadOnly());
        $this->assertSame('退换货政策', $doc->title);
        $this->assertStringContainsString('售后摘要', $doc->content);
        $this->assertStringContainsString('支持 7 天无理由退换。', $doc->content);
        $this->assertStringContainsString('关键词：退货,换货', $doc->content);
        $this->assertStringNotContainsString('<p>', $doc->content);
        $this->assertStringNotContainsString('alert(1)', $doc->content);
        $this->assertStringContainsString('内容管理 / 帮助中心 / 售后 / 退换货政策', $doc->file_name);
        $this->assertSame('帮助中心内容知识库', KnowledgeBase::find($doc->kb_id)->name);

        $newsDoc = KnowledgeDocument::where('document_key', 'content_' . $news)->first();
        $this->assertNotNull($newsDoc);
        $this->assertSame('新闻公告内容知识库', KnowledgeBase::find($newsDoc->kb_id)->name);

        $this->assertSame(2, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_CONTENT)->count());
        $this->assertSame('同步成功', KnowledgeConnector::where('type', KnowledgeConnector::TYPE_CONTENT)->first()->status_label);
    }

    public function test_增量同步更新内容并在下线删除时标记源缺失(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $id = $this->makeContent($root, '发票说明', '<p>这里包含蓝鲸发票关键词。</p>', 1);

        $first = $this->syncAll();
        $this->assertSame(1, (int) ($first['progress']['stats']['created'] ?? 0));

        $second = $this->syncAll();
        $this->assertSame(0, (int) ($second['progress']['stats']['created'] ?? 0));
        $this->assertSame(0, (int) ($second['progress']['stats']['updated'] ?? 0));
        $this->assertSame(1, (int) ($second['progress']['stats']['skipped'] ?? 0));

        DB::table('contents')->where('id', $id)->update([
            'title' => '发票说明新版',
            'content' => '<p>新版正文，包含蓝鲸发票关键词。</p>',
        ]);
        $third = $this->syncAll();
        $this->assertSame(1, (int) ($third['progress']['stats']['updated'] ?? 0));

        $doc = KnowledgeDocument::where('document_key', 'content_' . $id)->first();
        $this->assertSame('发票说明新版', $doc->title);
        $this->assertStringContainsString('新版正文', $doc->content);

        $search = $this->app->make(KnowledgeSearchService::class);
        $before = $search->search('蓝鲸发票', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(1, $before['count']);

        // 内容改为下线：即使尚未同步，检索时也实时排除
        DB::table('contents')->where('id', $id)->update(['status' => 2]);
        $excluded = $search->search('蓝鲸发票', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(0, $excluded['count']);

        $missing = $this->syncAll();
        $this->assertSame(1, (int) ($missing['progress']['stats']['missing'] ?? 0));
        $doc->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $doc->status);
        $this->assertSame(0, (int) $doc->chunk_count);

        // 重新发布后恢复同步与检索
        DB::table('contents')->where('id', $id)->update([
            'status' => 1,
            'content' => '<p>恢复发布，包含蓝鲸发票关键词。</p>',
        ]);
        $restore = $this->syncAll();
        $this->assertSame(1, (int) ($restore['progress']['stats']['updated'] ?? 0));
        $doc->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_READY, $doc->status);
        $after = $search->search('蓝鲸发票', [$doc->kb_id], ['mode' => KnowledgeSearchService::MODE_KEYWORD]);
        $this->assertSame(1, $after['count']);

        // 内容删除后同步标记源缺失
        DB::table('contents')->where('id', $id)->delete();
        $deleted = $this->syncAll();
        $this->assertSame(1, (int) ($deleted['progress']['stats']['missing'] ?? 0));
        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $doc->refresh()->status);
    }

    public function test_同步内容文档只读且源内容下线后重建索引标记缺失(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $id = $this->makeContent($root, '配送范围', '<p>全国配送。</p>', 1);
        $this->syncAll();

        $doc = KnowledgeDocument::where('document_key', 'content_' . $id)->first();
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

        $this->get('/admin/cmspro/knowledge/documents/' . $doc->id . '/edit')
            ->assertOk()
            ->assertSee('同步文档为只读')
            ->assertSee('内容管理');

        DB::table('contents')->where('id', $id)->update(['status' => 2]);
        $this->postJson('/api/admin/cmspro/knowledge/documents/' . $doc->id . '/reindex')
            ->assertOk()
            ->assertJsonPath('code', 40001);

        $doc->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $doc->status);
        $this->assertStringContainsString('内容管理', $doc->error_message);
    }

    public function test_保存内容映射配置校验与指定知识库生效(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $custom = $this->createBase(['name' => '专项内容知识库']);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', [
            'sync_frequency' => 15,
            'rules' => [
                ['source_path' => '*', 'kb_id' => 0],
                ['source_path' => 'category:' . $root, 'kb_id' => $custom->id],
            ],
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.connector.sync_frequency', 15)
            ->assertJsonPath('data.rules.1.kb_id', $custom->id);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', [
            'sync_frequency' => 7,
            'rules' => [],
        ])->assertOk()->assertJsonPath('code', 40001);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', [
            'sync_frequency' => 0,
            'rules' => [['source_path' => 'category:999999', 'kb_id' => 0]],
        ])->assertOk()->assertJsonPath('code', 40001);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', [
            'sync_frequency' => 0,
            'rules' => [['source_path' => '*', 'kb_id' => 999999]],
        ])->assertOk()->assertJsonPath('code', 40001);

        $this->makeContent($root, '映射测试内容', '这里包含星辰关键词。', 1);
        $this->syncAll();

        $doc = KnowledgeDocument::where('title', '映射测试内容')->first();
        $this->assertNotNull($doc);
        $this->assertSame($custom->id, (int) $doc->kb_id);
        $this->assertSame(15, (int) KnowledgeConnector::where('type', KnowledgeConnector::TYPE_CONTENT)->value('sync_frequency'));
    }

    public function test_定时任务按频率触发内容同步(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $this->makeContent($root, '定时内容', '定时同步正文。', 1);

        $this->postJson('/api/admin/cmspro/knowledge/connectors/content/config', [
            'sync_frequency' => 15,
            'rules' => [
                ['source_path' => '*', 'kb_id' => 0],
                ['source_path' => 'category:' . $root, 'kb_id' => 0],
            ],
        ])->assertOk();

        $service = $this->app->make(ContentSyncService::class);
        $service->runScheduled();

        $doc = KnowledgeDocument::where('title', '定时内容')->first();
        $this->assertNotNull($doc);
        $connector = KnowledgeConnector::where('type', KnowledgeConnector::TYPE_CONTENT)->first();
        $this->assertNotNull($connector->last_sync_at);

        $this->makeContent($root, '频率未到不新增', '不应在本轮被同步。', 1);
        $service->runScheduled();
        $this->assertNull(KnowledgeDocument::where('title', '频率未到不新增')->first());

        $connector->last_sync_at = now()->subMinutes(20);
        $connector->save();
        $service->runScheduled();
        $this->assertNotNull(KnowledgeDocument::where('title', '频率未到不新增')->first());
    }

    public function test_任务管理同步命令忽略频率节流执行内容同步(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $root = $this->makeCategory('帮助中心');
        $this->makeContent($root, '命令同步内容', '由任务管理命令同步的站点内容。', 1);

        $service = $this->app->make(ContentSyncService::class);
        $service->saveConfig(['sync_frequency' => 1440]);

        $connector = KnowledgeConnector::where('type', KnowledgeConnector::TYPE_CONTENT)->first();
        $connector->last_sync_at = now();
        $connector->last_sync_status = KnowledgeConnector::STATUS_SUCCESS;
        $connector->save();

        $this->assertNull(KnowledgeDocument::where('title', '命令同步内容')->first());
        $this->artisan('knowledge:content-sync')->assertSuccessful();
        $this->assertNotNull(KnowledgeDocument::where('title', '命令同步内容')->first());
    }

    protected function makeCategory(string $name, int $parentId = 0): int
    {
        return (int) DB::table('content_categories')->insertGetId([
            'parent_id' => $parentId,
            'name' => $name,
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);
    }

    /**
     * @param array<string,mixed> $extra
     */
    protected function makeContent(int $categoryId, string $title, string $body, int $status = 1, array $extra = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'category_id' => $categoryId,
            'title' => $title,
            'content' => $body,
            'summary' => '',
            'keywords' => '',
            'status' => $status,
            'create_time' => now(),
            'update_time' => now(),
        ], $extra));
    }

    /**
     * 循环调用内容同步接口直到完成
     *
     * @return array<string,mixed>
     */
    protected function syncAll(): array
    {
        $last = [];
        for ($i = 0; $i < 50; $i++) {
            $response = $this->postJson('/api/admin/cmspro/knowledge/connectors/content/sync');
            $response->assertOk()->assertJsonPath('code', 0);
            $last = $response->json('data');
            if (! empty($last['progress']['done'])) {
                return $last;
            }
        }

        $this->fail('内容同步未在预期批次内完成');
    }
}