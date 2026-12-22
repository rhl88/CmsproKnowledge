<?php

namespace App\Apps\CmsproKnowledge\Tests;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use App\Apps\CmsproKnowledge\Services\VectorGateway;
use App\Enums\Status;
use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AI 知识库 · 测试基类
 *
 * 说明：
 * 1. 应用迁移不会被框架 migrate 自动加载（应用未安装），测试内直接执行 Migrations 目录下的 up()
 * 2. 应用 ServiceProvider 仅对已安装应用注册，测试环境需手动注册以加载路由 / 视图命名空间 / helpers
 * 3. VectorGateway 用 FakeVectorGateway 替换，避免测试触达真实 AI 基座
 */
abstract class KnowledgeTestCase extends TestCase
{
    use RefreshDatabase;

    protected FakeVectorGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runKnowledgeMigrations();
        $this->registerKnowledgeProvider();

        $this->gateway = new FakeVectorGateway();
        $this->app->instance(VectorGateway::class, $this->gateway);
    }

    protected function runKnowledgeMigrations(): void
    {
        foreach (glob(__DIR__ . '/../Migrations/*.php') ?: [] as $file) {
            $migration = require $file;
            if (is_object($migration) && method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    protected function registerKnowledgeProvider(): void
    {
        $provider = $this->app->register(\App\Apps\CmsproKnowledge\ServiceProvider::class);
        if ($provider && method_exists($provider, 'boot')) {
            $this->app->call([$provider, 'boot']);
        }

        $this->app->make('router')->getRoutes()->refreshNameLookups();
    }

    protected function actingAdmin(): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'admin_' . uniqid(),
            'password' => bcrypt('123456'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        $role = AdminRole::firstOrCreate(
            ['code' => 'super_admin'],
            [
                'name' => '超级管理员',
                'description' => '系统内置超级管理员',
                'parent_id' => 0,
                'sort' => 0,
                'status' => Status::ENABLED,
            ]
        );
        $admin->roles()->attach($role->id);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function actingPlainAdmin(): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'plain_' . uniqid(),
            'password' => bcrypt('123456'),
            'name' => '普通管理员',
            'status' => 1,
        ]);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * @param array<int,string> $codes
     */
    protected function actingAdminWithPermissions(array $codes): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'perm_' . uniqid(),
            'password' => bcrypt('123456'),
            'name' => '受限管理员',
            'status' => 1,
        ]);

        $role = AdminRole::create([
            'code' => 'role_' . uniqid(),
            'name' => '受限角色',
            'description' => '测试用受限角色',
            'parent_id' => 0,
            'sort' => 0,
            'status' => Status::ENABLED,
        ]);

        $permissionIds = [];
        foreach ($codes as $code) {
            $permission = AdminPermission::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $code,
                    'module' => 'AI知识库',
                    'app_id' => 'cmspro.knowledge',
                    'status' => Status::ENABLED,
                ]
            );
            $permissionIds[] = $permission->id;
        }

        $role->permissions()->attach($permissionIds);
        $admin->roles()->attach($role->id);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * @param array<string,mixed> $overrides
     */
    protected function createBase(array $overrides = []): KnowledgeBase
    {
        static $sequence = 0;
        $sequence++;

        return KnowledgeBase::create(array_merge([
            'name' => '测试知识库' . $sequence,
            'description' => '用于自动化测试的知识库',
            'collection' => 'kb_test_' . $sequence . '_' . bin2hex(random_bytes(4)),
            'status' => KnowledgeBase::STATUS_ENABLED,
            'document_count' => 0,
            'chunk_count' => 0,
        ], $overrides));
    }

    /**
     * @param array<string,mixed> $overrides
     */
    protected function createDocument(KnowledgeBase $base, array $overrides = []): KnowledgeDocument
    {
        static $sequence = 0;
        $sequence++;

        $content = (string) ($overrides['content'] ?? '这是一段用于测试的知识库文档正文。');

        return KnowledgeDocument::create(array_merge([
            'kb_id' => $base->id,
            'title' => '测试文档' . $sequence,
            'source_type' => KnowledgeDocument::SOURCE_TEXT,
            'file_name' => '',
            'content' => $content,
            'content_hash' => hash('sha256', $content),
            'document_key' => 'kbdoc_test_' . $sequence . '_' . bin2hex(random_bytes(4)),
            'status' => KnowledgeDocument::STATUS_READY,
            'chunk_count' => 2,
            'char_count' => mb_strlen($content),
            'error_message' => '',
            'last_index_at' => now(),
        ], $overrides));
    }

    /**
     * 写入一份应用配置（模拟安装时 seed 的配置组与配置项）
     */
    protected function seedSetting(): void
    {
        $group = ConfigGroup::create([
            'name' => '检索设置',
            'code' => 'app_cmspro_knowledge_retrieval_settings',
            'app_id' => 'cmspro.knowledge',
            'sort' => 1,
            'status' => Status::ENABLED,
        ]);

        $items = [
            'embedding_model' => ['向量模型', 'select', '', ['向量模型' => 'AI 基座默认向量模型']],
            'rerank_enabled' => ['结果重排', 'switch', '0', null],
            'chunk_size' => ['切片长度', 'number', '800', null],
            'chunk_overlap' => ['片段重叠', 'number', '100', null],
            'default_limit' => ['召回数量', 'number', '5', null],
        ];

        $sort = 1;
        foreach ($items as $name => $def) {
            ConfigItem::create([
                'group_id' => $group->id,
                'name' => $def[0],
                'code' => 'app_cmspro_knowledge_' . $name,
                'value' => $def[2],
                'type' => $def[1],
                'options' => $def[3],
                'tips' => '测试提示',
                'sort' => $sort++,
                'status' => Status::ENABLED,
            ]);
        }
    }
}