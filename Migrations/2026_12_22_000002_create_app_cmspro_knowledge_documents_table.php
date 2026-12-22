<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 知识库文档表：保存文档原文、索引状态与切分统计
 *
 * 表名：app_cmspro_knowledge_documents
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_knowledge_documents')) {
            return;
        }

        Schema::create('app_cmspro_knowledge_documents', function (Blueprint $table) {
            $table->comment('AI知识库-文档表');

            $table->id()->comment('主键ID');
            $table->unsignedBigInteger('kb_id')->comment('所属知识库ID（app_cmspro_knowledge_bases.id）');
            $table->string('title', 200)->comment('文档标题');
            $table->string('source_type', 20)->default('text')->comment('来源类型：text 手动录入 file 文件上传');
            $table->string('file_name', 255)->default('')->comment('上传的原始文件名');
            $table->longText('content')->comment('文档原文内容');
            $table->string('content_hash', 64)->default('')->comment('内容 SHA-256 摘要（用于判断是否变更）');
            $table->string('document_key', 80)->comment('向量文档标识（AI 基座向量表 document_key 前缀）');
            $table->string('status', 20)->default('pending')->comment('索引状态：pending 待索引 ready 已索引 failed 索引失败');
            $table->unsignedInteger('chunk_count')->default(0)->comment('切片数量');
            $table->unsignedInteger('char_count')->default(0)->comment('字符数量');
            $table->string('error_message', 500)->default('')->comment('最近一次索引失败原因');
            $table->dateTime('last_index_at')->nullable()->comment('最近索引时间');
            $table->dateTime('create_time')->nullable()->comment('创建时间');
            $table->dateTime('update_time')->nullable()->comment('更新时间');

            $table->unique('document_key', 'app_cmspro_knowledge_documents_key_unique');
            $table->index(['kb_id', 'status'], 'app_cmspro_knowledge_documents_kb_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_knowledge_documents');
    }
};