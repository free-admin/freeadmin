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
 * 对外访问地址 = {freeadmin.api.prefix}/{name}，即 /api/v1/{name}
 * 多应用中间件会把应用名 api 从 pathinfo 中剥离，因此路由规则注册为 v1/{name}
 * 来源：builtin() 手写接口 + discovered() 自动发现（CRUD 生成器产出的 #[ApiDoc] 接口）
 */
class ApiRoutes
{
    /** 自动发现结果的缓存键（php think freeadmin:node / freeadmin:build 扫描后会随权限缓存一并清除） */
    protected const CACHE_KEY = 'fa_api_routes_discovered';

    /** 读取类动作名（未显式声明 method 时默认开放 GET） */
    protected const READ_ACTIONS = ['list', 'index', 'detail', 'info', 'data', 'option'];

    /** @var array<int,array{method:string,name:string,dispatch:string,desc:string}>|null 进程内缓存 */
    protected static ?array $memo = null;

    /**
     * 全部接口定义（内置接口优先，同名不重复注册）
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string}>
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
        return self::$memo = $list;
    }

    /**
     * 内置接口定义
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string}>
     */
    protected static function builtin(): array
    {
        return [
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
    }

    /**
     * 自动发现 app/api/controller 下标注 #[ApiDoc] 的方法
     * 由 CRUD 生成器（freeadmin:build --api=1）产出的接口无需手工登记即可路由与入文档
     * @return array<int,array{method:string,name:string,dispatch:string,desc:string}>
     */
    protected static function discovered(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $list = [];
        $dir  = root_path('app') . 'api' . DIRECTORY_SEPARATOR . 'controller';
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
            $class = 'app\\api\\controller\\' . basename((string) $file, '.php');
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
                $name   = strtolower($ref->getShortName()) . '/' . $action;
                $list[] = [
                    'method'   => $attr->method !== ''
                        ? strtoupper($attr->method)
                        : (in_array($action, self::READ_ACTIONS, true) ? 'GET,POST' : 'POST'),
                    'name'     => $name,
                    'dispatch' => $ref->getShortName() . '/' . $method->getName(),
                    'desc'     => $attr->title !== '' ? $attr->title : $name,
                ];
            }
        }

        Cache::set(self::CACHE_KEY, $list, 86400);
        return $list;
    }

    /**
     * 按 name 取定义
     * @param string $name 形如 user/list，也接受 /api/v1/user/list 完整地址
     * @return array{method:string,name:string,dispatch:string,desc:string}|null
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
     * 归一化：去掉前缀、域名、首尾斜杠并转小写
     * @param string $name
     * @return string
     */
    public static function normalize(string $name): string
    {
        $name = trim($name);
        $name = (string) preg_replace('#^https?://[^/]+#i', '', $name);
        $name = (string) explode('?', $name)[0];
        $name = strtolower(trim($name, '/'));
        // 兼容传入完整地址（api/v1/user/list 或 v1/user/list）
        $name = (string) preg_replace('#^(api/)?v1/#', '', $name);
        return $name;
    }

    /**
     * 注册用路由规则（不含应用名）
     * @param string $name
     * @return string
     */
    public static function rule(string $name): string
    {
        return 'v1/' . self::normalize($name);
    }

    /**
     * 对外完整访问路径
     * @param string $name
     * @return string
     */
    public static function url(string $name): string
    {
        $prefix = trim((string) config('freeadmin.api.prefix', '/api/v1'), '/');
        return '/' . trim($prefix . '/' . self::normalize($name), '/');
    }

    /**
     * 权限节点标识（写入 fa_auth_node 的 sign）
     * @param string $name
     * @return string
     */
    public static function sign(string $name): string
    {
        return 'api/' . self::normalize($name);
    }
}
