<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 外部文档连接器表：保存连接器同步配置与状态
 *
 * 表名：
 * - app_cmspro_knowledge_connectors      连接器状态（如 Markdown 文档定时/手动同步）
 * - app_cmspro_knowledge_connector_rules 映射规则（源目录路径 → 目标知识库）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_knowledge_connectors')) {
            Schema::create('app_cmspro_knowledge_connectors', function (Blueprint $table) {
                $table->comment('AI知识库-外部文档连接器');

                $table->id()->comment('主键ID');
                $table->string('type', 50)->comment('连接器类型：mddoc Markdown文档');
                $table->unsignedSmallInteger('sync_frequency')->default(0)->comment('自动同步间隔（分钟）：0 仅手动 15/60/1440');
                $table->dateTime('last_sync_at')->nullable()->comment('最近一次同步完成时间');
                $table->string('last_sync_status', 20)->default('never')->comment('最近同步状态：never/running/success/partial/failed');
                $table->string('last_sync_message', 500)->default('')->comment('最近同步结果说明');
                $table->longText('last_stats')->nullable()->comment('最近同步统计与断点 JSON');
                $table->dateTime('create_time')->nullable()->comment('创建时间');
                $table->dateTime('update_time')->nullable()->comment('更新时间');

                $table->unique('type', 'app_cmspro_knowledge_connectors_type_unique');
            });
        }

        if (! Schema::hasTable('app_cmspro_knowledge_connector_rules')) {
            Schema::create('app_cmspro_knowledge_connector_rules', function (Blueprint $table) {
                $table->comment('AI知识库-外部文档连接器映射规则');

                $table->id()->comment('主键ID');
                $table->unsignedBigInteger('connector_id')->comment('连接器ID（app_cmspro_knowledge_connectors.id）');
                $table->string('source_path', 255)->comment('源目录相对路径前缀');
                $table->unsignedBigInteger('kb_id')->default(0)->comment('目标知识库ID；0 表示按目录名自动创建/复用');
                $table->unsignedInteger('sort')->default(0)->comment('排序');
                $table->dateTime('create_time')->nullable()->comment('创建时间');
                $table->dateTime('update_time')->nullable()->comment('更新时间');

                $table->unique(['connector_id', 'source_path'], 'app_cmspro_knowledge_connector_rules_path_unique');
                $table->index('connector_id', 'app_cmspro_knowledge_connector_rules_connector_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_knowledge_connector_rules');
        Schema::dropIfExists('app_cmspro_knowledge_connectors');
    }
};