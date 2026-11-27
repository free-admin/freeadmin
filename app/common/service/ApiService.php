<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 服务（令牌签发 / 校验 / 接口日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Admin;
use app\common\model\ApiLog;
use app\common\model\ApiToken;
use think\facade\Cache;
use think\facade\Config;

/**
 * 接口服务
 * 客户端凭证来源：config/freeadmin.php api.clients + 数据库配置 api_clients（JSON）
 * 令牌：随机 64 位字符串，存 fa_api_token，服务端校验有效期与状态
 */
class ApiService
{
    /** 接口日志缓冲 */
    protected static array $buffer = [];

    /**
     * 全部已配置客户端
     * 数据库配置优先级高于文件配置，便于后台不改代码增加联调客户端
     * @return array<int,array{client_id:string,client_secret:string,remark:string}>
     */
    public static function clients(): array
    {
        $list = [];
        foreach ((array) Config::get('freeadmin.api.clients', []) as $item) {
            if (!is_array($item) || empty($item['client_id'])) {
                continue;
            }
            $list[(string) $item['client_id']] = [
                'client_id'     => (string) $item['client_id'],
                'client_secret' => (string) ($item['client_secret'] ?? ''),
                'remark'        => (string) ($item['remark'] ?? ''),
            ];
        }

        // fa_config 中的 api_clients：[{"client_id":"","client_secret":"","remark":""}]
        $extra = fa_json_decode((string) ConfigService::get('api_clients', ''));
        foreach ($extra as $item) {
            if (!is_array($item) || empty($item['client_id'])) {
                continue;
            }
            $list[(string) $item['client_id']] = [
                'client_id'     => (string) $item['client_id'],
                'client_secret' => (string) ($item['client_secret'] ?? ''),
                'remark'        => (string) ($item['remark'] ?? ''),
            ];
        }

        return array_values($list);
    }

