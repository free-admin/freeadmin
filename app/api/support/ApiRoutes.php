<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 路由注册表（路由文件与接口文档共用，保证只有一处定义）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\support;

use app\common\attribute\ApiDoc;
use app\common\base\BaseApiController;
use app\common\library\Node;
use think\facade\Cache;

/**
 * 接口路由清单
 * name：{controller}/{action} 小写，同时作为权限节点 sign 的后两段（api/user/list）
 * 对外访问地址 = 版本前缀/{name}，即 /api/v1/{name} 或 /api/v2/{name}
 * 多应用中间件会把应用名 api 从 pathinfo 中剥离，因此路由规则注册为 v1/{name}、v2/{name}
 * 版本约定：
 *   - 默认版本（freeadmin.api.prefix，默认 v1）的控制器放在 app/api/controller 顶层
 *   - 其余版本放在 app/api/controller/{version} 子目录，生成器 --api-version=v2 自动落位
 *   - 默认版本的接口 name 不带版本段；v2 等接口 name 带版本段（v2/user/list）
 *   - 权限节点 sign 与 name 对应：v1 为 api/user/list，v2 为 api/v2/user/list（按版本独立授权）
 * 来源：builtin() 手写接口 + discovered() 自动发现（CRUD 生成器产出的 #[ApiDoc] 接口）
 */
class ApiRoutes
{
    /** 自动发现结果的缓存键（php think freeadmin:node / freeadmin:build 扫描后会随权限缓存一并清除） */
    protected const CACHE_KEY = 'fa_api_routes_discovered_v2';

    /** 读取类动作名（未显式声明 method 时默认开放 GET） */
    protected const READ_ACTIONS = ['list', 'index', 'detail', 'info', 'data', 'option'];

    /** @var array<int,array{method:string,name:string,dispatch:string,desc:string,version:string}>|null 进程内缓存 */
    protected static ?array $memo = null;

