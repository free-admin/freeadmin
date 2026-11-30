<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 菜单服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\Node;
use app\common\library\Tree;
use app\common\model\AuthNode;
use app\common\model\Menu;
use think\facade\Db;

/**
 * 菜单服务
 * 输出统一结构：[{id,pid,title,icon,url,type,target,node_sign,children:[...]}]
 * 过滤规则：超管显示全部；普通管理员按“菜单绑定节点的授权结果”过滤，
 *           未绑定节点的菜单视为公开菜单（所有登录用户可见）
 */
class MenuService
{
    /**
     * 菜单表名：独立权限应用使用自己的菜单表，其余使用 fa_menu
     * （表不存在或非独立应用一律回退 fa_menu）
     * @param string $app
     * @return string
     */
    public static function menuTable(string $app = ''): string
    {
        $base = (string) (new Menu())->getTable();
        $app  = strtolower(trim($app));
        if ($app === '' || $app === 'admin' || !AppProfile::independent($app)) {
            return $base;
        }
        $table = (string) (AppProfile::get($app)['auth']['menu_table'] ?? '');
        if ($table === '' || !SubjectService::tableExists($table)) {
            return $base;
        }
        return $table;
    }

    /**
     * 是否应用专属菜单表
     * @param string $app
     * @return bool
     */
    public static function isOwnTable(string $app = ''): bool
    {
        return self::menuTable($app) !== (string) (new Menu())->getTable();
    }

