<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 后台登录校验中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\library\Node;
use app\common\service\AdminService;
use app\common\service\AppAuthService;
use app\common\service\AppProfile;
use Closure;
use think\facade\Config;
use think\facade\Session;
use think\Response;

/**
 * 后台登录校验
 * 规则：
 * 1) 免登录白名单（登录页、验证码、登录、退出；各业务应用登录入口同样放行）
 * 2) 无登录态：AJAX/JSON 请求返回 401 JSON，页面请求 302 跳当前应用登录页
 * 3) 空闲超时：超过 freeadmin.admin.session_expire 未活动则销毁会话并要求重新登录
 * 4) 锁屏状态：仅总后台生效（生成应用不提供锁屏页），除解锁接口外一律跳锁屏页
 * 5) IP 白名单：管理员配置了 ip_whitelist 时，所有后台请求都校验来源 IP
 */
class AdminAuth
{
    /**
     * 免登录的节点（app/controller/action 小写）
     * 业务应用登录入口由 isLoginEntry 动态识别
     */
    protected array $noNeedLogin = [
        'admin/login/index',
        'admin/login/captcha',
        'admin/login/dologin',
    ];

    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $sign = $this->sign($request);
        $app  = $this->appFromSign($sign);

        // 1) 免登录白名单
        if (in_array($sign, $this->noNeedLogin, true) || $this->isLoginEntry($sign)) {
            return $next($request);
        }

        // 独立权限应用：登录态必须来自本应用自己的管理员表
        if (AppProfile::independent($app)) {
            return $this->handleIndependent($request, $next, $app);
        }

        $admin = Session::get('admin');
        if (empty($admin) || empty($admin['id'])) {
            return $this->unauthorized($request, '登录状态已失效，请重新登录', 401, $app);
        }

        // 独立权限应用的会话只能访问本应用：禁止用应用账号越权访问总后台/继承权限应用
        if ((string) ($admin['app'] ?? '') !== '') {
            Session::delete('admin');
            Session::delete('login_token');
            return $this->unauthorized($request, '当前登录属于其他应用，请重新登录', 401, $app);
        }

        // 2) 空闲超时检测
        $expire = (int) Config::get('freeadmin.admin.session_expire', 7200);
        if ($expire > 0 && !empty($admin['login_time']) && (time() - (int) $admin['login_time']) > $expire) {
            Session::delete('admin');
            return $this->unauthorized($request, '登录已超时，请重新登录', 401, $app);
        }

        // 3) IP 白名单校验（支持 192.168.1.* 前缀通配）
        $white = trim((string) ($admin['ip_whitelist'] ?? ''));
        if ($white !== '') {
            $list  = array_filter(array_map('trim', explode(',', $white)));
            $ip    = (string) $request->ip();
            $allow = false;
            foreach ($list as $rule) {
                if ($rule === $ip) {
                    $allow = true;
                    break;
                }
                if (str_ends_with($rule, '*') && str_starts_with($ip, rtrim($rule, '*'))) {
                    $allow = true;
                    break;
                }
            }
            if (!$allow) {
                return $this->unauthorized($request, '当前 IP（' . $ip . '）不在允许登录范围内', 403, $app);
            }
        }

        // 4) 锁屏拦截（仅总后台；生成应用未提供锁屏页）
        if ($app === 'admin' && (int) Session::get('admin_lock', 0) === 1 && $sign !== 'admin/login/unlock' && $sign !== 'admin/login/logout') {
            if ($this->isJsonWant($request)) {
                return json(['code' => 423, 'msg' => '界面已锁定，请解锁后继续操作']);
            }
            if ($this->isFrameNavigation($request)) {
                return $this->frameEscape('/admin/login/lock', '界面已锁定');
            }
            return redirect('/admin/login/lock');
        }

        // 5) 账号状态与登录令牌复核（禁用/强制下线/异地登录后立即失效）
        $reason = AdminService::verifySession((int) $admin['id'], (string) Session::get('login_token', ''));
        if ($reason !== '') {
            Session::delete('admin');
            Session::delete('login_token');
            return $this->unauthorized($request, $reason, 401, $app);
        }

