<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 云账号服务（OAuth 授权码 + PKCE / 密码直连 / Token 服务端存储）
// | 契约：freeadmin_service/docs/openapi.yaml、plugin-spec §4
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\cloud\Endpoint;
use think\facade\Session;

/**
 * 云账号服务
 * 1) 站点标识 site_id 首次使用自动生成并持久化（fa_config）；
 * 2) OAuth 授权码 + PKCE(S256) 为主方式，账号密码直连为备选；
 * 3) access_token / refresh_token 加密存于 fa_config，仅服务端持有；
 * 4) 所有市场接口请求由服务端携带 Bearer 代发。
 */
class PluginCloudService
{
    /**
     * 云服务地址（内置混淆端点，无配置项覆盖）
     * @return string
     */
    public static function serviceUrl(): string
    {
        return Endpoint::url();
    }

    /**
     * 站点标识（首次生成后持久化；与云侧授权绑定）
     * @return string
     */
    public static function siteId(): string
    {
        $key = (string) config('plugin.config_keys.site_id', 'plugin_site_id');
        $id  = trim((string) ConfigService::get($key, ''));
        if ($id === '') {
            $id = 'site_' . bin2hex(random_bytes(8));
            ConfigService::set($key, $id);
        }
        return $id;
    }

    /**
     * 站点域名（用于 OAuth redirect_uri 与下单绑定）
     * @return string
     */
    public static function siteDomain(): string
    {
        $key    = (string) config('plugin.config_keys.site_domain', 'plugin_site_domain');
        $domain = trim((string) ConfigService::get($key, ''));
        if ($domain !== '') {
            return $domain;
        }
        $domain = '';
        try {
            $domain = (string) request()->domain();
        } catch (\Throwable $e) {
            $domain = '';
        }
        if ($domain !== '') {
            ConfigService::set($key, $domain);
        }
        return $domain;
    }

    /**
     * OAuth 回调地址
     * @return string
     */
    public static function redirectUri(): string
    {
        return self::siteDomain() . (string) config('plugin.oauth.redirect_path', '/admin/plugin/oauth/callback');
    }

    /**
     * 是否已登录云账号
     * @return bool
     */
    public static function isLoggedIn(): bool
    {
        return self::accessToken() !== '';
    }

    /**
     * 当前可用 access_token（供下载等需要自定义请求头的场景）
     * @return string
     */
    public static function bearer(): string
    {
        return self::ensureToken();
    }

    /**
     * 当前云用户信息
     * @return array
     */
    public static function profile(): array
    {
        $key   = (string) config('plugin.config_keys.cloud_user', 'plugin_cloud_user');
        $value = ConfigService::get($key, []);
        if (is_array($value)) {
            return $value;
        }
        $data = json_decode((string) $value, true);
        return is_array($data) ? $data : [];
    }

