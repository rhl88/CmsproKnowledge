<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use Illuminate\Http\UploadedFile;

/**
 * 知识库文档接口测试：CRUD、上传、索引与重新索引
 */
class KnowledgeDocumentApiTest extends KnowledgeTestCase
{
    public function test_无权限用户访问文档接口返回403(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/documents')->assertStatus(403)->assertJsonPath('code', 40301);
        $this->postJson('/api/admin/cmspro/knowledge/documents', [])->assertStatus(403);
    }

    public function test_新增文档完成索引并刷新知识库计数(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $response = $this->postJson('/api/admin/cmspro/knowledge/documents', [
            'kb_id' => $base->id,
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货。',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.chunk_count', 2)
            ->assertJsonPath('data.source_type', 'text');

        $docId = (int) $response->json('data.id');
        $doc = KnowledgeDocument::findOrFail($docId);
        $this->assertSame($base->id, (int) $doc->kb_id);
        $this->assertNotEmpty($doc->document_key);

        $this->assertCount(1, $this->gateway->ingested);
        $options = $this->gateway->ingested[0]['options'];
        $this->assertSame($base->collection, $options['collection']);
        $this->assertSame('cmspro.knowledge', $options['consumer']);
        $this->assertSame('knowledge_document', $options['biz_type']);
        $this->assertSame($docId, $options['biz_id']);
        $this->assertSame($doc->document_key, $options['document_key']);
        $this->assertSame(800, $options['chunk_size']);
        $this->assertSame(100, $options['overlap']);

        $base->refresh();
        $this->assertSame(1, (int) $base->document_count);
        $this->assertSame(2, (int) $base->chunk_count);

        $list = $this->getJson('/api/admin/cmspro/knowledge/documents?kb_id=' . $base->id . '&page=1&per_page=15');
        $list->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.title', '退换货政策')
            ->assertJsonPath('data.items.0.kb_name', $base->name)
            ->assertJsonPath('data.items.0.status_label', '已索引');

        $this->getJson('/api/admin/cmspro/knowledge/documents/' . $docId)
            ->assertOk()
            ->assertJsonPath('data.content', '自签收之日起 7 天内支持无理由退换货。');
    }

    public function test_AI基座不可用时保存文档进入关键词模式_恢复后可重新索引(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $this->gateway->available = false;
        $this->gateway->reason = 'AI 基座未启用或尚未配置可用的向量模型（Embedding）';

        $response = $this->postJson('/api/admin/cmspro/knowledge/documents', [
            'kb_id' => $base->id,
            'title' => '待索引文档',
            'content' => '文档内容会在 AI 基座恢复后重新索引。',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'keyword')
            ->assertJsonPath('data.status_label', '关键词模式');

        $this->assertStringContainsString('关键词检索', (string) $response->json('message'));
        $docId = (int) $response->json('data.id');
        $this->assertStringContainsString('向量模型', (string) KnowledgeDocument::findOrFail($docId)->error_message);
        $this->assertSame(1, (int) $base->refresh()->document_count);
        $this->assertSame(0, (int) $base->chunk_count);
        $this->assertCount(0, $this->gateway->ingested);

        // 关键词模式下应能直接检索命中
        $keywordResult = cmspro_knowledge_search('重新索引', [$base->id]);
        $this->assertSame('keyword', $keywordResult['mode']);
        $this->assertSame(1, $keywordResult['count']);
        $this->assertSame('待索引文档', $keywordResult['items'][0]['title']);

        // 恢复 AI 基座后重新索引
        $this->gateway->available = true;
        $this->gateway->reason = '';

        $reindex = $this->postJson('/api/admin/cmspro/knowledge/documents/' . $docId . '/reindex');
        $reindex->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'ready');

        $base->refresh();
        $this->assertSame(1, (int) $base->document_count);
        $this->assertSame(2, (int) $base->chunk_count);
    }

    public function test_向量化异常时文档保存为失败状态(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $this->gateway->failIngest = true;

        $response = $this->postJson('/api/admin/cmspro/knowledge/documents', [
            'kb_id' => $base->id,
            'title' => '异常文档',
            'content' => '模拟向量服务异常',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.chunk_count', 0);

        $this->assertStringContainsString('模拟异常', (string) $response->json('data.error_message'));
        $this->assertDatabaseHas('app_cmspro_knowledge_documents', [
            'title' => '异常文档',
            'status' => KnowledgeDocument::STATUS_FAILED,
        ]);
    }

    public function test_向量模型不支持Embedding协议时降级关键词检索(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $this->gateway->failIngest = true;
        $this->gateway->failIngestMessage = 'Protocol conversion is not supported';

        $response = $this->postJson('/api/admin/cmspro/knowledge/documents', [
            'kb_id' => $base->id,
            'title' => '协议不兼容文档',
            'content' => '当向量模型不支持 Embedding 协议时仍应可通过关键词检索命中。',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'keyword')
            ->assertJsonPath('data.status_label', '关键词模式')
            ->assertJsonPath('data.chunk_count', 0);

        $this->assertStringContainsString('关键词检索', (string) $response->json('message'));
        $this->assertStringContainsString('不支持 Embedding 协议', (string) $response->json('data.error_message'));
        $this->assertDatabaseHas('app_cmspro_knowledge_documents', [
            'title' => '协议不兼容文档',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);

        $docId = (int) $response->json('data.id');
        $reindex = $this->postJson('/api/admin/cmspro/knowledge/documents/' . $docId . '/reindex');
        $reindex->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.status', 'keyword');
        $this->assertStringContainsString('关键词检索', (string) $reindex->json('message'));
    }

    public function test_编辑文档切换知识库会清理旧向量并刷新两个知识库计数(): void
    {
        $this->actingAdmin();
        $baseA = $this->createBase(['name' => '知识库A']);
        $baseB = $this->createBase(['name' => '知识库B']);
        $doc = $this->createDocument($baseA, ['status' => KnowledgeDocument::STATUS_FAILED, 'chunk_count' => 0]);
        $baseA->update(['document_count' => 0, 'chunk_count' => 0]);

        $response = $this->putJson('/api/admin/cmspro/knowledge/documents/' . $doc->id, [
            'kb_id' => $baseB->id,
            'title' => '迁移后的文档',
            'content' => '新的正文内容',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.kb_id', $baseB->id)
            ->assertJsonPath('data.title', '迁移后的文档')
            ->assertJsonPath('data.status', 'ready');

        $this->assertNotEmpty($this->gateway->forgottenDocuments);
        $this->assertSame($baseA->collection, $this->gateway->forgottenDocuments[0]['collection']);
        $this->assertSame($baseB->collection, $this->gateway->ingested[0]['options']['collection']);

        $this->assertSame(0, (int) $baseA->refresh()->document_count);
        $this->assertSame(1, (int) $baseB->refresh()->document_count);
    }

    public function test_上传文本文件创建文档(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $file = UploadedFile::fake()->createWithContent('faq.md', "# 常见问题\n\n如何申请发票？");

        $response = $this->post('/api/admin/cmspro/knowledge/documents/upload', [
            'kb_id' => $base->id,
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.title', 'faq')
            ->assertJsonPath('data.source_type', 'file')
            ->assertJsonPath('data.file_name', 'faq.md')
            ->assertJsonPath('data.status', 'ready');

        $this->assertSame(1, KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_FILE)->count());
    }

    public function test_上传非法格式或超大文件被拒绝(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $exe = UploadedFile::fake()->createWithContent('virus.exe', 'not allowed');
        $this->post('/api/admin/cmspro/knowledge/documents/upload', [
            'kb_id' => $base->id,
            'file' => $exe,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('code', 40001);

        $withoutFile = $this->post('/api/admin/cmspro/knowledge/documents/upload', [
            'kb_id' => $base->id,
        ], ['Accept' => 'application/json']);
        $withoutFile->assertOk()->assertJsonPath('code', 40001)->assertJsonPath('message', '请选择要上传的文件');

        $this->assertSame(0, KnowledgeDocument::count());
    }

    public function test_删除文档清理向量并刷新计数(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $doc = $this->createDocument($base);
        $base->update(['document_count' => 1, 'chunk_count' => 2]);

        $this->deleteJson('/api/admin/cmspro/knowledge/documents/' . $doc->id)
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseMissing('app_cmspro_knowledge_documents', ['id' => $doc->id]);
        $this->assertSame($base->collection, $this->gateway->forgottenDocuments[0]['collection']);
        $this->assertSame($doc->document_key, $this->gateway->forgottenDocuments[0]['document_key']);
        $this->assertSame(0, (int) $base->refresh()->document_count);
        $this->assertSame(0, (int) $base->chunk_count);
    }

    public function test_批量索引按状态游标分批执行(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $pending1 = $this->createDocument($base, ['title' => '待索引一', 'status' => KnowledgeDocument::STATUS_PENDING, 'chunk_count' => 0]);
        $pending2 = $this->createDocument($base, ['title' => '待索引二', 'status' => KnowledgeDocument::STATUS_PENDING, 'chunk_count' => 0]);
        $failed = $this->createDocument($base, ['title' => '失败文档', 'status' => KnowledgeDocument::STATUS_FAILED, 'chunk_count' => 0, 'error_message' => '模拟失败']);
        $keyword = $this->createDocument($base, ['title' => '关键词文档', 'status' => KnowledgeDocument::STATUS_KEYWORD, 'chunk_count' => 0]);
        $ready = $this->createDocument($base, ['title' => '已索引文档', 'status' => KnowledgeDocument::STATUS_READY]);

        $first = $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'pending',
            'batch_size' => 1,
        ]);

        $first->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.batch_processed', 1)
            ->assertJsonPath('data.indexed', 1)
            ->assertJsonPath('data.failed', 0)
            ->assertJsonPath('data.done', false)
            ->assertJsonPath('data.next_id', (int) $pending1->id);

        $pending1->refresh();
        $this->assertSame(KnowledgeDocument::STATUS_READY, $pending1->status);
        $this->assertSame(KnowledgeDocument::STATUS_PENDING, $pending2->refresh()->status);

        $second = $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'pending',
            'after_id' => $first->json('data.next_id'),
            'batch_size' => 1,
        ]);

        $second->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.batch_processed', 1)
            ->assertJsonPath('data.indexed', 1)
            ->assertJsonPath('data.done', true)
            ->assertJsonPath('data.next_id', (int) $pending2->id);

        $this->assertSame(KnowledgeDocument::STATUS_READY, $pending2->refresh()->status);
        $this->assertSame(KnowledgeDocument::STATUS_FAILED, $failed->refresh()->status);
        $this->assertSame(KnowledgeDocument::STATUS_KEYWORD, $keyword->refresh()->status);
        $this->assertSame(KnowledgeDocument::STATUS_READY, $ready->refresh()->status);

        $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'failed',
            'batch_size' => 10,
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.batch_processed', 1)
            ->assertJsonPath('data.indexed', 1)
            ->assertJsonPath('data.done', true);
        $this->assertSame(KnowledgeDocument::STATUS_READY, $failed->refresh()->status);
    }

    public function test_批量索引全部状态排除源缺失并按知识库过滤(): void
    {
        $this->actingAdmin();
        $baseA = $this->createBase(['name' => '批量索引库A']);
        $baseB = $this->createBase(['name' => '批量索引库B']);
        $pendingA = $this->createDocument($baseA, ['title' => '库A待索引', 'status' => KnowledgeDocument::STATUS_PENDING, 'chunk_count' => 0]);
        $pendingB = $this->createDocument($baseB, ['title' => '库B待索引', 'status' => KnowledgeDocument::STATUS_PENDING, 'chunk_count' => 0]);
        $missing = $this->createDocument($baseA, ['title' => '源缺失文档', 'status' => KnowledgeDocument::STATUS_MISSING, 'chunk_count' => 0]);

        $filtered = $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'pending',
            'kb_id' => $baseA->id,
            'batch_size' => 10,
        ]);

        $filtered->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.batch_processed', 1)
            ->assertJsonPath('data.done', true);

        $this->assertSame(KnowledgeDocument::STATUS_READY, $pendingA->refresh()->status);
        $this->assertSame(KnowledgeDocument::STATUS_PENDING, $pendingB->refresh()->status);

        $all = $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', [
            'status' => 'all',
            'kb_id' => $baseA->id,
            'batch_size' => 10,
        ]);

        $all->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.batch_processed', 1)
            ->assertJsonPath('data.done', true);

        $this->assertSame(KnowledgeDocument::STATUS_MISSING, $missing->refresh()->status);
        $this->assertSame(KnowledgeDocument::STATUS_PENDING, $pendingB->refresh()->status);
    }

    public function test_批量索引权限与状态参数校验(): void
    {
        $this->actingPlainAdmin();
        $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', ['status' => 'pending'])
            ->assertStatus(403)
            ->assertJsonPath('code', 40301);

        $this->actingAdmin();
        $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', ['status' => 'source_missing'])
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '请选择要索引的文档状态');

        $this->postJson('/api/admin/cmspro/knowledge/documents/batch-reindex', ['status' => ''])
            ->assertOk()
            ->assertJsonPath('code', 40001);
    }

    public function test_必填校验(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();

        $this->postJson('/api/admin/cmspro/knowledge/documents', ['kb_id' => 99999, 'title' => '标题', 'content' => '正文'])
            ->assertOk()->assertJsonPath('code', 40001)->assertJsonPath('message', '请选择有效的知识库');

        $this->postJson('/api/admin/cmspro/knowledge/documents', ['kb_id' => $base->id, 'title' => ' ', 'content' => '正文'])
            ->assertOk()->assertJsonPath('code', 40001)->assertJsonPath('message', '请输入文档标题');

        $this->postJson('/api/admin/cmspro/knowledge/documents', ['kb_id' => $base->id, 'title' => '标题', 'content' => '  '])
            ->assertOk()->assertJsonPath('code', 40001)->assertJsonPath('message', '请输入文档正文');
    }
}