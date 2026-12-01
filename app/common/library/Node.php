<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点工具
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library;

use think\facade\Route;

/**
 * 节点标识工具
 * 统一约定 sign = strtolower("{app}/{controller}/{action}")
 * 控制器多级目录使用点号分隔（think-multi-app 默认行为），例如
 * app/admin/controller/mall/Order.php → admin/mall.order/index
 * 中间件阶段尚未完成控制器调度，定位一律走 locate()（pathinfo 兜底）
 */
class Node
{
    /**
     * 生成节点标识
     * @param string $app       应用名
     * @param string $controller 控制器名（可含点号）
     * @param string $action     方法名
     * @return string
     */
    public static function sign(string $app, string $controller, string $action): string
    {
        // 控制器统一转小写、多级目录用 / 分隔，并去掉下划线：
        // 同一控制器的 URL 段（audit_demo）与类名（AuditDemo）在权限口径上统一为 auditdemo，
        // 保证节点扫描结果与请求 pathinfo 推导结果一致
        $controller = self::controller($controller);
        $action     = self::normalize($action);
        $app        = strtolower(trim($app));

        return $app . '/' . $controller . '/' . $action;
    }

    /**
     * 控制器段归一化：去等级目录转斜杠、去下划线、转小写
     * audit_demo / AuditDemo / v2.AuditDemo → auditdemo / v2/auditdemo
     * @param string $controller
     * @return string
     */
    public static function controller(string $controller): string
    {
        return strtolower(str_replace(['_', '.'], ['', '/'], trim($controller)));
    }

    /**
     * 取当前请求的节点标识
     * @param \think\Request|null $request
     * @return string
     */
    public static function current(?object $request = null): string
    {
        return self::locate($request)['sign'];
    }

    /**
     * 定位当前请求的 应用 / 控制器 / 动作 / 节点标识
     * 中间件在控制器调度之前执行，此时 request->controller() 与 action() 均为空，
     * 因此统一从 pathinfo 兜底推导，保证与节点扫描注册出的 sign 口径一致
     * @param \think\Request|null $request
     * @return array{app:string,controller:string,action:string,sign:string}
     */
    public static function locate(?object $request = null): array
    {
        $request = $request ?? request();
        $app     = (string) app()->http->getName();
        if ($app === '') {
            $app = strtolower((string) ($request->route()['app'] ?? ''));
        }

        $controller = trim((string) $request->controller());
        $action     = trim((string) $request->action());

        // 版本段被误识别为控制器（/api/v2/doc/index → controller=v2）：改由 pathinfo 重新推导，
        // 保证 v2+ 接口的节点口径为 api/v2/{controller}/{action}
        if ($controller !== '' && preg_match('/^v\d+$/i', $controller) === 1) {
            [$controller, $action] = self::fromPath((string) $request->pathinfo(), $app);
        }

        if ($controller === '') {
            [$controller, $action] = self::fromPath((string) $request->pathinfo(), $app);
        }

        return [
            'app'        => $app,
            'controller' => $controller,
            'action'     => $action,
            'sign'       => self::sign($app, $controller, $action),
        ];
    }

    /**
     * 从 pathinfo 推导控制器与动作
     * @param string $path pathinfo（think-multi-app 已剥离应用名）
     * @param string $app  当前应用名
     * @return array{0:string,1:string}
     */
    protected static function fromPath(string $path, string $app): array
    {
        $segments = array_values(array_filter(explode('/', strtolower(trim($path, '/'))), static function ($item) {
            return $item !== '';
        }));

        // 兼容未剥离应用名的场景（如单应用绑定部署）
        if ($segments !== [] && $app !== '' && $segments[0] === strtolower($app)) {
            array_shift($segments);
        }

        // API 路由注册形式为 {version}/{controller}/{action}，需要剥掉版本段
        $version = self::apiVersion();
        if ($version !== '' && $segments !== [] && $segments[0] === $version) {
            array_shift($segments);
        }

        $action = (string) array_pop($segments);
        // 去掉伪静态后缀：仅作用于末段动作（data.html → data）；
        // 控制器段中的点号是多级目录分隔符（v2.doc），不能当扩展名剥离
        $action     = (string) preg_replace('/\.[a-z0-9]+$/i', '', $action);
        $controller = implode('.', $segments);

        // 仅一段时视为控制器，动作取 index
        if ($controller === '') {
            $controller = $action;
            $action     = 'index';
        }

        return [$controller === '' ? 'index' : $controller, $action === '' ? 'index' : $action];
    }

    /**
     * API 路由前缀的版本段（/api/v1 → v1）
     * @return string
     */
    protected static function apiVersion(): string
    {
        $prefix   = trim((string) (config('freeadmin.api.prefix') ?: ''), '/');
        $segments = array_values(array_filter(explode('/', $prefix)));

        return $segments === [] ? '' : strtolower((string) end($segments));
    }

    /**
     * 方法名规范化：驼峰 → 下划线小写（resetPwd → reset_pwd）
     * @param string $action
     * @return string
     */
    public static function normalize(string $action): string
    {
        $action = trim($action);
        if ($action === '') {
            return 'index';
        }
        $under = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $action));
        return str_replace('/', '_', $under);
    }

    /**
     * 解析 sign 为三段
     * @param string $sign
     * @return array{0:string,1:string,2:string}
     */
    public static function parse(string $sign): array
    {
        $parts = explode('/', strtolower(trim($sign, '/')));
        return [
            $parts[0] ?? '',
            $parts[1] ?? '',
            $parts[2] ?? 'index',
        ];
    }

    /**
     * 是否应用登录入口（{app}/login/{action}）
     * 各应用拥有独立登录入口，登录相关动作无需登录态与权限节点校验
     * @param string $sign
     * @return bool
     */
    public static function isLoginEntry(string $sign): bool
    {
        $parts = explode('/', strtolower(trim($sign, '/')));
        return count($parts) === 3
            && $parts[1] === 'login'
            && in_array($parts[2], ['index', 'captcha', 'dologin', 'logout'], true);
    }

    /**
     * 判断 sign 是否在白名单中（支持通配 *）
     * @param string $sign
     * @param array  $allow
     * @return bool
     */
    public static function inAllow(string $sign, array $allow): bool
    {
        $sign = strtolower(trim($sign, '/'));
        if (self::matchAllow($sign, $allow)) {
            return true;
        }
        // 版本段忽略：v2/doc/index 与 doc/index 等价，同一份白名单对所有 API 版本生效
        $versionless = (string) preg_replace('#^v\d+/#', '', $sign);
        return $versionless !== $sign && self::matchAllow($versionless, $allow);
    }

    /**
     * 白名单匹配（完全匹配或前缀通配）
     * @param string $sign 已小写、无首尾斜杠
     * @param array  $allow
     * @return bool
     */
    protected static function matchAllow(string $sign, array $allow): bool
    {
        foreach ($allow as $rule) {
            $rule = strtolower(trim((string) $rule, '/'));
            if ($rule === '') {
                continue;
            }
            // 完全匹配
            if ($rule === $sign) {
                return true;
            }
            // 前缀通配：admin/index/* 匹配 admin/index/xxx
            if (str_ends_with($rule, '*') && str_starts_with($sign, rtrim($rule, '*'))) {
                return true;
            }
        }
        return false;
    }
}
