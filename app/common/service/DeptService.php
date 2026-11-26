<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 部门服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\Tree;
use app\common\model\Admin;
use app\common\model\Dept;
use think\facade\Db;

/**
 * 部门服务
 * 提供部门树、上级下拉、增删改与数据权限所需的部门集合
 */
class DeptService
{
    /**
     * 全部部门（平铺，按排序）
     * @return array
     */
    public static function all(): array
    {
        return Dept::order('sort desc,id asc')->select()->toArray();
    }

    /**
     * 部门树
     * @param int $excludeId 排除的节点（编辑时排除自身及子孙）
     * @return array
     */
    public static function tree(int $excludeId = 0): array
    {
        $rows = self::all();
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, fn($r) => !in_array((int) $r['id'], $remove, true)));
        }
        return Tree::list2tree($rows);
    }

    /**
     * 上级下拉（含“顶级部门”）
     * @param int $excludeId
     * @return array
     */
    public static function parentOptions(int $excludeId = 0): array
    {
        $list = [['id' => 0, 'name' => '顶级部门', 'level' => 0]];
        return array_merge($list, Tree::tree2select(self::tree($excludeId), 'name'));
    }

    /**
     * 保存部门
     * @param array $data
     * @param int   $id
     * @return int
     */
    public static function save(array $data, int $id = 0): int
    {
        $name   = trim((string) ($data['name'] ?? ''));
        $pid    = (int) ($data['pid'] ?? 0);
        $code   = trim((string) ($data['code'] ?? ''));
        $status = (int) ($data['status'] ?? 1) === 1 ? 1 : 0;

        if ($name === '') {
            throw new ApiException(1, '请输入部门名称');
        }
        if (mb_strlen($name) > 50) {
            throw new ApiException(1, '部门名称不能超过 50 个字符');
        }
        if ($pid > 0 && Dept::find($pid) === null) {
            throw new ApiException(1, '上级部门不存在');
        }
        if ($id > 0 && $pid > 0) {
            $rows = self::all();
            if (in_array($id, Tree::childrenIds($rows, $pid), true)) {
                throw new ApiException(1, '上级部门不能选择自己或自己的下级');
            }
        }
        if ($code !== '') {
            $exists = Dept::where('code', '=', $code)->where('id', '<>', $id)->count();
            if ($exists > 0) {
                throw new ApiException(1, '部门编码已存在');
            }
        }

        $payload = [
            'pid'    => $pid,
            'name'   => $name,
            'code'   => $code,
            'leader' => mb_substr(trim((string) ($data['leader'] ?? '')), 0, 50),
            'phone'  => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 20),
            'sort'   => max(0, (int) ($data['sort'] ?? 0)),
            'status' => $status,
            'remark' => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
        ];

        if ($id > 0) {
            $row = Dept::find($id);
            if ($row === null) {
                throw new ApiException(1, '部门不存在');
            }
            $row->save($payload);
        } else {
            $row = Dept::create($payload);
            $id  = (int) $row->id;
        }

        DataScopeService::clearCache();
        return $id;
    }

    /**
     * 删除部门（存在下级或已归属管理员时拒绝）
     * @param int    $id
     * @param string $adminName
     * @return void
     */
    public static function remove(int $id, string $adminName = ''): void
    {
        $row = Dept::find($id);
        if ($row === null) {
            throw new ApiException(1, '部门不存在');
        }
        if (Dept::where('pid', '=', $id)->count() > 0) {
            throw new ApiException(1, '该部门存在下级，请先删除下级部门');
        }
        if (Admin::where('dept_id', '=', $id)->count() > 0) {
            throw new ApiException(1, '该部门下还有管理员，不能删除');
        }

        Db::transaction(function () use ($row, $id, $adminName) {
            TrashService::softDelete($row, 'dept', $id, $adminName);
        });
        DataScopeService::clearCache();
    }

    /**
     * 部门 ID 集合（含全部下级）
     * @param int $deptId
     * @return array<int>
     */
    public static function withChildren(int $deptId): array
    {
        if ($deptId <= 0) {
            return [];
        }
        return Tree::childrenIds(self::all(), $deptId);
    }

    /**
     * 取部门名称映射
     * @return array<int,string>
     */
    public static function names(): array
    {
        return Dept::column('name', 'id');
    }
}