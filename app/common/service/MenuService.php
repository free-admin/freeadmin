<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 菜单服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\Tree;
use app\common\model\AuthNode;
use app\common\model\Menu;

/**
 * 菜单服务
 * 输出统一结构：[{id,pid,title,icon,url,type,target,node_sign,children:[...]}]
 * 过滤规则：超管显示全部；普通管理员按“菜单绑定节点的授权结果”过滤，
 *           未绑定节点的菜单视为公开菜单（所有登录用户可见）
 */
class MenuService
{
    /**
     * 全部启用菜单（按 sort asc, id asc）
     * @param string $app
     * @return array
     */
    public static function all(string $app = ''): array
    {
        $query = Menu::where('status', '=', 1);
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        return $query->order('sort asc, id asc')->select()->toArray();
    }

    /**
     * 后台左侧/顶部菜单树（已按权限过滤）
     * @param int    $adminId
     * @param bool   $isSuper
     * @param string $app 只取指定应用；空表示全部应用
     * @return array
     */
    public static function menuTree(int $adminId, bool $isSuper = false, string $app = ''): array
    {
        $rows = self::all($app);
        if ($rows === []) {
            return [];
        }
        // 非超管：按应用维度的角色节点并集过滤（总后台 $app 为空时取全部并集）
        $nodes = $isSuper ? [] : NodeService::adminNodeIds($adminId, $app);

        $list = [];
        foreach ($rows as $row) {
            if ((int) $row['type'] === 2) {
                // 按钮类型不参与导航渲染
                continue;
            }
            $sign = strtolower((string) $row['node_sign']);
            if (!$isSuper && $sign !== '') {
                $nodeId = (int) AuthNode::where('sign', '=', $sign)->value('id');
                if ($nodeId > 0 && !in_array($nodeId, $nodes, true)) {
                    continue;
                }
            }
            $list[] = [
                'id'        => (int) $row['id'],
                'pid'       => (int) $row['pid'],
                'title'     => (string) $row['title'],
                'icon'      => (string) $row['icon'],
                'type'      => (int) $row['type'],
                'app'       => (string) $row['app'],
                'target'    => (int) $row['target'],
                'node_sign' => (string) $row['node_sign'],
                'url'       => self::buildUrl((string) $row['app'], (string) $row['url']),
            ];
        }

        $tree = Tree::list2tree($list, 'id', 'pid', 'children');
        // 过滤掉没有任何可见子项的空目录
        return self::pruneEmptyDir($tree);
    }

