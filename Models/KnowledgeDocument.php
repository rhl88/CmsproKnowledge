<?php

namespace App\Apps\CmsproKnowledge\Models;

use App\Models\BaseModel;

/**
 * 知识库文档模型
 *
 * 表：app_cmspro_knowledge_documents
 *
 * @property int         $id
 * @property int         $kb_id
 * @property string      $title
 * @property string      $source_type
 * @property string      $file_name
 * @property string      $content
 * @property string      $content_hash
 * @property string      $document_key
 * @property string      $status
 * @property int         $chunk_count
 * @property int         $char_count
 * @property string      $error_message
 * @property \Illuminate\Support\Carbon|null $last_index_at
 * @property \Illuminate\Support\Carbon|null $create_time
 * @property \Illuminate\Support\Carbon|null $update_time
 */
class KnowledgeDocument extends BaseModel
{
    protected $table = 'app_cmspro_knowledge_documents';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    public const SOURCE_TEXT = 'text';

    public const SOURCE_FILE = 'file';

    public const SOURCE_MDDOC = 'mddoc';

    public const SOURCE_CONTENT = 'content';

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_KEYWORD = 'keyword';

    public const STATUS_FAILED = 'failed';

    public const STATUS_MISSING = 'source_missing';

    public const SOURCE_LABELS = [
        self::SOURCE_TEXT => '手动录入',
        self::SOURCE_FILE => '文件上传',
        self::SOURCE_MDDOC => 'Markdown文档',
        self::SOURCE_CONTENT => '站点内容',
    ];

    public const STATUS_LABELS = [
        self::STATUS_PENDING => '待索引',
        self::STATUS_READY => '已索引',
        self::STATUS_KEYWORD => '关键词模式',
        self::STATUS_FAILED => '索引失败',
        self::STATUS_MISSING => '源缺失',
    ];

    protected $fillable = [
        'kb_id',
        'title',
        'source_type',
        'file_name',
        'content',
        'content_hash',
        'document_key',
        'status',
        'chunk_count',
        'char_count',
        'error_message',
        'last_index_at',
    ];

    protected $casts = [
        'kb_id' => 'integer',
        'chunk_count' => 'integer',
        'char_count' => 'integer',
        'last_index_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCE_LABELS[$this->source_type] ?? '未知';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? '未知';
    }

    /**
     * 外部同步文档为只读，正文只能在来源应用修改
     */
    public function isReadOnly(): bool
    {
        return in_array((string) $this->source_type, [
            self::SOURCE_MDDOC,
            self::SOURCE_CONTENT,
        ], true);
    }
}