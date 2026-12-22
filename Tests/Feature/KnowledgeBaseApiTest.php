<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;

/**
 * 知识库接口权限与 CRUD 测试
 */
class KnowledgeBaseApiTest extends KnowledgeTestCase
{
    public function test_无权限用户访问知识库接口返回403(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/bases')->assertStatus(403)->assertJsonPath('code', 40301);
        $this->postJson('/api/admin/cmspro/knowledge/bases', ['name' => '测试'])->assertStatus(403);
    }

    public function test_知识库增删改查与启停(): void
    {
        $this->actingAdmin();

        $create = $this->postJson('/api/admin/cmspro/knowledge/bases', [
            'name' => '客服知识库',
            'description' => '客服常用问答',
            'status' => 1,
        ]);
        $create->assertOk()->assertJsonPath('code', 0)->assertJsonPath('data.name', '客服知识库');
        $id = (int) $create->json('data.id');
        $collection = (string) $create->json('data.collection');

        $this->assertStringStartsWith('kb_', $collection);
        $this->assertDatabaseHas('app_cmspro_knowledge_bases', ['id' => $id, 'status' => 1, 'collection' => $collection]);

        $list = $this->getJson('/api/admin/cmspro/knowledge/bases?keyword=客服&status=1&page=1&per_page=15');
        $list->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.status_label', '启用');

        $this->getJson('/api/admin/cmspro/knowledge/bases/' . $id)
            ->assertOk()
            ->assertJsonPath('data.name', '客服知识库');

        $this->putJson('/api/admin/cmspro/knowledge/bases/' . $id, [
            'name' => '客服知识库2',
            'description' => '更新说明',
            'status' => 0,
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.name', '客服知识库2')
            ->assertJsonPath('data.status', 0);

        $this->postJson('/api/admin/cmspro/knowledge/bases/' . $id . '/toggle')
            ->assertOk()
            ->assertJsonPath('data.status', 1)
            ->assertJsonPath('message', '知识库已启用');

        $options = $this->getJson('/api/admin/cmspro/knowledge/bases/options');
        $options->assertOk()->assertJsonPath('data.items.0.id', $id);

        $optionEnabled = $this->getJson('/api/admin/cmspro/knowledge/bases/options?only_enabled=1');
        $optionEnabled->assertOk()->assertJsonPath('data.items.0.id', $id);
    }

    public function test_知识库名称校验与不存在返回错误(): void
    {
        $this->actingAdmin();

        $this->postJson('/api/admin/cmspro/knowledge/bases', ['name' => '   '])
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '请输入知识库名称');

        $longName = str_repeat('长', 101);
        $this->postJson('/api/admin/cmspro/knowledge/bases', ['name' => $longName])
            ->assertOk()
            ->assertJsonPath('code', 40001);

        $this->getJson('/api/admin/cmspro/knowledge/bases/99999')->assertStatus(404)->assertJsonPath('code', 40401);
        $this->putJson('/api/admin/cmspro/knowledge/bases/99999', ['name' => '任意'])->assertOk()->assertJsonPath('code', 40001);
    }

    public function test_删除知识库同步清理文档与向量集合(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $doc = $this->createDocument($base);

        $this->deleteJson('/api/admin/cmspro/knowledge/bases/' . $base->id)
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseMissing('app_cmspro_knowledge_bases', ['id' => $base->id]);
        $this->assertDatabaseMissing('app_cmspro_knowledge_documents', ['id' => $doc->id]);
        $this->assertContains($base->collection, $this->gateway->forgottenCollections);
    }

    public function test_仅拥有查看权限可读不可写(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $this->actingAdminWithPermissions(['cmspro.knowledge.base.view']);

        $this->getJson('/api/admin/cmspro/knowledge/bases')->assertOk()->assertJsonPath('code', 0);
        $this->postJson('/api/admin/cmspro/knowledge/bases', ['name' => '越权创建'])->assertStatus(403);
        $this->deleteJson('/api/admin/cmspro/knowledge/bases/' . $base->id)->assertStatus(403);
        $this->assertDatabaseHas('app_cmspro_knowledge_bases', ['id' => $base->id]);
    }

    public function test_仅拥有应用总控权限可操作知识库(): void
    {
        $this->actingAdminWithPermissions(['cmspro.knowledge.manage']);

        $this->postJson('/api/admin/cmspro/knowledge/bases', ['name' => '总控创建'])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSame(1, KnowledgeBase::where('name', '总控创建')->count());
        $this->assertSame(0, KnowledgeDocument::where('title', '不存在')->count());
    }
}