    /**
     * 管理端列表树（含隐藏项与按钮，供菜单管理页展示）
     * @param array $where
     * @return array
     */
    public static function listTree(array $where = []): array
    {
        $rows = Menu::where($where)->order('sort asc, id asc')->select()->toArray();
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'        => (int) $row['id'],
                'pid'       => (int) $row['pid'],
                'title'     => (string) $row['title'],
                'icon'      => (string) $row['icon'],
                'type'      => (int) $row['type'],
                'type_text' => Menu::typeText((int) $row['type']),
                'app'       => (string) $row['app'],
                'url'       => (string) $row['url'],
                'node_sign' => (string) $row['node_sign'],
                'sort'      => (int) $row['sort'],
                'status'    => (int) $row['status'],
                'target'    => (int) $row['target'],
            ];
        }
        return Tree::list2tree($list, 'id', 'pid', 'children');
    }

    /**
     * 构造菜单访问地址：/app/controller/action
     * 兼容两种录入习惯：url 已带应用前缀（如 admin/index/console）时不再重复拼接，
     * 否则会生成 /admin/admin/xxx 的双前缀死链（被解析成 admin 控制器导致 404 或打开错误页）
     * @param string $app
     * @param string $url
     * @return string
     */
    public static function buildUrl(string $app, string $url): string
    {
        $url = trim($url, '/');
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        $app = trim($app, '/');
        if ($app === '' || $url === $app || str_starts_with($url, $app . '/')) {
            return '/' . $url;
        }
        return '/' . $app . '/' . $url;
    }

    /**
     * 保存菜单
     * @param array $data
     * @param int   $id
     * @return int
     */
    public static function save(array $data, int $id = 0): int
    {
        self::checkRules($data, $id);
        $row = Menu::find($id);
        if ($id > 0 && $row === null) {
            throw new ApiException(1, '菜单不存在');
        }
        if ($id > 0) {
            // 顶级菜单的 pid 不允许指向自身或自己的子级
            if ((int) ($data['pid'] ?? 0) === $id) {
                throw new ApiException(1, '上级菜单不能是自己');
            }
            if (in_array((int) ($data['pid'] ?? 0), self::childIds($id), true)) {
                throw new ApiException(1, '上级菜单不能是自己的子级');
            }
            $row->save($data);
            return $id;
        }
        $new = Menu::create($data);
        return (int) $new['id'];
    }

    /**
     * 确保应用拥有默认菜单（已存在则直接返回）
     * 生成应用后调用，免去手工到菜单管理新增页面菜单
     * @param string $app
     * @param string $title
     * @return int 菜单 ID
     */
    public static function ensureAppMenu(string $app, string $title = ''): int
    {
        $app  = strtolower(trim($app));
        $sign = $app . '/index/index';
        $row  = Menu::where('node_sign', '=', $sign)->find();
        if ($row !== null) {
            return (int) $row['id'];
        }

        $new = Menu::create([
            'pid'       => 0,
            'app'       => $app,
            'type'      => 1,
            'title'     => $title !== '' ? $title : $app,
            'icon'      => 'layui-icon-app',
            'url'       => $sign,
            'node_sign' => $sign,
            'sort'      => 80,
            'status'    => 1,
            'target'    => 0,
        ]);

        return (int) $new['id'];
    }

    /**
     * 删除菜单（级联删除子菜单，不删除权限节点）
     * @param int $id
     * @return int 删除条数
     */
    public static function remove(int $id): int
    {
        $ids   = array_merge([$id], self::childIds($id));
        $count = Menu::whereIn('id', $ids)->delete(true);
        return $count;
    }

    /**
     * 同级排序（拖拽后提交 [{id,sort}]）
     * @param array $items
     * @return int 实际更新条数
     */
    public static function sort(array $items): int
    {
        $count = 0;
        foreach ($items as $item) {
            if (!isset($item['id'])) {
                continue;
            }
            $menuId = (int) $item['id'];
            if (Menu::find($menuId) === null) {
                continue;
            }
            Menu::where('id', '=', $menuId)->update([
                'sort'        => (int) ($item['sort'] ?? 0),
                'update_time' => time(),
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * 业务规则校验（文档 5.4）
     * @param array $data
     * @param int   $id
     * @return void
     */
    protected static function checkRules(array $data, int $id = 0): void
    {
        $type = (int) ($data['type'] ?? 1);
        $url  = trim((string) ($data['url'] ?? ''));
        $app  = trim((string) ($data['app'] ?? ''));

        if ($type === 1) {
            if ($url === '') {
                throw new ApiException(1, '菜单类型必须填写 URL');
            }
            // URL 指向的 controller/action 必须存在，防止死链
            if (!str_starts_with($url, 'http')) {
                self::assertActionExists($app, $url);
            }
        }
        if ($type === 2 && trim((string) ($data['node_sign'] ?? '')) === '') {
            throw new ApiException(1, '按钮类型菜单必须绑定权限节点');
        }
    }

    /**
     * 校验 URL 对应的控制器方法存在（支持多级控制器 a.b/controller）
     * 菜单 URL 约定为 app/controller/action，同时兼容 controller/action、action 简写
     * @param string $app
     * @param string $url
     * @return void
     */
    protected static function assertActionExists(string $app, string $url): void
    {
        $app   = strtolower(trim($app));
        $parts = array_values(array_filter(explode('/', strtolower(trim($url, '/'))), static function ($seg) {
            return $seg !== '';
        }));
        if ($parts === []) {
            throw new ApiException(1, '菜单 URL 不能为空');
        }
        if (count($parts) === 1) {
            // 只写 action，控制器按 index 解析
            array_unshift($parts, 'index');
        }
        if ($app !== '' && $parts[0] !== $app) {
            // 未带应用前缀的 controller/action 写法，补全应用
            array_unshift($parts, $app);
        } elseif ($app !== '' && count($parts) === 2) {
            // app/action 写法，控制器按 index 解析
            array_splice($parts, 1, 0, 'index');
        }
        // 首段为应用，末段为 action，中间为控制器（多级用 . 分隔）
        $app      = (string) array_shift($parts);
        $action   = (string) array_pop($parts);
        $controller = $parts === [] ? 'index' : implode('.', $parts);
        $sign       = $app . '/' . $controller . '/' . $action;
        if (AuthNode::where('sign', '=', $sign)->count() === 0) {
            throw new ApiException(1, '菜单 URL 指向的方法不存在或未注册权限节点：' . $sign);
        }
    }

    /**
     * 递归取子菜单 ID
     * @param int $pid
     * @return array<int>
     */
    protected static function childIds(int $pid): array
    {
        $ids    = [];
        $exists = Menu::where('pid', '=', $pid)->column('id');
        foreach ($exists as $id) {
            $id      = (int) $id;
            $ids[]   = $id;
            $ids     = array_merge($ids, self::childIds($id));
        }
        return array_values(array_unique($ids));
    }

    /**
     * 移除空的目录节点
     * @param array $tree
     * @return array
     */
    protected static function pruneEmptyDir(array $tree): array
    {
        $result = [];
        foreach ($tree as $node) {
            $node['children'] = isset($node['children']) ? self::pruneEmptyDir((array) $node['children']) : [];
            if ((int) $node['type'] === 0 && $node['children'] === []) {
                continue;
            }
            $result[] = $node;
        }
        return $result;
    }
}