        return $next($request);
    }

    /**
     * 独立权限应用的登录校验
     * 会话必须属于当前应用（session.admin.app），并用独立管理员表复核状态与令牌
     * @param \think\Request $request
     * @param Closure        $next
     * @param string         $app
     * @return Response
     */
    protected function handleIndependent($request, Closure $next, string $app): Response
    {
        $admin = Session::get('admin');
        if (empty($admin['id']) || (string) ($admin['app'] ?? '') !== $app) {
            return $this->unauthorized($request, '登录状态已失效，请重新登录', 401, $app);
        }

        // 空闲超时检测
        $expire = (int) Config::get('freeadmin.admin.session_expire', 7200);
        if ($expire > 0 && !empty($admin['login_time']) && (time() - (int) $admin['login_time']) > $expire) {
            Session::delete('admin');
            return $this->unauthorized($request, '登录已超时，请重新登录', 401, $app);
        }

        // 账号状态与登录令牌复核（独立管理员表）
        $reason = AppAuthService::verifySession($app, (int) $admin['id'], (string) Session::get('login_token', ''));
        if ($reason !== '') {
            Session::delete('admin');
            Session::delete('login_token');
            return $this->unauthorized($request, $reason, 401, $app);
        }

        return $next($request);
    }

    /**
     * 当前请求所属应用（sign 首段，如 shop/login/index → shop）
     * @param string $sign
     * @return string
     */
    protected function appFromSign(string $sign): string
    {
        $app = explode('/', strtolower($sign))[0];
        return $app !== '' ? $app : 'admin';
    }

    /**
     * 是否应用登录入口（{app}/login/{action}）
     * 每个后台/前台应用都拥有独立登录入口，统一免登录
     * @param string $sign
     * @return bool
     */
    protected function isLoginEntry(string $sign): bool
    {
        return Node::isLoginEntry($sign);
    }

    /**
     * 应用登录地址：总后台读配置，业务应用固定为 /{app}/login/index
     * @param string $app
     * @return string
     */
    protected function loginUrl(string $app): string
    {
        if ($app === '' || $app === 'admin') {
            return (string) Config::get('freeadmin.admin.login_url', '/admin/login/index');
        }
        return '/' . $app . '/login/index';
    }

    /**
     * 当前请求的节点标识：app/controller/action，与节点扫描时的 sign 保持完全一致
     * @param \think\Request $request
     * @return string
     */
    protected function sign($request): string
    {
        // 中间件阶段尚未完成控制器调度，由 Node::locate 从 pathinfo 兜底推导
        return Node::locate($request)['sign'];
    }

    /**
     * 未授权响应
     * @param \think\Request $request
     * @param string         $msg
     * @param int            $code
     * @param string         $app 当前应用（决定跳转哪个登录入口）
     * @return Response
     */
    protected function unauthorized($request, string $msg, int $code = 401, string $app = 'admin'): Response
    {
        $loginUrl = $this->loginUrl($app);
        if ($this->isJsonWant($request)) {
            return json(['code' => $code, 'msg' => $msg, 'data' => ['login_url' => $loginUrl]])->code(401);
        }
        // 标签页/弹层等 iframe 内的页面导航：登录页不能嵌在里面展示，返回顶层跳转页
        if ($this->isFrameNavigation($request)) {
            return $this->frameEscape($loginUrl, $msg);
        }
        return redirect($loginUrl);
    }

    /**
     * 是否 iframe 内的页面导航请求（浏览器对 iframe 导航自动携带 Sec-Fetch-Dest: iframe）
     * @param \think\Request $request
     * @return bool
     */
    protected function isFrameNavigation($request): bool
    {
        return strtolower(trim((string) $request->header('sec-fetch-dest', ''))) === 'iframe';
    }

    /**
     * 顶层跳转页：iframe 内无法直接驱动顶层导航，输出一段脚本让顶框架跳转
     * @param string $url
     * @param string $msg
     * @return Response
     */
    protected function frameEscape(string $url, string $msg): Response
    {
        $target = (string) json_encode($url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $html   = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>跳转中</title></head>'
            . '<body><p style="padding:24px;font:14px/1.8 sans-serif;color:#666">'
            . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '，正在跳转…</p>'
            . '<script>window.top.location.replace(' . $target . ');</script>'
            . '</body></html>';

        return Response::create($html, 'html', 200);
    }

    /**
     * 是否期望 JSON 响应（AJAX / JSON 头 / API 应用）
     * @param \think\Request $request
     * @return bool
     */
    protected function isJsonWant($request): bool
    {
        return $request->isAjax()
            || fa_is_json_body($request)
            || str_contains((string) $request->header('accept', ''), 'application/json');
    }
}
