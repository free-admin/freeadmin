<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据权限服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\library\Tree;
use app\common\model\Admin;
use app\common\model\AdminRole;
use app\common\model\Role;

/**
 * 数据权限服务
 * 角色上的 data_scope 决定可见数据范围：
 *   0=全部 1=本部门 2=本部门及下级 3=仅本人 4=自定义部门
 * 多个角色取并集（范围最大的生效）；超级管理员不受限制。
 * 用法：DataScopeService::apply($query, fa_admin(), 'dept_id', 'id');
 */
class DataScopeService
{
    public const ALL       = 0;
    public const DEPT      = 1;
    public const DEPT_CHILD = 2;
    public const SELF      = 3;
    public const CUSTOM    = 4;

    /** 请求内缓存，避免同一次请求重复查角色 */
    protected static array $memo = [];

    /**
     * 计算管理员数据范围
     * @param array $admin 会话中的管理员
     * @return array{all:bool,self:bool,dept_ids:array<int>,admin_id:int}
     */
    public static function scope(array $admin): array
    {
        $adminId = (int) ($admin['id'] ?? 0);
        if ($adminId <= 0) {
            return ['all' => false, 'self' => true, 'dept_ids' => [], 'admin_id' => 0];
        }
        if (isset(self::$memo[$adminId])) {
            return self::$memo[$adminId];
        }
        if ((int) ($admin['is_super'] ?? 0) === 1) {
            return self::$memo[$adminId] = ['all' => true, 'self' => false, 'dept_ids' => [], 'admin_id' => $adminId];
        }

        $roleIds = AdminRole::where('admin_id', '=', $adminId)->column('role_id');
        $roles   = $roleIds === [] ? [] : Role::whereIn('id', $roleIds)->where('status', '=', 1)->select()->toArray();
        if ($roles === []) {
            // 未分配角色：按最严格范围（仅本人）处理
            return self::$memo[$adminId] = ['all' => false, 'self' => true, 'dept_ids' => [], 'admin_id' => $adminId];
        }

        $deptId  = (int) ($admin['dept_id'] ?? Admin::where('id', '=', $adminId)->value('dept_id') ?? 0);
        $deptIds = [];
        $self    = false;

        foreach ($roles as $role) {
            $type = (int) ($role['data_scope'] ?? self::ALL);
            switch ($type) {
                case self::ALL:
                    return self::$memo[$adminId] = ['all' => true, 'self' => false, 'dept_ids' => [], 'admin_id' => $adminId];
                case self::DEPT:
                    if ($deptId > 0) {
                        $deptIds[] = $deptId;
                    } else {
                        $self = true;
                    }
                    break;
                case self::DEPT_CHILD:
                    if ($deptId > 0) {
                        $deptIds = array_merge($deptIds, DeptService::withChildren($deptId));
                    } else {
                        $self = true;
                    }
                    break;
                case self::SELF:
                    $self = true;
                    break;
                case self::CUSTOM:
                    foreach (array_filter(array_map('intval', explode(',', (string) ($role['dept_ids'] ?? '')))) as $id) {
                        $deptIds[] = $id;
                    }
                    break;
            }
        }

        $deptIds = array_values(array_unique(array_filter($deptIds)));
        if ($deptIds === [] && !$self) {
            $self = true;
        }

        return self::$memo[$adminId] = [
            'all'      => false,
            'self'     => $self,
            'dept_ids' => $deptIds,
            'admin_id' => $adminId,
        ];
    }

    /**
     * 给查询对象附加数据权限条件
     * @param mixed       $query      查询对象
     * @param array|null  $admin      当前管理员（null 时取会话）
     * @param string      $deptField  部门字段；空字符串表示该表无部门字段，按管理员ID过滤
     * @param string      $adminField 管理员字段（管理员表本身传 id）
     * @return void
     */
    public static function apply(mixed $query, ?array $admin = null, string $deptField = 'dept_id', string $adminField = 'admin_id'): void
    {
        $admin = $admin ?? (array) (fa_admin() ?: []);
        if ($admin === []) {
            return;
        }
        $scope = self::scope($admin);
        if ($scope['all']) {
            return;
        }

        // 有部门字段的表：直接按部门过滤，必要时叠加“本人”
        if ($deptField !== '' && $scope['dept_ids'] !== []) {
            $query->where(function ($q) use ($scope, $deptField, $adminField) {
                $q->whereIn($deptField, $scope['dept_ids']);
                if ($scope['self']) {
                    $q->whereOr($adminField, '=', $scope['admin_id']);
                }
            });
            return;
        }

        // 无部门字段（日志/上传等）：先换算成可见管理员ID集合
        $adminIds = self::visibleAdminIds($scope);
        if ($adminIds === []) {
            $query->where($adminField, '=', -1);
            return;
        }
        $query->whereIn($adminField, $adminIds);
    }

    /**
     * 可见管理员 ID 集合
     * @param array $scope
     * @return array<int>
     */
    public static function visibleAdminIds(array $scope): array
    {
        if ($scope['all']) {
            return [];
        }
        $ids = [];
        if ($scope['dept_ids'] !== []) {
            $ids = Admin::whereIn('dept_id', $scope['dept_ids'])->column('id');
        }
        if ($scope['self'] && (int) $scope['admin_id'] > 0) {
            $ids[] = (int) $scope['admin_id'];
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * 判断是否可以访问某个管理员的数据
     * @param array $scope
     * @param int   $targetAdminId
     * @param int   $targetDeptId
     * @return bool
     */
    public static function canAccessAdmin(array $scope, int $targetAdminId, int $targetDeptId = 0): bool
    {
        if ($scope['all']) {
            return true;
        }
        if ($scope['self'] && (int) $scope['admin_id'] === $targetAdminId) {
            return true;
        }
        return $targetDeptId > 0 && in_array($targetDeptId, $scope['dept_ids'], true);
    }

    /**
     * 清除范围缓存（角色、部门、管理员变更后调用）
     * @return void
     */
    public static function clearCache(): void
    {
        self::$memo = [];
    }

    /**
     * 角色数据范围文案
     * @param int $scope
     * @return string
     */
    public static function label(int $scope): string
    {
        return [
            self::ALL        => '全部数据',
            self::DEPT       => '本部门',
            self::DEPT_CHILD => '本部门及下级',
            self::SELF       => '仅本人',
            self::CUSTOM     => '自定义部门',
        ][$scope] ?? '未知';
    }

    /**
     * 部门树（供角色表单多选）
     * @return array
     */
    public static function deptTree(): array
    {
        return Tree::toLayuiTree(DeptService::all(), 'name', function (array $row) {
            return ['value' => (int) $row['id']];
        });
    }
}