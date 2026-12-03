<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件迁移记录模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 插件迁移记录（fa_plugin_migration）
 */
class PluginMigration extends BaseModel
{
    /** 数据表名 */
    protected $name = 'plugin_migration';

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'batch'       => 'integer',
        'executed_at' => 'integer',
    ];
}
