<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 角色-节点关联模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use think\Model;

/**
 * 角色节点关联表（fa_role_node）
 * 纯关联表，无时间戳与软删除
 */
class RoleNode extends Model
{
    /** 数据表名 */
    protected $name = 'role_node';

    /** 关闭时间戳 */
    protected $autoWriteTimestamp = false;

    /**
     * 覆盖保存某角色的节点（全量替换）
     * @param int        $roleId
     * @param array<int> $nodeIds
     * @return void
     */
    public static function replaceNodes(int $roleId, array $nodeIds): void
    {
        // 先删除旧关联，再批量写入，调用方需置于事务内
        self::where('role_id', '=', $roleId)->delete();

        $nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
        if ($nodeIds === []) {
            return;
        }

        $rows = [];
        foreach ($nodeIds as $nodeId) {
            if ($nodeId > 0) {
                $rows[] = ['role_id' => $roleId, 'node_id' => $nodeId];
            }
        }
        if ($rows !== []) {
            // 使用 saveAll 保证走模型层，避免拼接 SQL
            (new static())->saveAll($rows);
        }
    }

    /**
     * 取某角色已授权的节点 ID
     * @param int $roleId
     * @return array<int>
     */
    public static function nodeIdsByRole(int $roleId): array
    {
        $rows = self::where('role_id', '=', $roleId)->column('node_id');
        return array_map('intval', $rows);
    }

    /**
     * 取多个角色的节点 ID 并集
     * @param array<int> $roleIds
     * @return array<int>
     */
    public static function nodeIdsByRoles(array $roleIds): array
    {
        $roleIds = array_values(array_filter(array_map('intval', $roleIds)));
        if ($roleIds === []) {
            return [];
        }
        $rows = self::whereIn('role_id', $roleIds)->column('node_id');
        return array_values(array_unique(array_map('intval', $rows)));
    }

    /**
     * 角色删除时清理关联
     * @param int $roleId
     * @return void
     */
    public static function clearByRole(int $roleId): void
    {
        self::where('role_id', '=', $roleId)->delete();
    }
}