    /**
     * 生成 OAuth 授权地址（state + PKCE S256）
     * @return string
     */
    public static function authorizeUrl(): string
    {
        $oauth    = (array) config('plugin.oauth', []);
        $state    = bin2hex(random_bytes(16));
        $verifier = self::randomString(64);
        Session::set((string) ($oauth['state_session'] ?? 'plugin_oauth_state'), $state);
        Session::set((string) ($oauth['verifier_session'] ?? 'plugin_oauth_verifier'), $verifier);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'response_type'         => 'code',
            'client_id'             => (string) ($oauth['client_id'] ?? 'freeadmin_plugin'),
            'redirect_uri'          => self::redirectUri(),
            'state'                 => $state,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
            'scope'                 => (string) ($oauth['scopes'] ?? ''),
            // 携带本地 site_id：云侧未登记时自动登记沿用该标识，避免市场 403
            'site_id'               => self::siteId(),
        ]);

        return self::serviceUrl() . '/oauth/authorize?' . $query;
    }

    /**
     * 处理 OAuth 回调
     * @param string $code
     * @param string $state
     * @return array 云用户信息
     */
    public static function handleOAuth(string $code, string $state): array
    {
        $oauth    = (array) config('plugin.oauth', []);
        $expected = (string) Session::get((string) ($oauth['state_session'] ?? 'plugin_oauth_state'), '');
        $verifier = (string) Session::get((string) ($oauth['verifier_session'] ?? 'plugin_oauth_verifier'), '');
        Session::delete((string) ($oauth['state_session'] ?? 'plugin_oauth_state'));
        Session::delete((string) ($oauth['verifier_session'] ?? 'plugin_oauth_verifier'));

        if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
            throw new ApiException(1, '授权状态校验失败，请重新发起云登录');
        }
        if ($code === '' || $verifier === '') {
            throw new ApiException(1, '授权码缺失，请重新发起云登录');
        }

        $data = self::httpJson('POST', '/oauth/token', [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'code_verifier' => $verifier,
            'redirect_uri'  => self::redirectUri(),
            'client_id'     => (string) ($oauth['client_id'] ?? 'freeadmin_plugin'),
        ]);
        self::saveToken($data);

        return self::syncProfile();
    }

    /**
     * 账号密码直连登录（备选方式）
     * @param string $username 云账号（邮箱/手机号）
     * @param string $password
     * @return array
     */
    public static function passwordLogin(string $username, string $password): array
    {
        $data = self::httpJson('POST', '/oauth/token', [
            'grant_type' => 'password',
            'username'   => $username,
            'password'   => $password,
            'client_id'  => (string) config('plugin.oauth.client_id', 'freeadmin_plugin'),
        ]);
        self::saveToken($data);

        return self::syncProfile();
    }

    /**
     * 刷新 Token
     * @return bool
     */
    public static function refresh(): bool
    {
        $keys    = (array) config('plugin.config_keys', []);
        $refresh = ConfigService::getSecret((string) ($keys['refresh_token'] ?? 'plugin_cloud_refresh_token'));
        if ($refresh === '') {
            return false;
        }
        try {
            $data = self::httpJson('POST', '/api/v1/auth/refresh', ['refresh_token' => $refresh]);
            self::saveToken($data);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 退出云登录（清除服务端 Token 与用户信息）
     * @return void
     */
    public static function logout(): void
    {
        $keys = (array) config('plugin.config_keys', []);
        ConfigService::set((string) ($keys['access_token'] ?? ''), '');
        ConfigService::set((string) ($keys['refresh_token'] ?? ''), '');
        ConfigService::set((string) ($keys['token_expires'] ?? ''), '0');
        ConfigService::set((string) ($keys['cloud_user'] ?? ''), '');
    }

    /**
     * 访问云服务接口（Bearer 代发，自动刷新）
     * @param string     $method
     * @param string     $path
     * @param array      $query
     * @param array|null $body
     * @return mixed data 部分
     */
    public static function request(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        $token = self::ensureToken();
        $url   = self::serviceUrl() . '/' . ltrim($path, '/');
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $response = self::http($method, $url, ['Authorization: Bearer ' . $token], $body);
        if ($response['status'] === 401) {
            // Token 失效：刷新后重试一次
            if (!self::refresh()) {
                self::logout();
                throw new ApiException(401, '云登录已失效，请重新登录');
            }
            $response = self::http($method, $url, ['Authorization: Bearer ' . self::ensureToken()], $body);
            if ($response['status'] === 401) {
                self::logout();
                throw new ApiException(401, '云登录已失效，请重新登录');
            }
        }

        return self::parseEnvelope($response);
    }

    /**
     * 原始 HTTP 请求（供市场下载使用）
     * @param string     $method
     * @param string     $url
     * @param array      $headers
     * @param array|null $body
     * @param bool       $follow
     * @return array{status:int,headers:array,body:string}
     */
    public static function http(string $method, string $url, array $headers = [], ?array $body = null, bool $follow = false): array
    {
        $cfg     = (array) config('plugin.http', []);
        $ch      = curl_init();
        $headers = array_merge([
            'Accept: application/json',
            'User-Agent: ' . (string) ($cfg['user_agent'] ?? 'FreeAdmin-Plugin-Client/1.0'),
        ], $headers);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => (int) ($cfg['connect'] ?? 10),
            CURLOPT_TIMEOUT        => (int) ($cfg['timeout'] ?? 15),
            CURLOPT_SSL_VERIFYPEER => Endpoint::verifySsl(),
            CURLOPT_SSL_VERIFYHOST => Endpoint::verifySsl() ? 2 : 0,
        ]);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$responseHeaders): int {
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $responseHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
            return strlen($line);
        });

        $bodyRaw = curl_exec($ch);
        $status  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error   = curl_error($ch);
        curl_close($ch);

        if ($bodyRaw === false) {
            throw new ApiException(1, '请求云服务失败：' . $error);
        }

        return [
            'status'  => $status,
            'headers' => $responseHeaders,
            'body'    => (string) $bodyRaw,
        ];
    }

    /**
     * JSON API 调用（无 Token，用于 OAuth 换 Token / 刷新）
     * @param string $method
     * @param string $path
     * @param array  $body
     * @return array
     */
    protected static function httpJson(string $method, string $path, array $body = []): array
    {
        $url = self::serviceUrl() . '/' . ltrim($path, '/');
        $response = self::http($method, $url, [], $method === 'GET' ? null : $body);
        $data = self::parseEnvelope($response);
        return is_array($data) ? $data : [];
    }

    /**
     * 解析 {code,msg,data} 信封
     * @param array $response
     * @return mixed
     */
    protected static function parseEnvelope(array $response): mixed
    {
        $payload = json_decode($response['body'], true);
        if (!is_array($payload)) {
            throw new ApiException(1, '云服务响应异常（HTTP ' . $response['status'] . '）');
        }
        $code = (int) ($payload['code'] ?? -1);
        if ($code !== 0) {
            throw new ApiException($code === 0 ? 1 : $code, (string) ($payload['msg'] ?? '云服务请求失败'));
        }
        return $payload['data'] ?? [];
    }

    /**
     * 拉取并缓存云用户信息
     * @return array
     */
    public static function syncProfile(): array
    {
        $profile = self::request('GET', '/api/v1/user/profile');
        $profile = is_array($profile) ? $profile : [];
        $key = (string) config('plugin.config_keys.cloud_user', 'plugin_cloud_user');
        ConfigService::set($key, $profile);
        return $profile;
    }

    /**
     * 保存 Token（access/refresh 加密存储；到期时间提前 60 秒）
     * @param array $data TokenResponse
     * @return void
     */
    protected static function saveToken(array $data): void
    {
        $keys = (array) config('plugin.config_keys', []);
        $access = (string) ($data['access_token'] ?? '');
        if ($access === '') {
            throw new ApiException(1, '云服务未返回 access_token');
        }
        $refresh = (string) ($data['refresh_token'] ?? '');
        ConfigService::set((string) ($keys['access_token'] ?? 'plugin_cloud_access_token'), $access, true);
        if ($refresh !== '') {
            ConfigService::set((string) ($keys['refresh_token'] ?? 'plugin_cloud_refresh_token'), $refresh, true);
        }
        $expires = (int) ($data['expires_in'] ?? 0);
        ConfigService::set(
            (string) ($keys['token_expires'] ?? 'plugin_cloud_token_expires'),
            $expires > 0 ? time() + $expires - 60 : 0
        );

        // 同步云侧站点标识：以云端记录为准，保证市场/授权接口校验一致
        $siteId = trim((string) ($data['site_id'] ?? ''));
        if ($siteId !== '' && preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $siteId) === 1) {
            ConfigService::set((string) ($keys['site_id'] ?? 'plugin_site_id'), $siteId);
        }
    }

    /**
     * 读取 access_token
     * @return string
     */
    protected static function accessToken(): string
    {
        $keys = (array) config('plugin.config_keys', []);
        return (string) ConfigService::getSecret((string) ($keys['access_token'] ?? 'plugin_cloud_access_token'));
    }

    /**
     * 确保 Token 可用（临近过期自动刷新）
     * @return string
     */
    protected static function ensureToken(): string
    {
        $token = self::accessToken();
        if ($token === '') {
            throw new ApiException(401, '请先登录云账号');
        }
        $keys    = (array) config('plugin.config_keys', []);
        $expires = (int) ConfigService::get((string) ($keys['token_expires'] ?? 'plugin_cloud_token_expires'), 0);
        if ($expires > 0 && $expires <= time()) {
            self::refresh();
            $token = self::accessToken();
            if ($token === '') {
                throw new ApiException(401, '云登录已失效，请重新登录');
            }
        }
        return $token;
    }

    /**
     * 随机字符串（PKCE code_verifier 等）
     * @param int $length
     * @return string
     */
    protected static function randomString(int $length): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-._~';
        $max   = strlen($chars) - 1;
        $out   = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }
}
