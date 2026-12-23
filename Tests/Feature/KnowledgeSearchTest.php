<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;

/**
 * 知识库检索接口测试：权限、跨知识库合并、过滤、降级
 */
class KnowledgeSearchTest extends KnowledgeTestCase
{
    public function test_无权限用户不可检索(): void
    {
        $this->actingPlainAdmin();

        $this->postJson('/api/admin/cmspro/knowledge/search', ['query' => '测试'])
            ->assertStatus(403)
            ->assertJsonPath('code', 40301);
    }

    public function test_空检索内容被拒绝(): void
    {
        $this->actingAdmin();

        $this->postJson('/api/admin/cmspro/knowledge/search', ['query' => '   '])
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '请输入检索内容');
    }

    public function test_AI基座不可用时自动降级为关键词检索(): void
    {
        $this->actingAdmin();
        $base = $this->createBase(['name' => '售后知识库']);
        $this->createDocument($base, [
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货，请联系在线客服申请。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->createDocument($base, [
            'title' => '发票说明',
            'content' => '发票将在订单完成后 3 个工作日内开具。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);

        $this->gateway->available = false;
        $this->gateway->reason = '未安装或未启用「AI基座」应用';

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', ['query' => '如何退换货']);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'keyword')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.title', '退换货政策')
            ->assertJsonPath('data.items.0.match_type', 'keyword');

        $this->assertStringContainsString('未安装或未启用', (string) $response->json('data.fallback_reason'));
        $this->assertStringContainsString('无理由退换货', (string) $response->json('data.context'));
        $this->assertCount(0, $this->gateway->searches);
    }

    public function test_显式关键词模式不依赖向量且标题命中排序优先(): void
    {
        $this->actingAdmin();
        $baseA = $this->createBase(['name' => '知识库A']);
        $baseB = $this->createBase(['name' => '知识库B']);
        $disabled = $this->createBase(['name' => '停用库', 'status' => KnowledgeBase::STATUS_DISABLED]);
        $this->createDocument($baseA, [
            'title' => '退换货政策',
            'content' => '商品支持 7 天无理由退换货。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->createDocument($baseB, [
            'title' => '售后流程',
            'content' => '客户如需退换货，请先联系客服登记。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->createDocument($disabled, [
            'title' => '停用库退换货',
            'content' => '退换货不应命中停用知识库。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '退换货',
            'mode' => 'keyword',
            'limit' => 5,
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'keyword')
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.items.0.title', '退换货政策')
            ->assertJsonPath('data.items.0.kb_name', '知识库A');

        $this->assertCount(0, $this->gateway->searches);
        $this->assertGreaterThan(
            (float) $response->json('data.items.1.score'),
            (float) $response->json('data.items.0.score')
        );
    }

    public function test_关键词检索支持最低相似度过滤与无结果空结构(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $this->createDocument($base, [
            'title' => '退货政策',
            'content' => '支持 7 天退货，退货运费由买家承担。',
        ]);
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';

        $none = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '发票抬头怎么修改',
            'mode' => 'keyword',
        ]);
        $none->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.context', '');

        $filtered = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '退货政策 发票',
            'mode' => 'keyword',
            'min_score' => 0.95,
        ]);
        $filtered->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.count', 0);
    }

    public function test_向量检索异常时自动降级为关键词检索(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $this->createDocument($base, [
            'title' => '公众号自动回复',
            'content' => '自动回复可以引用知识库内容作为依据。',
        ]);
        // 让网关 search 抛异常：Fake 网关 search 依赖 resultsByCollection，无异常开关，改为覆盖 gateway 实例
        $this->app->instance(\App\Apps\CmsproKnowledge\Services\VectorGateway::class, new class extends \App\Apps\CmsproKnowledge\Services\VectorGateway {
            public function available(): bool { return true; }
            public function unavailableReason(): string { return ''; }
            public function search(string $query, array $options): array { throw new \RuntimeException('向量服务超时'); }
        });

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', ['query' => '自动回复']);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'keyword')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.title', '公众号自动回复');
        $this->assertStringContainsString('向量服务超时', (string) $response->json('data.fallback_reason'));
    }

    public function test_默认检索全部启用知识库并合并排序(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $baseA = $this->createBase(['name' => '知识库A']);
        $baseB = $this->createBase(['name' => '知识库B']);
        $disabled = $this->createBase(['name' => '已停用库', 'status' => KnowledgeBase::STATUS_DISABLED]);
        $docA = $this->createDocument($baseA, ['title' => 'A 文档']);
        $docB = $this->createDocument($baseB, ['title' => 'B 文档']);

        $this->gateway->resultsByCollection = [
            $baseA->collection => [[
                'content' => 'A 库命中的内容',
                'title' => 'A 片段',
                'score' => 0.61,
                'biz_type' => 'knowledge_document',
                'biz_id' => $docA->id,
                'metadata' => ['kb_id' => $baseA->id],
            ]],
            $baseB->collection => [[
                'content' => 'B 库命中的内容',
                'title' => 'B 片段',
                'score' => 0.92,
                'biz_type' => 'knowledge_document',
                'biz_id' => $docB->id,
                'metadata' => ['kb_id' => $baseB->id],
            ]],
            $disabled->collection => [[
                'content' => '不应该被检索',
                'title' => '停用库片段',
                'score' => 0.99,
                'biz_type' => 'knowledge_document',
                'biz_id' => 0,
            ]],
        ];

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '如何退换货',
            'kb_ids' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.items.0.kb_name', '知识库B')
            ->assertJsonPath('data.items.0.score', 0.92)
            ->assertJsonPath('data.items.0.document_id', $docB->id)
            ->assertJsonPath('data.items.1.kb_name', '知识库A')
            ->assertJsonPath('data.items.1.score', 0.61);

        $context = (string) $response->json('data.context');
        $this->assertStringContainsString('B 库命中的内容', $context);
        $this->assertStringContainsString('A 库命中的内容', $context);
        $this->assertStringNotContainsString('不应该被检索', $context);

        $this->assertCount(2, $this->gateway->searches);
        $collections = array_map(static fn ($s) => $s['options']['collection'], $this->gateway->searches);
        $this->assertContains($baseA->collection, $collections);
        $this->assertContains($baseB->collection, $collections);
        $this->assertNotContains($disabled->collection, $collections);

        $firstOptions = $this->gateway->searches[0]['options'];
        $this->assertSame('cmspro.knowledge', $firstOptions['consumer']);
        $this->assertSame(5, $firstOptions['limit']);
        $this->assertFalse($firstOptions['rerank']);
    }

    public function test_指定知识库与数量限制(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $baseA = $this->createBase(['name' => '知识库A']);
        $baseB = $this->createBase(['name' => '知识库B']);
        $docA = $this->createDocument($baseA);

        $this->gateway->resultsByCollection = [
            $baseA->collection => [
                ['content' => '片段1', 'title' => '标题1', 'score' => 0.8, 'biz_type' => 'knowledge_document', 'biz_id' => $docA->id],
                ['content' => '片段2', 'title' => '标题2', 'score' => 0.7, 'biz_type' => 'knowledge_document', 'biz_id' => $docA->id],
            ],
            $baseB->collection => [
                ['content' => 'B 片段', 'title' => '标题B', 'score' => 0.95, 'biz_type' => 'knowledge_document', 'biz_id' => 0],
            ],
        ];

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '测试',
            'kb_ids' => [$baseA->id],
            'limit' => 1,
            'rerank' => 1,
            'min_score' => 0.5,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.title', '标题1');

        $this->assertCount(1, $this->gateway->searches);
        $this->assertSame($baseA->collection, $this->gateway->searches[0]['options']['collection']);
        $this->assertSame(1, $this->gateway->searches[0]['options']['limit']);
        $this->assertSame(0.5, $this->gateway->searches[0]['options']['min_score']);
        $this->assertTrue($this->gateway->searches[0]['options']['rerank']);
    }

    public function test_无结果时返回空结构(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $this->gateway->resultsByCollection = [];

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '没有匹配的问题',
            'kb_ids' => [$base->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.context', '');
    }

    public function test_关键词检索分批扫描大文档仍能命中后续批次(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';

        // 目标文档最早创建，按 id 倒序候选排序时落在后续批次
        $target = $this->createDocument($base, [
            'title' => '目标大文档',
            'content' => str_repeat('普通内容。', 15000) . '蓝鲸交付流程说明如下。' . str_repeat('补充内容。', 15000),
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        for ($i = 0; $i < 6; $i++) {
            $this->createDocument($base, [
                'title' => '普通大文档' . $i,
                'content' => str_repeat('无关说明。', 10000),
                'status' => KnowledgeDocument::STATUS_KEYWORD,
            ]);
        }

        $response = $this->postJson('/api/admin/cmspro/knowledge/search', [
            'query' => '蓝鲸交付流程',
            'mode' => 'keyword',
            'limit' => 5,
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'keyword')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.document_id', $target->id)
            ->assertJsonPath('data.items.0.title', '目标大文档');

        $this->assertStringContainsString('蓝鲸交付流程', (string) $response->json('data.items.0.content'));
    }

    public function test_全局助手函数可被其它应用调用(): void
    {
        $this->actingAdmin();
        $base = $this->createBase();
        $doc = $this->createDocument($base);
        $this->gateway->resultsByCollection = [
            $base->collection => [[
                'content' => '公众号自动回复依据知识库内容',
                'title' => '自动回复',
                'score' => 0.88,
                'biz_type' => 'knowledge_document',
                'biz_id' => $doc->id,
            ]],
        ];

        $result = cmspro_knowledge_search('自动回复依据', [$base->id], ['limit' => 3]);

        $this->assertSame(1, $result['count']);
        $this->assertSame('自动回复', $result['items'][0]['title']);
        $this->assertStringContainsString('知识库内容', $result['context']);
    }
}