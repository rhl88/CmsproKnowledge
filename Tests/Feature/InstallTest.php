<?php

namespace App\Apps\CmsproKnowledge\Tests\Feature;

use App\Apps\CmsproKnowledge\Install;
use App\Apps\CmsproKnowledge\Tests\KnowledgeTestCase;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;

/**
 * 安装 / 卸载 / 配置同步测试
 */
class InstallTest extends KnowledgeTestCase
{
    public function test_安装同步配置组配置项并保留已保存值(): void
    {
        $install = new Install();
        $install->install();

        $group = ConfigGroup::where('code', 'app_cmspro_knowledge_retrieval_settings')->first();
        $this->assertNotNull($group);
        $this->assertSame('cmspro.knowledge', $group->app_id);
        $this->assertSame('检索设置', $group->name);

        $item = ConfigItem::where('code', 'app_cmspro_knowledge_chunk_size')->first();
        $this->assertNotNull($item);
        $this->assertSame('800', $item->value);
        $this->assertSame('number', $item->type);

        // 管理员改过的值重复安装不被覆盖
        $item->value = '1500';
        $item->save();

        $install->install();
        $this->assertSame('1500', $item->fresh()->value);

        // 幂等：配置组不重复
        $this->assertSame(1, ConfigGroup::where('code', 'app_cmspro_knowledge_retrieval_settings')->count());
        $this->assertSame(5, ConfigItem::where('code', 'like', 'app_cmspro_knowledge_%')->count());
    }

    public function test_卸载清理配置并回滚数据表(): void
    {
        $install = new Install();
        $install->install();

        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_knowledge_bases'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_knowledge_documents'));

        $install->uninstall();

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_knowledge_bases'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_knowledge_documents'));
        $this->assertSame(0, ConfigGroup::where('app_id', 'cmspro.knowledge')->count());
        $this->assertSame(0, ConfigItem::where('code', 'like', 'app_cmspro_knowledge_%')->count());
    }
}