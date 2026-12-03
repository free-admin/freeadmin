<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\attribute\AuthNode as AuthNodeAttr;
use app\common\library\Node;
use app\common\model\Admin as AdminModel;
use app\common\model\AuthNode;
use app\common\model\Role;
use app\common\model\RoleNode;
use think\facade\Cache;
use think\facade\Config;

/**
 * 权限节点服务
 * 1) 节点注册：扫描控制器方法上的 #[AuthNode] 属性，写入 fa_auth_node
 * 2) 权限判定：管理员 → 角色 → 节点 并集，结果按 admin_id + sign 缓存
 * 3) 缓存维护：节点/角色变更时清除对应缓存
 */
class NodeService
{
    /** 全库已注册 sign 集合（单次请求内存缓存） */
    protected static ?array $signSet = null;

    /** 超管标记（单次请求内存缓存，key=adminId） */
    protected static array $superMap = [];

    /**
     * 是否超级管理员（拥有全部节点，后台与 API 统一口径）
     * @param int $adminId
     * @return bool
     */
    public static function isSuper(int $adminId): bool
    {
        if ($adminId <= 0) {
            return false;
        }
        if (!isset(self::$superMap[$adminId])) {
            self::$superMap[$adminId] = AdminModel::where('id', '=', $adminId)
                ->where('is_super', '=', 1)
                ->count() > 0;
        }
        return self::$superMap[$adminId];
    }

    /**
     * 节点是否已注册
     * @param string $sign
     * @return bool
     */
    public static function exists(string $sign): bool
    {
        if (self::$signSet === null) {
            self::$signSet = array_flip(AuthNode::column('sign'));
        }
        return isset(self::$signSet[strtolower($sign)]);
    }

    /**
     * 重新载入 sign 集合
     * @return void
     */
    public static function reload(): void
    {
        self::$signSet = null;
    }

    /**
     * 管理员是否拥有节点权限
     * 规则：节点 status=0（已禁用）视为放行；
     *      节点属于独立权限应用时，以该应用自己的管理员/角色表判定；
     *      其余节点：超级管理员拥有全部节点，普通管理员按「节点所属应用」的角色并集判定
     * @param int    $adminId
     * @param string $sign
     * @return bool
     */
    public static function adminHasNode(int $adminId, string $sign): bool
    {
        $sign = strtolower($sign);
        $node = AuthNode::where('sign', '=', $sign)->find();
        if ($node === null || (int) $node['status'] === 0) {
            // 未注册或已禁用的节点不做拦截（禁用的节点等同公开）
            return true;
        }
        $app = (string) $node['app'];
        // 独立权限应用：管理员身份以应用自己的管理员表为准，不能套用总后台超管标记
        if ($app !== '' && AppProfile::independent($app)) {
            return in_array((int) $node['id'], AppAuthService::nodeIds($app, $adminId), true);
        }
        if (self::isSuper($adminId)) {
            return true;
        }
        $ids = self::adminNodeIds($adminId, $app);
        return in_array((int) $node['id'], $ids, true);
    }

    /**
     * 管理员拥有的节点 ID（角色并集，缓存 5 分钟）
     * 独立权限应用：改查应用自己的角色与节点表
     * @param int    $adminId
     * @param string $app 只统计指定应用的启用角色；空表示全部应用（总后台/API）
     * @return array<int>
     */
    public static function adminNodeIds(int $adminId, string $app = ''): array
    {
        if ($app !== '' && AppProfile::independent($app)) {
            return AppAuthService::nodeIds($app, $adminId);
        }
        $key    = 'fa_node_' . $adminId . ($app !== '' ? '_' . $app : '');
        $expire = (int) Config::get('freeadmin.permission.cache_expire', 300);
        $ids    = Cache::get($key);
        if (is_array($ids)) {
            return $ids;
        }
        $roleIds = RoleService::adminRoleIds($adminId, $app);
        $ids     = $roleIds === [] ? [] : RoleNode::whereIn('role_id', $roleIds)->column('node_id');
        $ids     = array_values(array_unique(array_map('intval', $ids)));
        Cache::set($key, $ids, $expire);
        return $ids;
    }

    /**
     * 管理员可见的节点列表（供前端 FA.auth 按钮显隐使用）
     * @param int    $adminId
     * @param string $app
     * @return array<int,array{sign:string,title:string}>
     */
    public static function adminNodeList(int $adminId, string $app = ''): array
    {
        $query = AuthNode::where('status', '=', 1);
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        $rows  = $query->field('id,sign,title')->select()->toArray();
        $ids   = self::adminNodeIds($adminId, $app);
        $list  = [];
        foreach ($rows as $row) {
            if (in_array((int) $row['id'], $ids, true)) {
                $list[] = ['sign' => (string) $row['sign'], 'title' => (string) $row['title']];
            }
        }
        return $list;
    }

