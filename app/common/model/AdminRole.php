<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员-角色关联模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use think\Model;

/**
 * 管理员角色关联表（fa_admin_role）
 * 说明：纯关联表，不继承 BaseModel（无 create_time/update_time/软删除字段）
 */
class AdminRole extends Model
{
    /** 数据表名 */
    protected $name = 'admin_role';

    /** 关联表关闭时间戳自动写入 */
    protected $autoWriteTimestamp = false;

    /**
     * 清空某管理员的角色绑定
     * @param int $adminId
     * @return void
     */
    public static function clearByAdmin(int $adminId): void
    {
        self::where('admin_id', '=', $adminId)->delete();
    }

    /**
     * 清空某角色的全部绑定（角色删除时调用）
     * @param int $roleId
     * @return void
     */
    public static function clearByRole(int $roleId): void
    {
        self::where('role_id', '=', $roleId)->delete();
    }

    /**
     * 取管理员的角色 ID 列表
     * @param int $adminId
     * @return array<int>
     */
    public static function roleIdsByAdmin(int $adminId): array
    {
        $rows = self::where('admin_id', '=', $adminId)->column('role_id');
        return array_map('intval', $rows);
    }
}
