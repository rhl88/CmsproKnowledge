<?php

namespace App\Apps\CmsproKnowledge\Models;

use App\Models\BaseModel;

/**
 * 知识库模型
 *
 * 表：app_cmspro_knowledge_bases
 *
 * @property int         $id
 * @property string      $name
 * @property string      $description
 * @property string      $collection
 * @property int         $status
 * @property int         $document_count
 * @property int         $chunk_count
 * @property \Illuminate\Support\Carbon|null $create_time
 * @property \Illuminate\Support\Carbon|null $update_time
 */
class KnowledgeBase extends BaseModel
{
    protected $table = 'app_cmspro_knowledge_bases';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    public const STATUS_DISABLED = 0;

    public const STATUS_ENABLED = 1;

    protected $fillable = [
        'name',
        'description',
        'collection',
        'status',
        'document_count',
        'chunk_count',
    ];

    protected $casts = [
        'status' => 'integer',
        'document_count' => 'integer',
        'chunk_count' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function getStatusLabelAttribute(): string
    {
        return (int) $this->status === self::STATUS_ENABLED ? '启用' : '停用';
    }
}