<?php

namespace App\Apps\CmsproKnowledge\Models;

use App\Models\BaseModel;

/**
 * 外部文档连接器映射规则
 *
 * 表：app_cmspro_knowledge_connector_rules
 *
 * @property int    $id
 * @property int    $connector_id
 * @property string $source_path
 * @property int    $kb_id
 * @property int    $sort
 * @property \Illuminate\Support\Carbon|null $create_time
 * @property \Illuminate\Support\Carbon|null $update_time
 */
class KnowledgeConnectorRule extends BaseModel
{
    protected $table = 'app_cmspro_knowledge_connector_rules';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'connector_id',
        'source_path',
        'kb_id',
        'sort',
    ];

    protected $casts = [
        'connector_id' => 'integer',
        'kb_id' => 'integer',
        'sort' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}