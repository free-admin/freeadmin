<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点校验中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\exception\ApiException;
use app\common\library\Node;
use app\common\service\AppAuthService;
use app\common\service\AppProfile;
use app\common\service\NodeService;
use Closure;
use think\facade\Config;
use think\facade\Log;
use think\facade\Session;
use think\Response;

/**
 * 权限校验
 * 流程：
 * 1) 取当前 app/controller/action 组装 sign（全小写）
 * 2) 命中白名单（freeadmin.permission.allow）直接放行
 * 3) 未登录 → 401（AJAX 返回 JSON，页面跳转登录）
 * 4) 超级管理员直接放行
 * 5) sign 不在 fa_auth_node 中 → 视为无需鉴权，放行并记录提示日志
 * 6) sign 存在 → 校验管理员角色节点并集，未包含返回 403
 * 校验结果按 admin_id + sign 缓存（freeadmin.permission.cache_expire 秒），
 * 角色/节点变更时由服务层清除缓存。
 */
class Permission
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $sign  = Node::current($request);
        $admin = Session::get('admin');

        // 1) 白名单放行
        if (Node::inAllow($sign, (array) Config::get('freeadmin.permission.allow', []))) {
            return $next($request);
        }

        // 各应用独立登录入口（{app}/login/{action}）无需登录态与节点校验
        if (Node::isLoginEntry($sign)) {
            return $next($request);
        }

        // 2) 无登录态（正常情况下已被 AdminAuth 拦截，此处兜底）
        if (empty($admin['id'])) {
            throw new ApiException(401, '请先登录');
        }

        $adminId = (int) $admin['id'];
        $app     = explode('/', strtolower($sign))[0] ?: 'admin';
        $sessionApp = (string) ($admin['app'] ?? '');

        // 独立权限应用的会话只能访问本应用（双保险：AdminAuth 已拦截，这里兜底）
        if (!AppProfile::independent($app) && $sessionApp !== '') {
            throw new ApiException(401, '当前登录属于其他应用，请重新登录');
        }

        // 独立权限应用：会话必须属于本应用，节点权限查应用自己的角色表
        if (AppProfile::independent($app)) {
            if ($sessionApp !== $app) {
                throw new ApiException(401, '请先登录本应用');
            }
            if ((int) ($admin['is_super'] ?? 0) === 1) {
                return $next($request);
            }
            if (!NodeService::exists($sign)) {
                if (Config::get('freeadmin.permission.log_unknown_node', true)) {
                    Log::info('[freeadmin] 未注册节点放行：' . $sign);
                }
                return $next($request);
            }
            $cacheKey = 'fa_appauth_' . $app . '_' . $adminId . '_' . md5($sign);
            $expire   = (int) Config::get('freeadmin.permission.cache_expire', 300);
            $cached   = cache($cacheKey);
            if ($cached !== null) {
                if ((int) $cached === 1) {
                    return $next($request);
                }
                throw new ApiException(403, '无操作权限，请联系管理员分配节点：' . $sign);
            }
            $allow = AppAuthService::hasNode($app, $adminId, $sign);
            cache($cacheKey, $allow ? 1 : 0, $expire);
            if (!$allow) {
                throw new ApiException(403, '无操作权限，请联系管理员分配节点：' . $sign);
            }
            return $next($request);
        }

        // 3) 超级管理员放行
        if ((int) ($admin['is_super'] ?? 0) === 1) {
            return $next($request);
        }

        // 4) 节点未注册：视为公开方法（未加 #[AuthNode] 注解的方法），放行
        if (!NodeService::exists($sign)) {
            if (Config::get('freeadmin.permission.log_unknown_node', true)) {
                // 仅写文件日志，提示开发者该节点尚未扫描入库
                Log::info('[freeadmin] 未注册节点放行：' . $sign);
            }
            return $next($request);
        }

        // 5) 缓存命中直接返回
        $cacheKey = 'fa_auth_' . $adminId . '_' . md5($sign);
        $expire   = (int) Config::get('freeadmin.permission.cache_expire', 300);
        $cached   = cache($cacheKey);
        if ($cached !== null) {
            if ((int) $cached === 1) {
                return $next($request);
            }
            throw new ApiException(403, '无操作权限，请联系管理员分配节点：' . $sign);
        }

        $allow = NodeService::adminHasNode($adminId, $sign);
        cache($cacheKey, $allow ? 1 : 0, $expire);

        if (!$allow) {
            throw new ApiException(403, '无操作权限，请联系管理员分配节点：' . $sign);
        }

        return $next($request);
    }
}
