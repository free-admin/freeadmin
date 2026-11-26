<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 部门模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;
use think\model\concern\SoftDelete;

/**
 * 部门模型（fa_dept）
 * 部门树同时用于管理员归属与角色数据权限范围
 */
class Dept extends BaseModel
{
    use SoftDelete;

    /** 数据表名 */
    protected $name = 'dept';

    /** 字段类型 */
    protected $type = [
        'id'     => 'integer',
        'pid'    => 'integer',
        'sort'   => 'integer',
        'status' => 'integer',
    ];

    /**
     * 上级部门
     * @return \think\model\relation\BelongsTo
     */
    public function parent(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(self::class, 'pid');
    }

    /**
     * 下级部门
     * @return \think\model\relation\HasMany
     */
    public function children(): \think\model\relation\HasMany
    {
        return $this->hasMany(self::class, 'pid');
    }
}