    /**
     * 客户端是否存在
     * @param string $clientId
     * @return bool
     */
    public static function clientExists(string $clientId): bool
    {
        if ($clientId === '') {
            return false;
        }
        foreach (self::clients() as $client) {
            if (hash_equals($client['client_id'], $clientId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 校验客户端凭证
     * @param string $clientId
     * @param string $clientSecret
     * @return bool
     */
    public static function checkClient(string $clientId, string $clientSecret): bool
    {
        foreach (self::clients() as $client) {
            if (hash_equals($client['client_id'], $clientId)) {
                return $clientSecret !== '' && hash_equals($client['client_secret'], $clientSecret);
            }
        }
        return false;
    }

    /**
     * 签发令牌（同一客户端重复签发会使旧令牌失效，保证一份有效凭证）
     * @param string $clientId
     * @param int    $adminId 绑定的管理员 ID，0 表示纯客户端凭证
     * @return array{access_token:string,refresh_token:string,expires_in:int,token_type:string}
     */
    public static function issueToken(string $clientId, int $adminId = 0): array
    {
        $expire        = (int) Config::get('freeadmin.api.token_expire', 7200);
        $refreshExpire = (int) Config::get('freeadmin.api.refresh_expire', 604800);

        // 使该客户端历史令牌失效
        ApiToken::invalidateByClient($clientId);

        $token        = self::randomToken();
        $refreshToken = self::randomToken();
        $now          = time();

        ApiToken::create([
            'client_id'            => $clientId,
            'token'                => $token,
            'refresh_token'        => $refreshToken,
            'admin_id'             => $adminId,
            'expire_time'          => $now + $expire,
            'refresh_expire_time'  => $now + $refreshExpire,
            'status'               => 1,
            'ip'                   => fa_ip(),
            'create_time'          => $now,
        ]);

        return [
            'access_token'  => $token,
            'refresh_token' => $refreshToken,
            'expires_in'    => $expire,
            'token_type'    => 'Bearer',
        ];
    }

    /**
     * 解析并校验令牌，失败抛 401
     * @param string $token
     * @return array 令牌记录数组
     */
    public static function parseToken(string $token): array
    {
        $row = ApiToken::findValid($token);
        if ($row === null) {
            throw new ApiException(401, '访问令牌无效或已过期');
        }
        // 绑定 IP 校验（默认关闭，开启后 IP 变化即失效）
        if ((bool) Config::get('freeadmin.api.bind_ip', false)) {
            $bindIp = (string) $row['ip'];
            if ($bindIp !== '' && $bindIp !== fa_ip()) {
                throw new ApiException(401, '访问令牌与来源 IP 不匹配');
            }
        }
        return $row->toArray();
    }

    /**
     * 用 refresh_token 换取新令牌
     * @param string $clientId
     * @param string $refreshToken
     * @return array
     */
    public static function refreshToken(string $clientId, string $refreshToken): array
    {
        $row = ApiToken::findByRefresh($refreshToken);
        if ($row === null || (string) $row['client_id'] !== $clientId) {
            throw new ApiException(401, 'refresh_token 无效或已过期');
        }
        return self::issueToken($clientId, (int) $row['admin_id']);
    }

    /**
     * 使令牌失效（退出登录）
     * @param string $token
     * @return bool
     */
    public static function revokeToken(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        return ApiToken::where('token', '=', $token)->update(['status' => 0]) > 0;
    }

    /**
     * 令牌关联的管理员是否仍然可用（启用且未软删）
     * @param int $adminId
     * @return bool
     */
    public static function adminAlive(int $adminId): bool
    {
        if ($adminId <= 0) {
            return true;
        }
        $admin = Admin::find($adminId);
        return $admin !== null && (int) $admin['status'] === 1;
    }

    /**
     * 临近过期自动续期：剩余有效期不足 1/10 时签发新令牌并通过响应头下发
     * @param string $token
     * @param array  $payload
     * @return string 新令牌，空串表示无需续期
     */
    public static function renewIfNearExpire(string $token, array $payload): string
    {
        $expire = (int) Config::get('freeadmin.api.token_expire', 7200);
        $left   = (int) ($payload['expire_time'] ?? 0) - time();
        if ($left > 0 && $left <= (int) max(60, $expire / 10)) {
            $row = ApiToken::where('token', '=', $token)->find();
            if ($row !== null) {
                // 直接延长当前令牌有效期，避免使正在并发使用的请求失效
                $row->save(['expire_time' => time() + $expire]);
                return $token;
            }
        }
        return '';
    }

    /**
     * 压入一条接口日志
     * @param array $data
     * @return void
     */
    public static function push(array $data): void
    {
        self::$buffer[] = $data;
    }

    /**
     * 批量写入接口日志
     * @return int
     */
    public static function flush(): int
    {
        if (self::$buffer === []) {
            return 0;
        }
        if (!Config::get('freeadmin.api.log_enable', true)) {
            self::$buffer = [];
            return 0;
        }
        $rows = self::$buffer;
        self::$buffer = [];

        $count = 0;
        foreach ($rows as $row) {
            try {
                $params = json_encode($row['params'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($params) && mb_strlen($params) > 8000) {
                    $params = mb_substr($params, 0, 8000) . '...';
                }
                ApiLog::create([
                    'client_id'   => mb_substr((string) ($row['client_id'] ?? ''), 0, 64),
                    'api'         => mb_substr((string) ($row['api'] ?? ''), 0, 255),
                    'method'      => (string) ($row['method'] ?? 'GET'),
                    'params'      => (string) $params,
                    'ip'          => mb_substr((string) ($row['ip'] ?? ''), 0, 64),
                    'code'        => (int) ($row['code'] ?? 0),
                    'msg'         => mb_substr((string) ($row['msg'] ?? ''), 0, 255),
                    'is_encrypt'  => (int) ($row['is_encrypt'] ?? 0),
                    'duration'    => (int) ($row['duration'] ?? 0),
                    'create_time' => (int) ($row['create_time'] ?? time()),
                ]);
                $count++;
            } catch (\Throwable $e) {
                try {
                    \think\facade\Log::error('[freeadmin] api log write failed: ' . $e->getMessage());
                } catch (\Throwable $ignore) {
                }
            }
        }
        return $count;
    }

    /**
     * 清理过期令牌（安装命令与后台维护按钮调用）
     * @return int
     */
    public static function clearExpiredToken(): int
    {
        return ApiToken::where('expire_time', '<', time())->delete(true);
    }

    /**
     * nonce 去重（统一委托给签名实现，保证与 ApiCrypt 使用同一缓存键）
     * @param string $nonce
     * @return bool true 表示该 nonce 首次出现
     */
    public static function checkNonce(string $nonce): bool
    {
        $window = (int) Config::get('freeadmin.api.sign_expire', 300);
        return \app\common\library\crypt\Sign::checkNonce($nonce, $window);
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