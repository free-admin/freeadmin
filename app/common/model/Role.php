<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 角色模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;
use think\model\concern\SoftDelete;

/**
 * 角色模型（fa_role）
 * 支持父子层级（pid），禁用角色后其管理员无法通过任何受控节点校验
 */
class Role extends BaseModel
{
    use SoftDelete;

    /** 数据表名 */
    protected $name = 'role';

    /** 列表默认排序：排序值升序 + id 降序 */
    protected $type = [
        'id'    => 'integer',
        'pid'   => 'integer',
        'sort'  => 'integer',
        'status' => 'integer',
    ];

    /**
     * 关联权限节点（多对多：fa_role_node）
     * @return \think\model\relation\BelongsToMany
     */
    public function nodes(): \think\model\relation\BelongsToMany
    {
        return $this->belongsToMany(AuthNode::class, RoleNode::class, 'node_id', 'role_id');
    }

    /**
     * 关联管理员（多对多：fa_admin_role）
     * @return \think\model\relation\BelongsToMany
     */
    public function admins(): \think\model\relation\BelongsToMany
    {
        return $this->belongsToMany(Admin::class, AdminRole::class, 'admin_id', 'role_id');
    }

    /**
     * 搜索器：角色名称
     */
    public function searchNameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：状态
     */
    public function searchStatusAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('status', '=', (int) $value);
        }
    }
}
