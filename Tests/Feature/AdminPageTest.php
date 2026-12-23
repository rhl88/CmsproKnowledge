<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;

/**
 * 后台页面渲染测试
 */
class AdminPageTest extends KnowledgeTestCase
{
    public function test_未登录访问后台页面被拦截(): void
    {
        $response = $this->get('/admin/cmspro/knowledge');
        $this->assertContains($response->getStatusCode(), [302, 401]);
    }

    public function test_全部后台页面渲染成功(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $base = $this->createBase(['name' => '产品手册']);
        $doc = $this->createDocument($base, ['title' => '退换货政策']);

        $pages = [
            '/admin/cmspro/knowledge' => '知识库',
            '/admin/cmspro/knowledge/create' => '新增知识库',
            '/admin/cmspro/knowledge/' . $base->id . '/edit' => '编辑知识库',
            '/admin/cmspro/knowledge/documents' => '文档管理',
            '/admin/cmspro/knowledge/documents/create' => '新增文档',
            '/admin/cmspro/knowledge/documents/upload' => '上传文档',
            '/admin/cmspro/knowledge/documents/' . $doc->id . '/edit' => '编辑文档',
            '/admin/cmspro/knowledge/search' => '检索测试',
            '/admin/cmspro/knowledge/settings' => '检索设置',
        ];

        foreach ($pages as $url => $marker) {
            $response = $this->get($url);
            $response->assertOk();
            $response->assertSee($marker);
            $response->assertSee('<!DOCTYPE html>', false);
            $response->assertSee('CmsProUi/component/pear/css/pear.css', false);
        }
    }

    public function test_文档列表支持双击行预览详情(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $response = $this->get('/admin/cmspro/knowledge/documents');
        $response->assertOk();
        $response->assertSee('双击文档行可预览详细信息');
        $response->assertSee("table.on('rowDouble(table)'", false);
        $response->assertSee('openPreview', false);
    }

    public function test_文档列表包含批量索引入口与状态选项(): void
    {
        $this->actingAdmin();

        $response = $this->get('/admin/cmspro/knowledge/documents');
        $response->assertOk();
        $response->assertSee('id="batchReindexBtn"', false);
        $response->assertSee('批量索引');
        $response->assertSee('name="batch_status"', false);
        $response->assertSee('openBatchReindex', false);
        $response->assertSee('/api/admin/cmspro/knowledge/documents/batch-reindex', false);
    }

    public function test_检索测试页包含对话测试Tab(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $response = $this->get('/admin/cmspro/knowledge/search');
        $response->assertOk();
        $response->assertSee('检索测试');
        $response->assertSee('对话测试');
        $response->assertSee('id="chatSendBtn"', false);
        $response->assertSee('name="chat_mode"', false);
        $response->assertSee('name="chat_model"', false);
        $response->assertSee('CmsProUi/component/marked/marked.min.js', false);
        $response->assertSee('renderMarkdown', false);
        $response->assertSee('sanitizeHtml', false);
        $response->assertSee('createChatPending', false);
        $response->assertSee('chat-progress', false);
        $response->assertSee('chatSending', false);
    }

    public function test_无权限访问后台页面返回403(): void
    {
        $this->actingPlainAdmin();

        $this->get('/admin/cmspro/knowledge')->assertStatus(403);
        $this->get('/admin/cmspro/knowledge/search')->assertStatus(403);
        $this->get('/admin/cmspro/knowledge/settings')->assertStatus(403);
    }

    public function test_不存在资源返回404(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/knowledge/99999/edit')->assertNotFound();
        $this->get('/admin/cmspro/knowledge/documents/99999/edit')->assertNotFound();
    }
}