    /**
     * 全部启用菜单（按 sort asc, id asc）
     * 独立权限应用读取应用自己的菜单表（完整一套权限包含菜单）
     * @param string $app
     * @return array
     */
    public static function all(string $app = ''): array
    {
        $table = self::menuTable($app);
        if ($table !== (string) (new Menu())->getTable()) {
            return Db::table($table)->where('status', '=', 1)->order('sort asc, id asc')->select()->toArray();
        }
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
        // 独立权限应用：节点来自应用独立角色（AppAuthService），其余走总后台角色体系
        $independent = $app !== '' && self::isOwnTable($app);
        $nodes = $isSuper ? [] : ($independent ? AppAuthService::nodeIds($app, $adminId) : NodeService::adminNodeIds($adminId, $app));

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
        $app   = trim((string) ($where['app'] ?? ''));
        $table = self::menuTable($app);
        if ($table !== (string) (new Menu())->getTable()) {
            $rows = Db::table($table)->where($where)->order('sort asc, id asc')->select()->toArray();
        } else {
            $rows = Menu::where($where)->order('sort asc, id asc')->select()->toArray();
        }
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
        $app   = trim((string) ($data['app'] ?? ''));
        $table = self::menuTable($app);
        if ($table !== (string) (new Menu())->getTable()) {
            // 独立权限应用菜单：写入应用自己的菜单表
            $exists = $id > 0 ? Db::table($table)->where('id', '=', $id)->find() : null;
            if ($id > 0 && $exists === null) {
                throw new ApiException(1, '菜单不存在');
            }
            if ($id > 0) {
                if ((int) ($data['pid'] ?? 0) === $id) {
                    throw new ApiException(1, '上级菜单不能是自己');
                }
                if (in_array((int) ($data['pid'] ?? 0), self::childIdsIn($table, $id), true)) {
                    throw new ApiException(1, '上级菜单不能是自己的子级');
                }
                $data['update_time'] = time();
                Db::table($table)->where('id', '=', $id)->update($data);
                return $id;
            }
            $data['create_time'] = time();
            $data['update_time'] = time();
            return (int) Db::table($table)->insertGetId($data);
        }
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
     * 确保应用拥有总后台导航目录（已存在则直接返回）
     * 目录本身不跳转业务应用，子菜单为总后台管理页（菜单管理/权限节点）
     * @param string $app
     * @param string $title
     * @return int 菜单 ID
     */
    public static function ensureAppMenu(string $app, string $title = ''): int
    {
        $app = strtolower(trim($app));
        $row = Menu::where('app', '=', $app)->where('pid', '=', 0)->where('type', '=', 0)->find();
        if ($row !== null) {
            return (int) $row['id'];
        }

        $new = Menu::create([
            'pid'       => 0,
            'app'       => $app,
            'type'      => 0,
            'title'     => $title !== '' ? $title : $app,
            'icon'      => 'layui-icon-app',
            'url'       => '',
            'node_sign' => '',
            'sort'      => 80,
            'status'    => 1,
            'target'    => 0,
        ]);

        return (int) $new['id'];
    }

    /**
     * 定位菜单所属数据源（总后台或某个独立应用的菜单表）
     * @param int    $id
     * @param string $app 已知道的应用（可选）
     * @return array{app:string,table:string,row:array}|array{}
     */
    public static function locate(int $id, string $app = ''): array
    {
        if ($id <= 0) {
            return [];
        }
        $app = strtolower(trim($app));
        if ($app !== '') {
            $table = self::menuTable($app);
            $row   = Db::table($table)->where('id', '=', $id)->find();
            return $row === null ? [] : ['app' => $app, 'table' => $table, 'row' => $row];
        }
        $base = (string) (new Menu())->getTable();
        $row  = Db::table($base)->where('id', '=', $id)->find();
        if ($row !== null) {
            return ['app' => (string) ($row['app'] ?? ''), 'table' => $base, 'row' => $row];
        }
        foreach (GeneratedAppService::adminApps() as $item) {
            $name = (string) ($item['name'] ?? '');
            if ($name === '' || !self::isOwnTable($name)) {
                continue;
            }
            $table = self::menuTable($name);
            $row   = Db::table($table)->where('id', '=', $id)->find();
            if ($row !== null) {
                return ['app' => $name, 'table' => $table, 'row' => $row];
            }
        }
        return [];
    }

    /**
     * 删除菜单（级联删除子菜单，不删除权限节点）
     * @param int    $id
     * @param string $app 菜单所属应用（独立应用必须传入）
     * @return int 删除条数
     */
    public static function remove(int $id, string $app = ''): int
    {
        $found = self::locate($id, $app);
        if ($found === []) {
            return 0;
        }
        $table = (string) $found['table'];
        if ($table !== (string) (new Menu())->getTable()) {
            $ids = array_merge([$id], self::childIdsIn($table, $id));
            return (int) Db::table($table)->whereIn('id', $ids)->delete();
        }
        $ids   = array_merge([$id], self::childIds($id));
        $count = Menu::whereIn('id', $ids)->delete(true);
        return $count;
    }

    /**
     * 同级排序（拖拽后提交 [{id,sort,app?}]）
     * @param array  $items
     * @param string $app 菜单所属应用（独立应用必须传入，否则 id 碰撞时可能误改总后台菜单）
     * @return int 实际更新条数
     */
    public static function sort(array $items, string $app = ''): int
    {
        $app   = strtolower(trim($app));
        $count = 0;
        foreach ($items as $item) {
            if (!isset($item['id'])) {
                continue;
            }
            $menuId = (int) $item['id'];
            $found  = self::locate($menuId, $app !== '' ? $app : (string) ($item['app'] ?? ''));
            if ($found === []) {
                continue;
            }
            $payload = [
                'sort'        => (int) ($item['sort'] ?? 0),
                'update_time' => time(),
            ];
            if ((string) $found['table'] !== (string) (new Menu())->getTable()) {
                Db::table((string) $found['table'])->where('id', '=', $menuId)->update($payload);
            } else {
                Menu::where('id', '=', $menuId)->update($payload);
            }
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
        // 剥离查询参数（如 admin/menu/index?app=testa 只校验前段控制器方法）
        $url = trim(explode('?', $url, 2)[0]);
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
        // 统一按 Node::sign 口径归一化（api_build → apibuild、joinTable → join_table），
        // 避免菜单 URL 写法与权限节点注册的 sign 不一致导致误报死链
        $sign       = Node::sign($app, $controller, $action);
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
     * 递归取子菜单 ID（指定菜单表）
     * @param string $table
     * @param int    $pid
     * @return array<int>
     */
    protected static function childIdsIn(string $table, int $pid): array
    {
        $ids    = [];
        $exists = Db::table($table)->where('pid', '=', $pid)->column('id');
        foreach ($exists as $id) {
            $id      = (int) $id;
            $ids[]   = $id;
            $ids     = array_merge($ids, self::childIdsIn($table, $id));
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
