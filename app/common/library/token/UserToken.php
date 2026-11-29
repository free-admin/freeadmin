<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户 Token 工具（委托 UserTokenService）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\token;

use app\common\service\UserTokenService;

/**
 * 客户端用户令牌工具
 * 职责：签发 / 校验 / 刷新 / 注销，实际读写由 UserTokenService 完成
 */
class UserToken
{
    /**
     * 签发令牌
     * @param int    $userId
     * @param string $platform
     * @return array
     */
    public static function issue(int $userId, string $platform = 'h5'): array
    {
        return UserTokenService::issue($userId, $platform);
    }

    /**
     * 从请求头取 Bearer 令牌
     * @param object $request
     * @return string
     */
    public static function fromRequest(object $request): string
    {
        $auth = (string) $request->header('Authorization', '');
        if ($auth === '') {
            return (string) $request->param('access_token', '');
        }
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $match) === 1) {
            return trim($match[1]);
        }
        return trim($auth);
    }

    /**
     * 校验令牌，失败抛 ApiException
     * @param string $token
     * @return array
     */
    public static function verify(string $token): array
    {
        return UserTokenService::parseToken($token);
    }

    /**
     * 刷新令牌
     * @param string $refreshToken
     * @param string $platform
     * @return array
     */
    public static function refresh(string $refreshToken, string $platform = ''): array
    {
        return UserTokenService::refresh($refreshToken, $platform);
    }

    /**
     * 注销令牌
     * @param string $token
     * @return bool
     */
    public static function revoke(string $token): bool
    {
        return UserTokenService::revoke($token);
    }
}