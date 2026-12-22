<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 知识库表：一个知识库对应一个独立的向量集合（collection）
 *
 * 表名：app_cmspro_knowledge_bases
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_knowledge_bases')) {
            return;
        }

        Schema::create('app_cmspro_knowledge_bases', function (Blueprint $table) {
            $table->comment('AI知识库-知识库表');

            $table->id()->comment('主键ID');
            $table->string('name', 100)->comment('知识库名称');
            $table->string('description', 500)->default('')->comment('知识库说明');
            $table->string('collection', 64)->comment('向量集合标识（AI 基座 app_cmspro_aibase_vectors.collection）');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0 停用 1 启用');
            $table->unsignedInteger('document_count')->default(0)->comment('已索引文档数');
            $table->unsignedInteger('chunk_count')->default(0)->comment('已索引片段数');
            $table->dateTime('create_time')->nullable()->comment('创建时间');
            $table->dateTime('update_time')->nullable()->comment('更新时间');

            $table->unique('collection', 'app_cmspro_knowledge_bases_collection_unique');
            $table->index(['status', 'id'], 'app_cmspro_knowledge_bases_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_knowledge_bases');
    }
};