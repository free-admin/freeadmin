<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 无限级树工具
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library;

/**
 * 树形结构处理
 * 用于：菜单树、角色权限树、节点树、部门无关的任意 pid/id 结构
 */
class Tree
{
    /**
     * 列表转树（引用法，单次遍历，性能优于递归）
     * @param array  $data      平级数据，需包含主键与父键
     * @param string $pk        主键字段
     * @param string $pidField  父级字段
     * @param string $children  子级容器字段
     * @param int    $rootId    根节点值
     * @return array 树形数组
     */
    public static function list2tree(
        array  $data,
        string $pk = 'id',
        string $pidField = 'pid',
        string $children = 'children',
        int    $rootId = 0
    ): array {
        $indexed = [];
        foreach ($data as $item) {
            $indexed[(int) $item[$pk]] = $item;
            $indexed[(int) $item[$pk]][$children] = [];
        }

        $tree = [];
        foreach ($indexed as $id => $item) {
            $pid = (int) ($item[$pidField] ?? 0);
            if ($pid === $rootId || !isset($indexed[$pid])) {
                $tree[] = &$indexed[$id];
            } else {
                $indexed[$pid][$children][] = &$indexed[$id];
            }
        }
        unset($indexed);

        return $tree;
    }

    /**
     * 树转层级列表（带缩进名称，用于 select 下拉）
     * @param array  $tree   树数据（含 children）
     * @param string $field  显示的字段名
     * @param string $prefix 缩进前缀
     * @return array [{id, name, level}]
     */
    public static function tree2select(array $tree, string $field = 'title', string $prefix = '　', int $level = 0): array
    {
        $list = [];
        foreach ($tree as $node) {
            $list[] = [
                'id'    => $node['id'] ?? 0,
                'name'  => str_repeat($prefix, $level) . ($node[$field] ?? ''),
                'level' => $level,
                'pid'   => $node['pid'] ?? 0,
            ];
            if (!empty($node['children'])) {
                $list = array_merge($list, self::tree2select($node['children'], $field, $prefix, $level + 1));
            }
        }
        return $list;
    }

    /**
     * 收集某节点的全部子节点 ID（含自身）
     * @param array  $data 平级列表
     * @param int    $id   起始节点
     * @param string $pk
     * @param string $pidField
     * @return array
     */
    public static function childrenIds(array $data, int $id, string $pk = 'id', string $pidField = 'pid'): array
    {
        $ids   = [$id];
        $found = true;
        while ($found) {
            $found = false;
            foreach ($data as $item) {
                if (in_array((int) $item[$pidField], $ids, true) && !in_array((int) $item[$pk], $ids, true)) {
                    $ids[]   = (int) $item[$pk];
                    $found   = true;
                }
            }
        }
        return $ids;
    }

    /**
     * 构造 Layui tree 需要的数据格式
     * @param array   $data    平级列表
     * @param string  $titleField 标题字段
     * @param callable|null $formatter 单节点格式化回调
     * @return array
     */
    public static function toLayuiTree(array $data, string $titleField = 'title', ?callable $formatter = null, string $pk = 'id', string $pidField = 'pid'): array
    {
        $tree = self::list2tree($data, $pk, $pidField);
        return self::formatLayui($tree, $titleField, $formatter, $pk, $pidField);
    }

    /**
     * 递归格式化 Layui tree 节点
     */
    protected static function formatLayui(array $nodes, string $titleField, ?callable $formatter, string $pk, string $pidField = 'pid'): array
    {
        $result = [];
        foreach ($nodes as $node) {
            $item = [
                'id'       => $node[$pk],
                'title'    => $node[$titleField] ?? '',
                'parent'   => $node[$pidField] ?? 0,
                'checked'  => !empty($node['checked']),
            ];
            if ($formatter !== null) {
                $item = array_merge($item, $formatter($node));
            }
            if (!empty($node['children'])) {
                $item['children'] = self::formatLayui($node['children'], $titleField, $formatter, $pk, $pidField);
            }
            $result[] = $item;
        }
        return $result;
    }

    /**
     * 过滤无权限的菜单树（保留有权限子节点的父节点）
     * @param array $tree  树数据
     * @param callable $allow 判断回调，返回 bool
     */
    public static function filter(array $tree, callable $allow, string $children = 'children'): array
    {
        $result = [];
        foreach ($tree as $node) {
            $kids = [];
            if (!empty($node[$children]) && is_array($node[$children])) {
                $kids = self::filter($node[$children], $allow, $children);
            }
            if ($allow($node) || !empty($kids)) {
                $node[$children] = $kids;
                $result[] = $node;
            }
        }
        return $result;
    }
}
