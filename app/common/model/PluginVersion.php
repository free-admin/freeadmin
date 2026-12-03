<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件版本历史模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 插件版本历史（fa_plugin_version）
 */
class PluginVersion extends BaseModel
{
    /** 数据表名 */
    protected $name = 'plugin_version';

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'           => 'integer',
        'package_size' => 'integer',
        'installed_at' => 'integer',
    ];
}
