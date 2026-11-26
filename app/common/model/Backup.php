<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据备份模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 数据备份记录
 */
class Backup extends BaseModel
{
    /**
     * 表名（不含前缀）
     * @var string
     */
    protected $name = 'backup';

    /**
     * 无删除字段
     * @var bool
     */
    protected $deleteTime = false;

    /**
     * 备份表没有 update_time 字段
     * @var string|false
     */
    protected $updateTime = false;

    /**
     * 字段类型转换
     * @var array
     */
    protected $type = [
        'id'          => 'integer',
        'size'        => 'integer',
        'tables'      => 'integer',
        'admin_id'    => 'integer',
        'create_time' => 'integer',
    ];
}