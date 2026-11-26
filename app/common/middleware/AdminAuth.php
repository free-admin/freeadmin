<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 后台登录校验中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\library\Node;
use app\common\service\AdminService;
use Closure;
use think\facade\Config;
use think\facade\Session;
use think\Response;

/**
 * 后台登录校验
 * 规则：
 * 1) 免登录白名单（登录页、验证码、退出）直接放行
 * 2) 无登录态：AJAX/JSON 请求返回 401 JSON，页面请求 302 跳登录页
 * 3) 空闲超时：超过 freeadmin.admin.session_expire 未活动则销毁会话并要求重新登录
 * 4) 锁屏状态：除解锁接口外一律跳锁屏页
 * 5) IP 白名单：管理员配置了 ip_whitelist 时，所有后台请求都校验来源 IP
 */
class AdminAuth
{
    /**
     * 免登录的节点（app/controller/action 小写）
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

        // 1) 免登录白名单
        if (in_array($sign, $this->noNeedLogin, true)) {
            return $next($request);
        }

        $admin = Session::get('admin');
        if (empty($admin) || empty($admin['id'])) {
            return $this->unauthorized($request, '登录状态已失效，请重新登录');
        }

        // 2) 空闲超时检测
        $expire = (int) Config::get('freeadmin.admin.session_expire', 7200);
        if ($expire > 0 && !empty($admin['login_time']) && (time() - (int) $admin['login_time']) > $expire) {
            Session::delete('admin');
            return $this->unauthorized($request, '登录已超时，请重新登录');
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
                return $this->unauthorized($request, '当前 IP（' . $ip . '）不在允许登录范围内', 403);
            }
        }

        // 4) 锁屏拦截：仅允许解锁、退出、首页框架接口
        if ((int) Session::get('admin_lock', 0) === 1 && $sign !== 'admin/login/unlock' && $sign !== 'admin/login/logout') {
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
            return $this->unauthorized($request, $reason);
        }

        return $next($request);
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
     * @return Response
     */
    protected function unauthorized($request, string $msg, int $code = 401): Response
    {
        if ($this->isJsonWant($request)) {
            return json(['code' => $code, 'msg' => $msg, 'data' => ['login_url' => Config::get('freeadmin.admin.login_url')]])->code(401);
        }
        $loginUrl = (string) Config::get('freeadmin.admin.login_url');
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
