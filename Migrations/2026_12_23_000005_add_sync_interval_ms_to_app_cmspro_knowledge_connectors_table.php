<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 连接器增加同步间隔（毫秒），用于降低向量模型请求频率，避免触发限流
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_knowledge_connectors')) {
            return;
        }

        if (! Schema::hasColumn('app_cmspro_knowledge_connectors', 'sync_interval_ms')) {
            Schema::table('app_cmspro_knowledge_connectors', function (Blueprint $table) {
                $table->unsignedInteger('sync_interval_ms')->default(0)->comment('每篇文档同步间隔（毫秒），0 表示不等待');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_cmspro_knowledge_connectors')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_knowledge_connectors', 'sync_interval_ms')) {
            Schema::table('app_cmspro_knowledge_connectors', function (Blueprint $table) {
                $table->dropColumn('sync_interval_ms');
            });
        }
    }
};