<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 连接器增加每天自动同步执行时间（HH:MM）
 *
 * 仅当 sync_frequency = 1440（每天）时生效；默认 00:00 兼容历史数据。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_knowledge_connectors')) {
            return;
        }

        if (! Schema::hasColumn('app_cmspro_knowledge_connectors', 'sync_time')) {
            Schema::table('app_cmspro_knowledge_connectors', function (Blueprint $table) {
                $table->string('sync_time', 5)->default('00:00')->comment('每天自动同步执行时间 HH:MM，仅每天频率生效');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_cmspro_knowledge_connectors')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_knowledge_connectors', 'sync_time')) {
            Schema::table('app_cmspro_knowledge_connectors', function (Blueprint $table) {
                $table->dropColumn('sync_time');
            });
        }
    }
};