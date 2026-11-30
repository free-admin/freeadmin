<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API Token 鉴权中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\exception\ApiException;
use app\common\library\Node;
use app\common\service\ApiService;
use app\common\service\UserTokenService;
use Closure;
use think\facade\Config;
use think\Response;

/**
 * API Token 校验
 * 顺序：CrossDomain → ApiCrypt → ApiAuth
 *
 * 规则：
 * 1) 白名单接口（auth/login、auth/refresh、doc/*）跳过校验
 * 2) 请求头 Authorization: Bearer {token}，缺失返回 401
 * 3) 校验 status / expire_time / 绑定 IP；解析结果写入 request->apiToken
 * 4) 已绑定管理员的 Token，会二次校验管理员状态（禁用即失效）
 * 5) Token 临近过期（剩余不足 1/10 有效期）时通过响应头 X-Renew-Token 下发新令牌
 */
class ApiAuth
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $loc     = Node::locate($request);
        // 多级目录控制器（如 v2/User.php）统一转成 v2/user，与白名单书写习惯一致
        $sign    = str_replace('.', '/', $loc['controller']) . '/' . $loc['action'];
        $white   = array_map('strtolower', (array) Config::get('freeadmin.api.auth_whitelist', []));

        // 1) 免鉴权白名单
        if (Node::inAllow($sign, $white)) {
            return $next($request);
        }

        $token = $this->getToken($request);
        if ($token === '') {
            throw new ApiException(401, '缺少访问令牌，请在请求头携带 Authorization: Bearer {token}');
        }

        // 2) 解析令牌：先管理员令牌（fa_api_token），再客户端会员令牌（fa_user_token）
        try {
            $payload = ApiService::parseToken($token);
            $payload['auth_type'] = 'admin';
        } catch (ApiException $e) {
            $payload = UserTokenService::parseToken($token);
            $payload['auth_type'] = 'user';
        }

        // 3) 写入请求上下文，供控制器与日志使用
        $request->apiToken = $payload;
        $request->apiUser  = [
            'admin_id'  => (int) ($payload['admin_id'] ?? 0),
            'user_id'   => (int) ($payload['user_id'] ?? 0),
            'client_id' => (string) ($payload['client_id'] ?? ''),
            'type'      => (string) ($payload['auth_type'] ?? ''),
        ];

        // 4) 绑定了管理员身份的 Token，复核管理员状态（会员状态已由 UserTokenService 校验）
        $adminId = (int) ($payload['admin_id'] ?? 0);
        if ($adminId > 0 && !ApiService::adminAlive($adminId)) {
            throw new ApiException(401, '令牌关联的账号已失效，请重新获取');
        }

        /** @var Response $response */
        $response = $next($request);

        // 5) 临近过期自动续期（响应头下发新 token，客户端可无缝替换）
        $renew = ($payload['auth_type'] ?? '') === 'user'
            ? UserTokenService::renewIfNearExpire($token, $payload)
            : ApiService::renewIfNearExpire($token, $payload);
        if ($renew !== '') {
            $response = $response->header(['X-Renew-Token' => $renew]);
        }

        return $response;
    }

    /**
     * 提取请求头中的令牌
     * @param \think\Request $request
     * @return string
     */
    protected function getToken($request): string
    {
        $auth = (string) $request->header('authorization', '');
        if ($auth === '') {
            // 兼容部分客户端无法设置头部时的参数传递
            return (string) $request->param('access_token', '');
        }
        if (stripos($auth, 'bearer ') === 0) {
            return trim(substr($auth, 7));
        }
        return trim($auth);
    }
}
