<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API Token 签发与校验（委托 ApiService，保持独立入口便于扩展）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\token;

use app\common\exception\ApiException;
use app\common\service\ApiService;

/**
 * Token 工具
 * 职责：
 * 1) 签发：客户端校验通过后生成 access_token / refresh_token
 * 2) 校验：解析 Authorization: Bearer xxx，返回 token 记录
 * 3) 刷新 / 注销
 * 数据存储于 fa_api_token，实际读写由 ApiService 完成（避免两处实现）
 */
class ApiToken
{
    /**
     * 签发令牌
     * @param string $clientId 客户端标识
     * @param int    $adminId  绑定的管理员 ID（0 表示纯客户端令牌）
     * @return array{access_token:string,refresh_token:string,expires_in:int,token_type:string}
     */
    public static function issue(string $clientId, int $adminId = 0): array
    {
        if ($clientId === '') {
            throw new ApiException(400, 'client_id 不能为空');
        }
        return ApiService::issueToken($clientId, $adminId);
    }

    /**
     * 从请求头取 Bearer 令牌
     * @param \think\Request $request
     * @return string
     */
    public static function fromRequest(object $request): string
    {
        $auth = (string) $request->header('Authorization', '');
        if ($auth === '') {
            return '';
        }
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $match) === 1) {
            return trim($match[1]);
        }
        // 兼容部分客户端直接把 token 放在 header token
        return trim((string) $request->header('token', ''));
    }

    /**
     * 校验令牌，失败抛 ApiException
     * @param string $token
     * @return array fa_api_token 行数据
     */
    public static function verify(string $token): array
    {
        if ($token === '') {
            throw new ApiException(401, '缺少访问令牌');
        }
        return ApiService::parseToken($token);
    }

    /**
     * 刷新令牌（旧 access_token 立即失效）
     * @param string $clientId
     * @param string $refreshToken
     * @return array
     */
    public static function refresh(string $clientId, string $refreshToken): array
    {
        return ApiService::refreshToken($clientId, $refreshToken);
    }

    /**
     * 注销令牌
     * @param string $token
     * @return bool
     */
    public static function revoke(string $token): bool
    {
        return $token === '' ? false : ApiService::revokeToken($token);
    }

    /**
     * 临期自动续期，返回当前应继续使用的 token
     * @param string $token
     * @param array  $payload
     * @return string
     */
    public static function renew(string $token, array $payload): string
    {
        return ApiService::renewIfNearExpire($token, $payload);
    }

    /**
     * 清理过期令牌
     * @return int
     */
    public static function clearExpired(): int
    {
        return ApiService::clearExpiredToken();
    }
}
