<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 角色服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\AdminRole;
use app\common\model\Role;
use app\common\model\RoleNode;
use think\facade\Db;

/**
 * 角色服务
 * 负责角色层级校验、权限全量覆盖保存、角色删除连带清理
 */
class RoleService
{
    /**
     * 管理员关联的角色 ID（仅取启用角色）
     * @param int    $adminId
     * @param string $app 只取指定应用的角色；空表示全部应用
     * @return array<int>
     */
    public static function adminRoleIds(int $adminId, string $app = ''): array
    {
        $ids = AdminRole::where('admin_id', '=', $adminId)->column('role_id');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        // 角色被禁用后其节点全部失效（文档 5.2 规则 4）；按应用过滤实现角色隔离
        $query = Role::whereIn('id', $ids)->where('status', '=', 1);
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        return array_values(array_map('intval', $query->column('id')));
    }

    /**
     * 角色已选节点 ID
     * @param int $roleId
     * @return array<int>
     */
    public static function roleNodeIds(int $roleId): array
    {
        return array_values(array_map('intval', RoleNode::where('role_id', '=', $roleId)->column('node_id')));
    }

    /**
     * 权限全量覆盖保存（先删后插，事务内完成）
     * 仅允许绑定角色所属应用的节点（角色按应用隔离）
     * @param int        $roleId
     * @param array<int> $nodeIds
     * @return int 保存的节点数
     */
    public static function saveAuth(int $roleId, array $nodeIds): int
    {
        $role = Role::find($roleId);
        if ($role === null) {
            throw new ApiException(1, '角色不存在');
        }
        $nodeIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds))));
        $app     = trim((string) $role['app']);

        Db::transaction(function () use ($roleId, $nodeIds, $app) {
            RoleNode::where('role_id', '=', $roleId)->delete(true);
            if ($nodeIds !== []) {
                // 过滤掉数据库中已不存在或不属于本应用的节点，避免跨应用授权
                $query = \app\common\model\AuthNode::whereIn('id', $nodeIds);
                if ($app !== '') {
                    $query->where('app', '=', $app);
                }
                $exists = $query->column('id');
                $rows   = [];
                foreach ($exists as $nodeId) {
                    $rows[] = ['role_id' => $roleId, 'node_id' => (int) $nodeId];
                }
                if ($rows !== []) {
                    (new RoleNode())->saveAll($rows);
                }
            }
        });

        // 权限变更后清理该角色下所有管理员的权限缓存
        foreach (AdminRole::where('role_id', '=', $roleId)->column('admin_id') as $adminId) {
            NodeService::clearCache((int) $adminId);
        }
        return count($nodeIds);
    }

    /**
     * 删除角色（校验子角色与管理员绑定）
     * @param int $roleId
     * @return void
     */
    public static function removeRole(int $roleId): void
    {
        $role = Role::find($roleId);
        if ($role === null) {
            throw new ApiException(1, '角色不存在');
        }
        if (Role::where('pid', '=', $roleId)->count() > 0) {
            throw new ApiException(1, '请先删除子角色');
        }
        if (AdminRole::where('role_id', '=', $roleId)->count() > 0) {
            throw new ApiException(1, '该角色下存在管理员，无法删除');
        }

        Db::transaction(function () use ($role, $roleId) {
            RoleNode::where('role_id', '=', $roleId)->delete(true);
            $role->delete();
        });
        NodeService::clearCache();
    }

    /**
     * 角色列表（含上级角色名，供表格展示）
     * @param array $where
     * @return array
     */
    public static function list(array $where = []): array
    {
        $rows  = Role::where($where)->order('sort asc, id asc')->select()->toArray();
        $names = Role::column('name', 'id');
        foreach ($rows as &$row) {
            $row['parent_name'] = (string) ($names[(int) $row['pid']] ?? ($row['pid'] > 0 ? '' : '顶级'));
        }
        unset($row);
        return $rows;
    }

    /**
     * 构造上级角色下拉树（排除自身与自身子树，防止成环）
     * @param int    $excludeId
     * @param string $app 只取指定应用的角色；空表示全部应用
     * @return array
     */
    public static function tree(int $excludeId = 0, string $app = ''): array
    {
        $query = Role::field('id,pid,name,sort')->order('sort asc, id asc');
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        $rows = $query->select()->toArray();
        $skip = $excludeId > 0 ? self::descendantIds($rows, $excludeId) : [];
        $list = [];
        foreach ($rows as $row) {
            if (in_array((int) $row['id'], $skip, true)) {
                continue;
            }
            $list[] = [
                'id'   => (int) $row['id'],
                'pid'  => (int) $row['pid'],
                'name' => (string) $row['name'],
                'title' => (string) $row['name'],
            ];
        }
        return \app\common\library\Tree::list2tree($list, 'id', 'pid', 'children');
    }

    /**
     * 求某角色的全部下级 ID（含自身）
     * @param array $rows
     * @param int   $id
     * @return array<int>
     */
    protected static function descendantIds(array $rows, int $id): array
    {
        $result = [$id];
        $found  = true;
        while ($found) {
            $found = false;
            foreach ($rows as $row) {
                if (in_array((int) $row['pid'], $result, true) && !in_array((int) $row['id'], $result, true)) {
                    $result[] = (int) $row['id'];
                    $found    = true;
                }
            }
        }
        return $result;
    }
}
