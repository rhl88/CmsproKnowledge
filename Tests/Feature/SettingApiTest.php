<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use App\Models\ConfigItem;

/**
 * 应用设置接口测试
 */
class SettingApiTest extends KnowledgeTestCase
{
    public function test_无权限用户不可读写设置(): void
    {
        $this->actingPlainAdmin();

        $this->getJson('/api/admin/cmspro/knowledge/settings')->assertStatus(403)->assertJsonPath('code', 40301);
        $this->postJson('/api/admin/cmspro/knowledge/settings/save', ['configs' => []])->assertStatus(403);
    }

    public function test_读取设置返回配置组与默认向量模型选项(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $response = $this->getJson('/api/admin/cmspro/knowledge/settings');

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.configs.embedding_model', '')
            ->assertJsonPath('data.configs.chunk_size', '800')
            ->assertJsonPath('data.configs.default_limit', '5')
            ->assertJsonPath('data.groupList.0.title', '检索设置');

        $options = $response->json('data.groupList.0.items.0.options');
        $this->assertArrayHasKey('', $options);
        $this->assertSame('AI 基座默认向量模型', $options['']);
    }

    public function test_保存有效设置(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $response = $this->postJson('/api/admin/cmspro/knowledge/settings/save', [
            'configs' => [
                'embedding_model' => '',
                'rerank_enabled' => '1',
                'chunk_size' => '1200',
                'chunk_overlap' => '200',
                'default_limit' => '8',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.configs.rerank_enabled', '1')
            ->assertJsonPath('data.configs.chunk_size', '1200')
            ->assertJsonPath('data.configs.default_limit', '8');

        $this->assertSame('1', ConfigItem::where('code', 'app_cmspro_knowledge_rerank_enabled')->value('value'));
        $this->assertSame('1200', ConfigItem::where('code', 'app_cmspro_knowledge_chunk_size')->value('value'));
        $this->assertSame('200', ConfigItem::where('code', 'app_cmspro_knowledge_chunk_overlap')->value('value'));
        $this->assertSame('8', ConfigItem::where('code', 'app_cmspro_knowledge_default_limit')->value('value'));
    }

    public function test_保存非法参数被拒绝(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $cases = [
            [['chunk_size' => '50'], '切片长度'],
            [['chunk_size' => '4001'], '切片长度'],
            [['chunk_overlap' => '-1'], '片段重叠'],
            [['chunk_overlap' => '501'], '片段重叠'],
            [['default_limit' => '0'], '召回数量'],
            [['default_limit' => '21'], '召回数量'],
            [['embedding_model' => 'unknown-model'], '向量模型不可用'],
        ];

        foreach ($cases as [$override, $expectedMessage]) {
            $configs = array_merge([
                'embedding_model' => '',
                'rerank_enabled' => '0',
                'chunk_size' => '800',
                'chunk_overlap' => '100',
                'default_limit' => '5',
            ], $override);

            $response = $this->postJson('/api/admin/cmspro/knowledge/settings/save', ['configs' => $configs]);
            $response->assertOk()->assertJsonPath('code', 40001);
            $this->assertStringContainsString($expectedMessage, (string) $response->json('message'));
        }

        $this->assertSame('800', ConfigItem::where('code', 'app_cmspro_knowledge_chunk_size')->value('value'));
    }

    public function test_非法重排开关归一为关闭(): void
    {
        $this->actingAdmin();
        $this->seedSetting();

        $this->postJson('/api/admin/cmspro/knowledge/settings/save', [
            'configs' => [
                'embedding_model' => '',
                'rerank_enabled' => 'not-a-bool',
                'chunk_size' => '800',
                'chunk_overlap' => '100',
                'default_limit' => '5',
            ],
        ])->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.configs.rerank_enabled', '0');
    }
}