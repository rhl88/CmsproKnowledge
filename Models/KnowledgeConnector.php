<?php

namespace App\Apps\CmsproKnowledge\Models;

use App\Models\BaseModel;

/**
 * 外部文档连接器模型
 *
 * 表：app_cmspro_knowledge_connectors
 *
 * @property int         $id
 * @property string      $type
 * @property int         $sync_frequency
 * @property string      $sync_time
 * @property int         $sync_interval_ms
 * @property \Illuminate\Support\Carbon|null $last_sync_at
 * @property string      $last_sync_status
 * @property string      $last_sync_message
 * @property array<string,mixed>|null $last_stats
 * @property \Illuminate\Support\Carbon|null $create_time
 * @property \Illuminate\Support\Carbon|null $update_time
 */
class KnowledgeConnector extends BaseModel
{
    protected $table = 'app_cmspro_knowledge_connectors';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    public const TYPE_MDDOC = 'mddoc';

    public const TYPE_CONTENT = 'content';

    public const STATUS_NEVER = 'never';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    public const STATUS_LABELS = [
        self::STATUS_NEVER => '未同步',
        self::STATUS_RUNNING => '同步中',
        self::STATUS_SUCCESS => '同步成功',
        self::STATUS_PARTIAL => '部分失败',
        self::STATUS_FAILED => '同步失败',
    ];

    protected $fillable = [
        'type',
        'sync_frequency',
        'sync_time',
        'sync_interval_ms',
        'last_sync_at',
        'last_sync_status',
        'last_sync_message',
        'last_stats',
    ];

    protected $casts = [
        'sync_frequency' => 'integer',
        'sync_time' => 'string',
        'sync_interval_ms' => 'integer',
        'last_sync_at' => 'datetime:Y-m-d H:i:s',
        'last_stats' => 'array',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->last_sync_status] ?? '未知';
    }
}