    /**
     * 清除权限缓存
     * @param int $adminId 0 表示清除全部
     * @return void
     */
    public static function clearCache(int $adminId = 0): void
    {
        if ($adminId > 0) {
            Cache::delete('fa_node_' . $adminId);
            // 各应用维度缓存：角色归属应用去重后逐个清理
            foreach (array_unique(Role::column('app')) as $roleApp) {
                if ((string) $roleApp !== '') {
                    Cache::delete('fa_node_' . $adminId . '_' . $roleApp);
                }
            }
            // 同时清除该管理员的节点判定缓存
            foreach (AuthNode::column('sign') as $sign) {
                Cache::delete('fa_auth_' . $adminId . '_' . md5((string) $sign));
            }
        } else {
            Cache::clear();
        }
        self::$superMap = [];
        self::reload();
    }

    /**
     * 注册（Upsert）单个节点，供命令行与生成器调用
     * @param string $app
     * @param string $controller
     * @param string $action
     * @param string $title
     * @param string $module
     * @param int    $isMenu
     * @return array{0:string,1:string} [sign, 动作 add/update/enable/none]
     */
    public static function register(string $app, string $controller, string $action, string $title = '', string $module = '', int $isMenu = 0): array
    {
        $sign = Node::sign($app, $controller, $action);
        // action / controller 统一存规范化后的值，保证与 sign 完全对应
        $action     = Node::normalize($action);
        $controller = Node::controller($controller);
        $row  = AuthNode::where('sign', '=', $sign)->find();
        if ($row === null) {
            AuthNode::create([
                'app'        => strtolower($app),
                'controller' => $controller,
                'action'     => $action,
                'sign'       => $sign,
                'title'      => $title !== '' ? $title : $sign,
                'module'     => $module,
                'is_menu'    => $isMenu,
                'status'     => 1,
            ]);
            self::reload();
            return [$sign, 'add'];
        }

        $data = [
            'app'        => strtolower($app),
            'controller' => $controller,
            'action'     => $action,
        ];
        if ($title !== '') {
            $data['title'] = $title;
        }
        if ($module !== '') {
            $data['module'] = $module;
        }
        if ($isMenu) {
            $data['is_menu'] = 1;
        }
        $enable = (int) $row['status'] !== 1;
        // 逐项比对，内容未变化时不写库、不计入更新数
        $changed = [];
        foreach ($data as $key => $value) {
            if ((string) $row[$key] !== (string) $value) {
                $changed[$key] = $value;
            }
        }
        if ($enable) {
            $changed['status'] = 1;
        }
        if ($changed === []) {
            return [$sign, 'none'];
        }
        $actionType = $enable ? 'enable' : 'update';
        $row->save($changed);
        self::reload();
        return [$sign, $actionType];
    }