    /**
     * 全部接口定义（内置接口优先，同名不重复注册）
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string,version:string}>
     */
    public static function all(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }
        $list = self::builtin();
        foreach (self::discovered() as $item) {
            $exists = false;
            foreach ($list as $row) {
                if ($row['name'] === $item['name']) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $list[] = $item;
            }
        }
        // 非默认版本的文档路由：文档页/元数据/调试属于公共能力，各版本前缀下均可访问
        foreach (self::docAliases() as $item) {
            $exists = false;
            foreach ($list as $row) {
                if ($row['name'] === $item['name']) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $list[] = $item;
            }
        }
        return self::$memo = $list;
    }

    /**
     * 非默认版本的文档路由别名（v2/doc/index → 顶层 Doc 控制器）
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string,version:string}>
     */
    protected static function docAliases(): array
    {
        $default = self::defaultVersion();
        $list    = [];
        foreach (self::versions() as $version => $prefix) {
            if ($version === $default) {
                continue;
            }
            $items = [
                ['GET', 'index', '在线接口文档页面'],
                ['GET', 'data', '接口元数据'],
                ['POST', 'debug', '接口在线调试'],
            ];
            foreach ($items as [$method, $action, $desc]) {
                $list[] = [
                    'method'   => $method,
                    'name'     => $version . '/doc/' . $action,
                    'dispatch' => 'Doc/' . $action,
                    'desc'     => $desc,
                    'version'  => $version,
                ];
            }
        }
        return $list;
    }

    /**
     * 内置接口定义（统一挂在默认版本下）
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string,version:string}>
     */
    protected static function builtin(): array
    {
        $rows = [
            ['method' => 'POST', 'name' => 'auth/login', 'dispatch' => 'Auth/login', 'desc' => '获取访问令牌'],
            ['method' => 'POST', 'name' => 'auth/refresh', 'dispatch' => 'Auth/refresh', 'desc' => '刷新访问令牌'],
            ['method' => 'POST', 'name' => 'auth/logout', 'dispatch' => 'Auth/logout', 'desc' => '注销访问令牌'],
            ['method' => 'POST', 'name' => 'auth/check', 'dispatch' => 'Auth/check', 'desc' => '客户端凭证自检'],
            ['method' => 'POST', 'name' => 'clientauth/login', 'dispatch' => 'ClientAuth/login', 'desc' => '客户端账号密码登录'],
            ['method' => 'POST', 'name' => 'clientauth/register', 'dispatch' => 'ClientAuth/register', 'desc' => '客户端账号注册'],
            ['method' => 'POST', 'name' => 'clientauth/sms_code', 'dispatch' => 'ClientAuth/smsCode', 'desc' => '发送短信验证码'],
            ['method' => 'POST', 'name' => 'clientauth/sms_login', 'dispatch' => 'ClientAuth/smsLogin', 'desc' => '短信验证码登录'],
            ['method' => 'GET,POST', 'name' => 'clientauth/wechat_url', 'dispatch' => 'ClientAuth/wechatUrl', 'desc' => '获取公众号授权地址'],
            ['method' => 'POST', 'name' => 'clientauth/wechat_login', 'dispatch' => 'ClientAuth/wechatLogin', 'desc' => '公众号授权登录'],
            ['method' => 'POST', 'name' => 'clientauth/mini_login', 'dispatch' => 'ClientAuth/miniLogin', 'desc' => '小程序登录'],
            ['method' => 'POST', 'name' => 'clientauth/refresh', 'dispatch' => 'ClientAuth/refresh', 'desc' => '刷新会员令牌'],
            ['method' => 'POST', 'name' => 'clientauth/logout', 'dispatch' => 'ClientAuth/logout', 'desc' => '客户端退出登录'],
            ['method' => 'GET,POST', 'name' => 'clientuser/info', 'dispatch' => 'ClientUser/info', 'desc' => '当前用户信息'],
            ['method' => 'POST', 'name' => 'clientuser/update', 'dispatch' => 'ClientUser/update', 'desc' => '修改个人资料'],
            ['method' => 'POST', 'name' => 'clientuser/bind_mobile', 'dispatch' => 'ClientUser/bindMobile', 'desc' => '绑定手机号'],
            ['method' => 'GET,POST', 'name' => 'wechatserver/serve', 'dispatch' => 'WechatServer/serve', 'desc' => '公众号服务器回调'],
            ['method' => 'GET', 'name' => 'user/info', 'dispatch' => 'User/info', 'desc' => '当前管理员信息'],
            ['method' => 'GET', 'name' => 'user/list', 'dispatch' => 'User/list', 'desc' => '管理员列表'],
            ['method' => 'GET', 'name' => 'doc/index', 'dispatch' => 'Doc/index', 'desc' => '在线接口文档页面'],
            ['method' => 'GET', 'name' => 'doc/data', 'dispatch' => 'Doc/data', 'desc' => '接口元数据'],
            ['method' => 'POST', 'name' => 'doc/debug', 'dispatch' => 'Doc/debug', 'desc' => '接口在线调试'],
        ];

        $version = self::defaultVersion();
        foreach ($rows as &$row) {
            $row['version'] = $version;
        }
        unset($row);

        return $rows;
    }

    /**
     * 自动发现 app/api/controller 下标注 #[ApiDoc] 的方法
     * 顶层目录 = 默认版本；controller/{vN} 子目录 = 对应版本
     * 由 CRUD 生成器（freeadmin:build --api=1 --api-version=v2）产出的接口无需手工登记即可路由与入文档
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string,version:string}>
     */
    protected static function discovered(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $default      = self::defaultVersion();
        $builtinNames = array_column(self::builtin(), 'name');
        $list = [];
        foreach (self::versionDirs() as $version => $dir) {
            $namespace = 'app\\api\\controller' . ($version === $default ? '' : '\\' . $version);
            foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
                $short = basename((string) $file, '.php');
                $class = $namespace . '\\' . $short;
                try {
                    if (!class_exists($class)) {
                        continue;
                    }
                    $ref = new \ReflectionClass($class);
                } catch (\Throwable) {
                    continue;
                }
                if ($ref->isAbstract() || !$ref->isSubclassOf(BaseApiController::class)) {
                    continue;
                }
                foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getDeclaringClass()->getName() !== $ref->getName()
                        || str_starts_with($method->getName(), '__')) {
                        continue;
                    }
                    $attrs = $method->getAttributes(ApiDoc::class);
                    if ($attrs === []) {
                        continue;
                    }
                    try {
                        /** @var ApiDoc $attr */
                        $attr = $attrs[0]->newInstance();
                    } catch (\Throwable) {
                        continue;
                    }
                    $action = Node::normalize($method->getName());
                    $short  = $ref->getShortName();
                    // URL 段统一与生成器保持一致（AuditDemo → audit_demo）；
                    // 内置接口（ClientAuth 等）历史上使用合并小写名字，继续沿用避免别名重复
                    $controller = in_array(strtolower($short) . '/' . $action, $builtinNames, true)
                        ? strtolower($short)
                        : self::controller($short);
                    $name = ($version !== $default ? $version . '/' : '') . $controller . '/' . $action;
                    $list[] = [
                        'method'   => $attr->method !== ''
                            ? strtoupper($attr->method)
                            : (in_array($action, self::READ_ACTIONS, true) ? 'GET,POST' : 'POST'),
                        'name'     => $name,
                        // 非默认版本使用子目录控制器：dispatch 带版本段（点号分隔），
                        // 与 think\route\dispatch\Controller 的 layer 解析规则一致
                        'dispatch' => ($version !== $default ? $version . '.' : '')
                            . $short . '/' . $method->getName(),
                        'desc'     => $attr->title !== '' ? $attr->title : $name,
                        'version'  => $version,
                    ];
                }
            }
        }

        Cache::set(self::CACHE_KEY, $list, 86400);
        return $list;
    }

    /**
     * 清除自动发现/路由缓存（接口文件新增或删除后调用）
     * @return void
     */
    public static function clearCache(): void
    {
        Cache::delete(self::CACHE_KEY);
        self::$memo = null;
    }

    /**
     * 版本目录清单：[版本 => 控制器目录]
     * 顶层目录固定代表默认版本，其余版本使用 controller/{version} 子目录
     * @return array<string,string>
     */
    public static function versionDirs(): array
    {
        $base  = root_path('app') . 'api' . DIRECTORY_SEPARATOR . 'controller';
        $dirs  = [self::defaultVersion() => $base];
        foreach (array_keys(self::versions()) as $version) {
            if ($version === self::defaultVersion()) {
                continue;
            }
            $sub = $base . DIRECTORY_SEPARATOR . $version;
            if (is_dir($sub)) {
                $dirs[$version] = $sub;
            }
        }
        return $dirs;
    }

    /**
     * 已登记版本：[版本 => 路由前缀]
     * 在 config/freeadmin.php 的 api.versions 中登记后才会注册与生成
     * @return array<string,string>
     */
    public static function versions(): array
    {
        $configured = (array) config('freeadmin.api.versions', []);
        $out        = [];
        foreach ($configured as $version => $prefix) {
            $version = strtolower(trim((string) $version));
            if (preg_match('/^v\d+$/', $version) !== 1) {
                continue;
            }
            $prefix = '/' . trim((string) $prefix, '/');
            $out[$version] = $prefix === '/' ? '/api/' . $version : $prefix;
        }
        if ($out === []) {
            $prefix  = '/' . trim((string) config('freeadmin.api.prefix', '/api/v1'), '/');
            $segment = strtolower((string) substr($prefix, (int) strrpos($prefix, '/') + 1));
            $version = preg_match('/^v\d+$/', $segment) === 1 ? $segment : 'v1';
            $out[$version] = $prefix;
        }
        // 默认版本的控制器固定位于顶层，未登记时按 api.prefix 自动补充，
        // 避免默认版本缺失导致路由、文档与生成器的前缀口径不一致
        $default = self::defaultVersion();
        if (!isset($out[$default])) {
            $out = [$default => '/' . trim((string) config('freeadmin.api.prefix', '/api/v1'), '/')] + $out;
        }
        return $out;
    }

    /**
     * 默认版本（控制器位于 app/api/controller 顶层，内置接口只挂在该版本）
     * @return string
     */
    public static function defaultVersion(): string
    {
        $prefix  = '/' . trim((string) config('freeadmin.api.prefix', '/api/v1'), '/');
        $segment = strtolower((string) substr($prefix, (int) strrpos($prefix, '/') + 1));
        return preg_match('/^v\d+$/', $segment) === 1 ? $segment : 'v1';
    }

    /**
     * 版本对应的路由前缀
     * @param string $version
     * @return string
     */
    public static function prefix(string $version = ''): string
    {
        $versions = self::versions();
        if ($version !== '' && isset($versions[$version])) {
            return $versions[$version];
        }
        return $versions[self::defaultVersion()] ?? '/api/v1';
    }

    /**
     * 控制器短名转 URL 段（大驼峰 → 下划线小写）：AuditDemo → audit_demo
     * @param string $shortName
     * @return string
     */
    public static function controller(string $shortName): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', trim($shortName)));
    }

    /**
     * 按 name 取定义
     * @param string $name 形如 user/list，也接受 /api/v1/user/list、/api/v2/user/list 完整地址
     * @return array{method:string,name:string,dispatch:string,desc:string,version:string}|null
     */
    public static function find(string $name): ?array
    {
        $name = self::normalize($name);
        foreach (self::all() as $item) {
            if ($item['name'] === $name) {
                return $item;
            }
        }
        return null;
    }

    /**
     * 归一化：去掉域名、查询串、前缀、首尾斜杠并转小写
     * 默认版本的版本段会被去掉（/api/v1/user/list → user/list），
     * 其他版本保留版本段（/api/v2/user/list → v2/user/list）
     * @param string $name
     * @return string
     */
    public static function normalize(string $name): string
    {
        $name = trim($name);
        $name = (string) preg_replace('#^https?://[^/]+#i', '', $name);
        $name = (string) explode('?', $name)[0];
        $name = strtolower(trim($name, '/'));

        // 优先按登记的前缀整体剥离：/api/v2/user/list → v2/user/list，/api/v1/user/list → user/list
        $default  = self::defaultVersion();
        $prefixes = self::versions();
        if (!isset($prefixes[$default])) {
            $prefixes[$default] = '/' . trim((string) config('freeadmin.api.prefix', '/api/v1'), '/');
        }
        foreach ($prefixes as $version => $prefix) {
            $prefix = strtolower(trim((string) $prefix, '/'));
            if ($prefix === '' || ($name !== $prefix && !str_starts_with($name, $prefix . '/'))) {
                continue;
            }
            $rest = trim((string) substr($name, strlen($prefix)), '/');
            return $version === $default ? $rest : $version . '/' . $rest;
        }

        // 兼容 /api/... 前缀与不带前缀的 name
        $name     = (string) preg_replace('#^api/#', '', $name);
        $segments = explode('/', $name);
        if (count($segments) > 1 && $segments[0] === $default) {
            array_shift($segments);
        }
        return implode('/', $segments);
    }

    /**
     * name 所属版本
     * @param string $name
     * @return string
     */
    public static function versionOf(string $name): string
    {
        $name     = self::normalize($name);
        $segments = explode('/', $name);
        if (count($segments) > 2 && isset(self::versions()[$segments[0]])) {
            return $segments[0];
        }
        return self::defaultVersion();
    }

    /**
     * 去掉 name 中的版本段（默认版本本来就不带版本段）
     * @param string $name
     * @return string
     */
    protected static function stripVersion(string $name): string
    {
        $name     = self::normalize($name);
        $segments = explode('/', $name);
        $version  = self::versionOf($name);
        if ($version !== self::defaultVersion() && count($segments) > 2 && $segments[0] === $version) {
            array_shift($segments);
        }
        return implode('/', $segments);
    }

    /**
     * 注册用路由规则（不含应用名）
     * @param string $name
     * @return string
     */
    public static function rule(string $name): string
    {
        $name     = self::normalize($name);
        $version  = self::versionOf($name);
        return $version . '/' . self::stripVersion($name);
    }

    /**
     * 对外完整访问路径
     * @param string $name
     * @return string
     */
    public static function url(string $name): string
    {
        $name    = self::normalize($name);
        $prefix  = self::prefix(self::versionOf($name));
        return '/' . trim($prefix . '/' . self::stripVersion($name), '/');
    }

    /**
     * 权限节点标识（写入 fa_auth_node 的 sign）
     * 控制器段与节点扫描口径一致（去下划线）：audit_demo → auditdemo
     * 默认版本：api/user/list；v2：api/v2/auditdemo/list
     * @param string $name
     * @return string
     */
    public static function sign(string $name): string
    {
        $segments = explode('/', self::normalize($name));
        $action   = (string) array_pop($segments);

        return 'api/' . str_replace('_', '', implode('/', $segments)) . '/' . $action;
    }
}
