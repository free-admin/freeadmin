<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 省市区模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 区域模型（fa_region）
 * 1=省 2=市 3=区县，pid 关联上级区域
 */
class Region extends BaseModel
{
    /** 数据表名 */
    protected $name = 'region';

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'     => 'integer',
        'pid'    => 'integer',
        'level'  => 'integer',
        'sort'   => 'integer',
        'status' => 'integer',
    ];

    /**
     * 上级区域
     * @return \think\model\relation\BelongsTo
     */
    public function parent(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(self::class, 'pid');
    }

    /**
     * 下级区域
     * @return \think\model\relation\HasMany
     */
    public function children(): \think\model\relation\HasMany
    {
        return $this->hasMany(self::class, 'pid')->order('sort desc,id asc');
    }
}