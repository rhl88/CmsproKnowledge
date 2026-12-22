<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Services\KnowledgeToolService;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;

/**
 * 知识库工具服务测试：工具定义、执行检索、知识库范围与异常
 */
class KnowledgeToolServiceTest extends KnowledgeTestCase
{
    public function test_工具定义符合OpenAI函数调用形状(): void
    {
        $service = app(KnowledgeToolService::class);
        $definition = $service->definition();

        $this->assertSame('function', $definition['type']);
        $this->assertSame(KnowledgeToolService::TOOL_NAME, $definition['function']['name']);
        $this->assertNotEmpty($definition['function']['description']);
        $this->assertSame('object', $definition['function']['parameters']['type']);
        $this->assertSame(['query'], $definition['function']['parameters']['required']);
        $this->assertArrayHasKey('query', $definition['function']['parameters']['properties']);
        $this->assertArrayHasKey('kb_ids', $definition['function']['parameters']['properties']);
        $this->assertArrayHasKey('limit', $definition['function']['parameters']['properties']);
    }

    public function test_执行工具调用返回精简片段与上下文(): void
    {
        $base = $this->createBase(['name' => '售后知识库']);
        $this->createDocument($base, [
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货，请联系客服申请。',
        ]);
        $this->createDocument($base, [
            'title' => '发票说明',
            'content' => '发票将在订单完成后 3 个工作日内开具。',
        ]);

        // 无向量模型时也走关键词降级，工具依然可用
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';

        $service = app(KnowledgeToolService::class);
        $result = $service->run(KnowledgeToolService::TOOL_NAME, [
            'query' => '退换货怎么申请',
            'kb_ids' => [$base->id],
            'limit' => 3,
        ]);

        $this->assertSame('退换货怎么申请', $result['query']);
        $this->assertSame('keyword', $result['mode']);
        $this->assertSame(1, $result['count']);
        $this->assertSame('退换货政策', $result['items'][0]['title']);
        $this->assertStringContainsString('无理由退换货', $result['context']);
        $this->assertStringContainsString('请优先依据', $result['hint']);
        $this->assertArrayNotHasKey('document_id', $result['items'][0]);
    }

    public function test_未命中时返回空片段与说明(): void
    {
        $base = $this->createBase();
        $this->createDocument($base, ['title' => '退货政策', 'content' => '支持 7 天退货。']);
        $this->gateway->available = false;

        $result = app(KnowledgeToolService::class)->run(KnowledgeToolService::TOOL_NAME, [
            'query' => '发票抬头怎么修改',
        ]);

        $this->assertSame(0, $result['count']);
        $this->assertSame([], $result['items']);
        $this->assertSame('', $result['context']);
        $this->assertStringContainsString('未检索到', $result['hint']);
    }

    public function test_缺少检索词或工具名错误抛出异常(): void
    {
        $service = app(KnowledgeToolService::class);

        $this->expectException(\InvalidArgumentException::class);
        $service->run('unknown_tool', ['query' => '测试']);
    }

    public function test_缺少query参数抛出异常(): void
    {
        $service = app(KnowledgeToolService::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('缺少检索参数 query');
        $service->run(KnowledgeToolService::TOOL_NAME, ['query' => '  ']);
    }

    public function test_助手函数提供工具定义与执行入口(): void
    {
        $base = $this->createBase(['name' => '产品资料']);
        $this->createDocument($base, [
            'title' => '产品保修',
            'content' => '主机保修一年，配件保修三个月。',
        ]);
        $this->gateway->available = false;

        $definition = cmspro_knowledge_tool_definition();
        $this->assertSame(KnowledgeToolService::TOOL_NAME, $definition['function']['name']);

        $result = cmspro_knowledge_tool_run(KnowledgeToolService::TOOL_NAME, ['query' => '保修多久']);
        $this->assertSame(1, $result['count']);
        $this->assertSame('产品保修', $result['items'][0]['title']);
    }
}