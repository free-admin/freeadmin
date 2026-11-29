<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户令牌服务（签发 / 校验 / 刷新 / 续期）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\User;
use app\common\model\UserToken;
use think\facade\Config;

/**
 * 客户端用户令牌服务
 * 令牌：随机 64 位字符串，存 fa_user_token
 * 规则：
 * 1) 同一用户同一登录端仅保留一份有效令牌（重新登录使旧令牌失效）
 * 2) 有效期沿用 freeadmin.api.token_expire / refresh_expire
 * 3) 校验时同时检查用户状态（禁用即失效）
 */
class UserTokenService
{
    /**
     * 签发令牌
     * @param int    $userId   客户端用户ID
     * @param string $platform 登录端 h5/mp/mini/app/pc
     * @return array{access_token:string,refresh_token:string,expires_in:int,token_type:string,platform:string}
     */
    public static function issue(int $userId, string $platform = 'h5'): array
    {
        if ($userId <= 0) {
            throw new ApiException(400, '用户ID不能为空');
        }
        $expire        = (int) Config::get('freeadmin.api.token_expire', 7200);
        $refreshExpire = (int) Config::get('freeadmin.api.refresh_expire', 604800);

        // 单端登录：使该用户该登录端历史令牌失效
        UserToken::invalidateByUser($userId, $platform);

        $token        = self::randomToken();
        $refreshToken = self::randomToken();
        $now          = time();

        UserToken::create([
            'user_id'             => $userId,
            'token'               => $token,
            'refresh_token'       => $refreshToken,
            'platform'            => $platform,
            'expire_time'         => $now + $expire,
            'refresh_expire_time' => $now + $refreshExpire,
            'status'              => 1,
            'ip'                  => fa_ip(),
        ]);

        return [
            'access_token'  => $token,
            'refresh_token' => $refreshToken,
            'expires_in'    => $expire,
            'token_type'    => 'Bearer',
            'platform'      => $platform,
        ];
    }

    /**
     * 解析并校验令牌，失败抛 401
     * @param string $token
     * @return array 令牌记录 + user 行
     */
    public static function parseToken(string $token): array
    {
        $row = UserToken::findValid($token);
        if ($row === null) {
            throw new ApiException(401, '访问令牌无效或已过期');
        }

        // 绑定 IP 校验（与接口配置共用开关，默认关闭）
        if ((bool) Config::get('freeadmin.api.bind_ip', false)) {
            $bindIp = (string) $row['ip'];
            if ($bindIp !== '' && $bindIp !== fa_ip()) {
                throw new ApiException(401, '访问令牌与来源 IP 不匹配');
            }
        }

        $user = User::find((int) $row['user_id']);
        if ($user === null || (int) $user['status'] !== 1) {
            throw new ApiException(401, '令牌关联的账号已失效，请重新登录');
        }

        $data         = $row->toArray();
        $data['user'] = $user->toArray();
        return $data;
    }

    /**
     * 用 refresh_token 换取新令牌（旧令牌立即失效）
     * @param string $refreshToken
     * @param string $platform 为空时沿用原登录端
     * @return array
     */
    public static function refresh(string $refreshToken, string $platform = ''): array
    {
        $row = UserToken::findByRefresh($refreshToken);
        if ($row === null) {
            throw new ApiException(401, 'refresh_token 无效或已过期');
        }
        return self::issue((int) $row['user_id'], $platform !== '' ? $platform : (string) $row['platform']);
    }

    /**
     * 注销令牌（退出登录）
     * @param string $token
     * @return bool
     */
    public static function revoke(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        return UserToken::where('token', '=', $token)->update(['status' => 0]) > 0;
    }

    /**
     * 临近过期自动续期：剩余有效期不足 1/10 时延长当前令牌
     * @param string $token
     * @param array  $payload
     * @return string 需要下发的令牌，空串表示无需续期
     */
    public static function renewIfNearExpire(string $token, array $payload): string
    {
        $expire = (int) Config::get('freeadmin.api.token_expire', 7200);
        $left   = (int) ($payload['expire_time'] ?? 0) - time();
        if ($left > 0 && $left <= (int) max(60, $expire / 10)) {
            $row = UserToken::where('token', '=', $token)->find();
            if ($row !== null) {
                // 直接延长当前令牌，避免并发请求瞬间失效
                $row->save(['expire_time' => time() + $expire]);
                return $token;
            }
        }
        return '';
    }

    /**
     * 清理过期令牌（维护任务调用）
     * @return int
     */
    public static function clearExpired(): int
    {
        return UserToken::where('expire_time', '<', time())->delete();
    }

    /**
     * 生成 64 位随机令牌串
     * @return string
     */
    protected static function randomToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}