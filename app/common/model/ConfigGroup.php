<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 配置分组模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 配置分组（fa_config_group）
 * 该表只有 create_time，无 update_time 与软删除
 */
class ConfigGroup extends BaseModel
{
    /** 数据表名 */
    protected $name = 'config_group';

    /** 无更新时间字段 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'   => 'integer',
        'sort' => 'integer',
    ];

    /**
     * 关联分组下的配置项
     * @return \think\model\relation\HasMany
     */
    public function items(): \think\model\relation\HasMany
    {
        return $this->hasMany(Config::class, 'group_id')->order('sort asc, id desc');
    }
}
