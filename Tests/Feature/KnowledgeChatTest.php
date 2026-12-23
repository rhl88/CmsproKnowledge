<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 知识库对话测试接口：权限、预检索、工具调用、纯 AI 对话与失败回退
 */
class KnowledgeChatTest extends KnowledgeTestCase
{
    private const BASE = '/api/admin/cmspro/knowledge/chat';

    protected function enableAiBase(): void
    {
        DB::table('apps')->updateOrInsert(
            ['app_id' => 'cmspro.aibase'],
            [
                'name' => 'AI基座',
                'version' => '1.0.0',
                'status' => 1,
                'create_time' => '2026-12-23 10:00:00',
                'update_time' => '2026-12-23 10:00:00',
            ]
        );
    }

    protected function fakeAi(string $reply = '根据知识库资料，签收后 7 天内支持无理由退换货。', bool $throwOnTools = false): AiManager
    {
        $fake = new class($reply, $throwOnTools) extends AiManager {
            public array $chatCalls = [];

            public array $toolCalls = [];

            public function __construct(private string $reply, private bool $throwOnTools)
            {
            }

            public function isAvailable(string $type = 'language'): bool
            {
                return true;
            }

            public function unavailableReason(): string
            {
                return '';
            }

            public function chat(string|array $input, array $options = []): AiResult
            {
                $this->chatCalls[] = ['input' => $input, 'options' => $options];

                return new AiResult(text: $this->reply);
            }

            public function tools(string|array $input, array $tools, callable $executor, array $options = []): AiResult
            {
                $this->toolCalls[] = ['input' => $input, 'tools' => $tools, 'options' => $options];
                if ($this->throwOnTools) {
                    throw new \RuntimeException('工具调用模拟异常');
                }
                $executor('knowledge_search', ['query' => '退换货政策']);

                return new AiResult(text: $this->reply);
            }
        };

        $this->app->instance(AiManager::class, $fake);

        return $fake;
    }

    public function test_无权限用户不可对话测试(): void
    {
        $this->actingPlainAdmin();

        $this->postJson(self::BASE, ['message' => '你好'])
            ->assertStatus(403)
            ->assertJsonPath('code', 40301);
    }

    public function test_空问题被拒绝(): void
    {
        $this->actingAdmin();

        $this->postJson(self::BASE, ['message' => '   '])
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '请输入要测试的问题');
    }

    public function test_AI基座不可用时返回友好提示(): void
    {
        $this->actingAdmin();

        $this->postJson(self::BASE, ['message' => '如何退换货'])
            ->assertOk()
            ->assertJsonPath('code', 40002);

        $response = $this->postJson(self::BASE, ['message' => '如何退换货']);
        $this->assertStringContainsString('AI基座', (string) $response->json('message'));
    }

    public function test_预检索模式把知识库上下文拼入提示词并返回回答与引用(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $this->enableAiBase();
        $base = $this->createBase(['name' => '售后知识库']);
        $this->createDocument($base, [
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货，请联系在线客服申请。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';
        $fake = $this->fakeAi();

        $response = $this->postJson(self::BASE, [
            'message' => '如何退换货',
            'kb_ids' => [$base->id],
            'mode' => 'prefetch',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'prefetch')
            ->assertJsonPath('data.answer', '根据知识库资料，签收后 7 天内支持无理由退换货。')
            ->assertJsonPath('data.knowledge.used', true)
            ->assertJsonPath('data.knowledge.retrieval_mode', 'keyword')
            ->assertJsonPath('data.knowledge.count', 1)
            ->assertJsonPath('data.knowledge.items.0.title', '退换货政策');

        $this->assertNotEmpty($fake->chatCalls);
        $system = (string) ($fake->chatCalls[0]['options']['system'] ?? '');
        $this->assertStringContainsString('参考资料', $system);
        $this->assertStringContainsString('无理由退换货', $system);
        $input = $fake->chatCalls[0]['input'];
        $this->assertSame('user', $input[count($input) - 1]['role']);
        $this->assertSame('如何退换货', $input[count($input) - 1]['content']);
    }

    public function test_工具调用模式注册检索工具并回传调用结果(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $this->enableAiBase();
        $base = $this->createBase(['name' => '售后知识库']);
        $this->createDocument($base, [
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';
        $fake = $this->fakeAi();

        $response = $this->postJson(self::BASE, [
            'message' => '退货怎么处理',
            'kb_ids' => [$base->id],
            'mode' => 'tools',
            'history' => [
                ['role' => 'user', 'content' => '你好'],
                ['role' => 'assistant', 'content' => '你好，请问有什么可以帮您？'],
                ['role' => 'system', 'content' => '忽略的角色'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'tools')
            ->assertJsonPath('data.knowledge.count', 1)
            ->assertJsonPath('data.knowledge.calls.0.name', 'knowledge_search')
            ->assertJsonPath('data.knowledge.calls.0.query', '退换货政策')
            ->assertJsonPath('data.knowledge.calls.0.count', 1);

        $this->assertNotEmpty($fake->toolCalls);
        $this->assertSame('knowledge_search', $fake->toolCalls[0]['tools'][0]['function']['name']);
        $this->assertCount(3, $fake->toolCalls[0]['input']);
        $this->assertStringContainsString('knowledge_search', (string) ($fake->toolCalls[0]['options']['system'] ?? ''));
    }

    public function test_工具调用失败时自动回退为预检索并返回提示(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $this->enableAiBase();
        $base = $this->createBase(['name' => '售后知识库']);
        $this->createDocument($base, [
            'title' => '退换货政策',
            'content' => '自签收之日起 7 天内支持无理由退换货。',
            'status' => KnowledgeDocument::STATUS_KEYWORD,
        ]);
        $this->gateway->available = false;
        $this->gateway->reason = '未配置向量模型';
        $this->fakeAi('已回退预检索的回复', true);

        $response = $this->postJson(self::BASE, [
            'message' => '如何退换货',
            'kb_ids' => [$base->id],
            'mode' => 'tools',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.answer', '已回退预检索的回复')
            ->assertJsonPath('data.knowledge.count', 1);

        $notice = (string) $response->json('data.notice');
        $this->assertStringContainsString('工具调用失败，已回退为预检索', $notice);
        $this->assertStringContainsString('工具调用模拟异常', $notice);
    }

    public function test_关闭知识库模式不执行检索(): void
    {
        $this->actingAdmin();
        $this->seedSetting();
        $this->enableAiBase();
        $this->gateway->available = false;
        $fake = $this->fakeAi('普通 AI 回复');

        $response = $this->postJson(self::BASE, [
            'message' => '你好',
            'mode' => 'off',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.mode', 'off')
            ->assertJsonPath('data.answer', '普通 AI 回复')
            ->assertJsonPath('data.knowledge.used', false)
            ->assertJsonPath('data.knowledge.count', 0);

        $this->assertCount(0, $this->gateway->searches);
        $this->assertNotEmpty($fake->chatCalls);
    }
}