    /**
     * 扫描指定应用（或全部应用）的控制器方法并同步节点
     * 源码中已消失的方法置 status=0（不删除，保留角色关联历史）
     * 控制器存在语法错误或依赖缺失时仅跳过该文件，不中断整体扫描
     * @param string $app 应用名，* 表示全部
     * @return array{add:int,update:int,enable:int,none:int,disable:int,skip:int,errors:array<string>,apps:array<string,int>}
     */
    public static function scan(string $app = '*'): array
    {
        $result = [
            'add'     => 0,
            'update'  => 0,
            'enable'  => 0,
            'none'    => 0,
            'disable' => 0,
            'skip'    => 0,
            'errors'  => [],
            'apps'    => [],
        ];
        $apps   = $app === '*' ? self::scanApps() : [$app];
        $nowSigns = [];

        foreach ($apps as $appName) {
            $appName = (string) $appName;
            $dir     = root_path('app') . $appName . DIRECTORY_SEPARATOR . 'controller';
            if (!is_dir($dir)) {
                continue;
            }
            $count = 0;
            foreach (self::controllerFiles($dir) as $file) {
                $class = self::classFromFile($file, $appName);
                if ($class === '') {
                    continue;
                }
                try {
                    if (!class_exists($class)) {
                        continue;
                    }
                    $ref = new \ReflectionClass($class);
                } catch (\Throwable $e) {
                    $result['skip']++;
                    $result['errors'][] = str_replace(root_path(), '', str_replace(DIRECTORY_SEPARATOR, '/', $file))
                        . '：' . $e->getMessage();
                    continue;
                }
                if ($ref->isAbstract()) {
                    continue;
                }
                $controllerName = self::controllerFromPath($file, $dir);
                foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->class !== $class || str_starts_with($method->getName(), '__')) {
                        continue;
                    }
                    $attrs = $method->getAttributes(AuthNodeAttr::class);
                    if ($attrs === []) {
                        continue;
                    }
                    /** @var AuthNodeAttr $attr */
                    $attr = $attrs[0]->newInstance();
                    [$sign, $act] = self::register(
                        $attr->app !== '' ? $attr->app : $appName,
                        $controllerName,
                        $method->getName(),
                        $attr->title,
                        $attr->module,
                        $attr->menu ? 1 : 0
                    );
                    $nowSigns[strtolower($attr->app !== '' ? $attr->app : $appName)][] = $sign;
                    $count++;
                    $result[$act] = ($result[$act] ?? 0) + 1;
                }
            }
            $result['apps'][$appName] = $count;
        }

        // 源码中已消失的方法置为禁用（插件注册节点不参与扫描，避免被误禁用）
        foreach (AuthNode::field('id,app,sign,status,plugin_code')->select() as $row) {
            if ((string) ($row['plugin_code'] ?? '') !== '') {
                continue;
            }
            $rowApp = (string) $row['app'];
            if ($app !== '*' && $rowApp !== $app) {
                continue;
            }
            $list = $nowSigns[$rowApp] ?? [];
            if (!in_array((string) $row['sign'], $list, true) && (int) $row['status'] === 1) {
                $row->save(['status' => 0]);
                $result['disable']++;
            }
        }

        self::reload();
        return $result;
    }

    /**
     * 可扫描的应用列表（app 下含 controller 目录的目录）
     * @return array<string>
     */
    public static function scanApps(): array
    {
        $apps = [];
        foreach ((array) glob(root_path('app') . '*', GLOB_ONLYDIR) as $dir) {
            $name = basename((string) $dir);
            if ($name === 'common' || str_starts_with($name, '.') || !is_dir($dir . DIRECTORY_SEPARATOR . 'controller')) {
                continue;
            }
            $apps[] = $name;
        }
        return $apps;
    }

    /**
     * 递归取控制器文件
     * @param string $dir
     * @return array<string>
     */
    protected static function controllerFiles(string $dir): array
    {
        $files = [];
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
            $files[] = (string) $file;
        }
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $sub) {
            $files = array_merge($files, self::controllerFiles((string) $sub));
        }
        return $files;
    }

    /**
     * 由文件路径推导控制器名（多级目录用点号，与 request->controller() 一致）
     * @param string $file
     * @param string $baseDir
     * @return string
     */
    protected static function controllerFromPath(string $file, string $baseDir): string
    {
        $relative = str_replace($baseDir . DIRECTORY_SEPARATOR, '', $file);
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        return str_replace('.php', '', $relative);
    }

    /**
     * 由文件路径推导类全名
     * @param string $file
     * @param string $app
     * @return string
     */
    protected static function classFromFile(string $file, string $app): string
    {
        $class = 'app\\' . $app . '\\controller\\' . str_replace(
            ['.php', '/'],
            ['', '\\'],
            self::controllerFromPath($file, root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller')
        );
        return $class;
    }

    /**
     * 节点列表（按 app / module 分组，供角色授权树使用）
     * @param string $app
     * @return array
     */
    public static function nodeList(string $app = ''): array
    {
        $query = AuthNode::order('app asc, controller asc, id asc');
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        return $query->select()->toArray();
    }

    /**
     * 构造角色授权用节点树：应用 → 控制器 → 节点
     * @param string $app
     * @return array
     */
    public static function nodeTree(string $app = ''): array
    {
        $rows = self::nodeList($app);
        $tree = [];
        foreach ($rows as $row) {
            $appName      = (string) $row['app'];
            $controller   = (string) $row['controller'];
            $groupKey     = $row['module'] !== '' ? (string) $row['module'] : $controller;
            $tree[$appName][$groupKey][] = [
                'id'    => (int) $row['id'],
                'title' => (string) $row['title'],
                'sign'  => (string) $row['sign'],
                'pid'   => $appName . '|' . $groupKey,
            ];
        }
        $out = [];
        foreach ($tree as $appName => $groups) {
            $children = [];
            foreach ($groups as $groupKey => $nodes) {
                $children[] = [
                    'id'       => 'g_' . $appName . '_' . md5((string) $groupKey),
                    'title'    => (string) $groupKey,
                    'pid'      => $appName,
                    'children' => $nodes,
                ];
            }
            $out[] = [
                'id'       => $appName,
                'title'    => $appName,
                'pid'      => 0,
                'children' => $children,
            ];
        }
        return $out;
    }
}
