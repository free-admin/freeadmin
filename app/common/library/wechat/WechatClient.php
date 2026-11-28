<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信接口 HTTP 客户端（原生 curl，不依赖第三方 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

use think\facade\Cache;
use think\facade\Log;

/**
 * 微信接口客户端
 * 职责：
 * 1) access_token 获取与缓存（stable_token 优先，回退 cgi-bin/token）
 * 2) GET / POST JSON / POST 文件 / 原始响应 统一封装
 * 3) 微信 errcode 非 0 时抛出 WechatException
 */
class WechatClient
{
    /** 接口域名 */
    public const BASE_URL = 'https://api.weixin.qq.com';

    /** AppID */
    protected string $appid;

    /** AppSecret（明文） */
    protected string $secret;

    /** 请求超时（秒） */
    protected int $timeout;

    /**
     * @param string $appid
     * @param string $secret 明文 AppSecret
     * @param int    $timeout
     */
    public function __construct(string $appid, string $secret, int $timeout = 10)
    {
        $this->appid   = $appid;
        $this->secret  = $secret;
        $this->timeout = $timeout;
    }

    /**
     * AppID
     * @return string
     */
    public function appid(): string
    {
        return $this->appid;
    }

    /**
     * AppSecret（明文，仅供 OAuth/jscode2session 等拼接使用）
     * @return string
     */
    public function secret(): string
    {
        return $this->secret;
    }

    /**
     * 获取 access_token（缓存优先）
     * @param bool $force 强制刷新
     * @return string
     */
    public function accessToken(bool $force = false): string
    {
        $cacheKey = 'fa_wechat_token_' . md5($this->appid);
        if (!$force) {
            $cached = (string) Cache::get($cacheKey, '');
            if ($cached !== '') {
                return $cached;
            }
        }

        // 稳定版接口（官方推荐，普通 token 与稳定 token 互不影响）
        $result = $this->postAbsolute('/cgi-bin/stable_token', [
            'grant_type'    => 'client_credential',
            'appid'         => $this->appid,
            'secret'        => $this->secret,
            'force_refresh' => $force,
        ]);
        if (empty($result['access_token'])) {
            // 回退普通接口（部分老账号不支持 stable_token）
            $result = $this->getAbsolute('/cgi-bin/token', [
                'grant_type' => 'client_credential',
                'appid'      => $this->appid,
                'secret'     => $this->secret,
            ]);
        }
        $token = (string) ($result['access_token'] ?? '');
        if ($token === '') {
            throw WechatException::fromApi($result);
        }
        $expires = (int) ($result['expires_in'] ?? 7200);
        Cache::set($cacheKey, $token, max(60, $expires - 300));
        return $token;
    }

    /**
     * 清除本地缓存的 access_token
     * @return void
     */
    public function clearAccessToken(): void
    {
        Cache::delete('fa_wechat_token_' . md5($this->appid));
    }

    /**
     * JS-SDK ticket（缓存优先）
     * @param bool $force
     * @return string
     */
    public function jssdkTicket(bool $force = false): string
    {
        $cacheKey = 'fa_wechat_ticket_' . md5($this->appid);
        if (!$force) {
            $cached = (string) Cache::get($cacheKey, '');
            if ($cached !== '') {
                return $cached;
            }
        }
        $result = $this->get('/cgi-bin/ticket/getticket', ['type' => 'jsapi']);
        $ticket = (string) ($result['ticket'] ?? '');
        if ($ticket === '') {
            throw WechatException::fromApi($result);
        }
        Cache::set($cacheKey, $ticket, max(60, (int) ($result['expires_in'] ?? 7200) - 300));
        return $ticket;
    }

    // ------------------------------------------------------------------
    // 带 access_token 的请求
    // ------------------------------------------------------------------

    /**
     * GET 请求（自动追加 access_token）
     * @param string $path  以 / 开头
     * @param array  $query
     * @param bool   $retry  token 失效时是否自动重试一次
     * @return array
     */
    public function get(string $path, array $query = [], bool $retry = true): array
    {
        $query['access_token'] = $this->accessToken();
        $result = $this->getAbsolute($path, $query);
        if ($retry && $this->isTokenInvalid($result)) {
            $this->clearAccessToken();
            $query['access_token'] = $this->accessToken(true);
            $result = $this->getAbsolute($path, $query);
        }
        $this->assertOk($result);
        return $result;
    }

    /**
     * POST JSON 请求（自动追加 access_token）
     * @param string       $path
     * @param array|string $data
     * @param array        $query
     * @param bool         $retry
     * @return array
     */
    public function post(string $path, array|string $data = [], array $query = [], bool $retry = true): array
    {
        $query['access_token'] = $this->accessToken();
        $result = $this->postAbsolute($path, $data, $query);
        if ($retry && $this->isTokenInvalid($result)) {
            $this->clearAccessToken();
            $query['access_token'] = $this->accessToken(true);
            $result = $this->postAbsolute($path, $data, $query);
        }
        $this->assertOk($result);
        return $result;
    }

    /**
     * POST 原始响应（素材下载 / 小程序码等二进制接口）
     * @param string       $path
     * @param array|string $data
     * @param array        $query
     * @return string 二进制内容或 JSON 错误体
     */
    public function postRaw(string $path, array|string $data = [], array $query = []): string
    {
        $query['access_token'] = $this->accessToken();
        $url = self::BASE_URL . $path . '?' . http_build_query($query);
        return $this->request('POST', $url, is_array($data) ? (string) json_encode($data, JSON_UNESCAPED_UNICODE) : $data, 'json');
    }

    /**
     * GET 原始响应（临时素材下载）
     * @param string $path
     * @param array  $query
     * @return string
     */
    public function getRaw(string $path, array $query = []): string
    {
        $query['access_token'] = $this->accessToken();
        $url = self::BASE_URL . $path . '?' . http_build_query($query);
        return $this->request('GET', $url);
    }

    /**
     * POST 文件（multipart/form-data，临时素材上传）
     * @param string $path
     * @param string $filePath 本地文件绝对路径
     * @param string $type     image/voice/video/thumb
     * @return array
     */
    public function postFile(string $path, string $filePath, string $type): array
    {
        $url = self::BASE_URL . $path . '?' . http_build_query([
            'access_token' => $this->accessToken(),
            'type'         => $type,
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['media' => new \CURLFile($filePath)],
            CURLOPT_TIMEOUT        => max(30, $this->timeout * 3),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new WechatException('微信接口请求失败：' . $err);
        }
        $result = json_decode((string) $body, true);
        if (!is_array($result)) {
            throw new WechatException('微信接口返回格式异常');
        }
        $this->assertOk($result);
        return $result;
    }

    // ------------------------------------------------------------------
    // 绝对地址请求（OAuth / jscode2session 等不带 access_token 的接口）
    // ------------------------------------------------------------------

    /**
     * GET 绝对路径（不追加 access_token）
     * @param string $path
     * @param array  $query
     * @return array
     */
    public function getAbsolute(string $path, array $query = []): array
    {
        $url = (str_starts_with($path, 'http') ? $path : self::BASE_URL . $path) . '?' . http_build_query($query);
        $body = $this->request('GET', $url);
        $result = json_decode($body, true);
        if (!is_array($result)) {
            throw new WechatException('微信接口返回格式异常：' . mb_substr($body, 0, 200));
        }
        return $result;
    }

    /**
     * POST JSON 绝对路径（不追加 access_token）
     * @param string       $path
     * @param array|string $data
     * @return array
     */
    public function postAbsolute(string $path, array|string $data = []): array
    {
        $url  = str_starts_with($path, 'http') ? $path : self::BASE_URL . $path;
        $body = $this->request('POST', $url, is_array($data) ? (string) json_encode($data, JSON_UNESCAPED_UNICODE) : $data, 'json');
        $result = json_decode($body, true);
        if (!is_array($result)) {
            throw new WechatException('微信接口返回格式异常：' . mb_substr($body, 0, 200));
        }
        return $result;
    }

    // ------------------------------------------------------------------
    // 底层
    // ------------------------------------------------------------------

    /**
     * 发送 HTTP 请求
     * @param string      $method
     * @param string      $url
     * @param string|null $body
     * @param string      $bodyType json|form
     * @return string
     */
    protected function request(string $method, string $url, ?string $body = null, string $bodyType = 'json'): string
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            if ($body !== null) {
                $options[CURLOPT_POSTFIELDS] = $body;
                $options[CURLOPT_HTTPHEADER] = $bodyType === 'json'
                    ? ['Content-Type: application/json; charset=utf-8']
                    : ['Content-Type: application/x-www-form-urlencoded'];
            }
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $err      = curl_error($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new WechatException('微信接口请求失败：' . $err);
        }
        if ($status >= 500) {
            throw new WechatException('微信接口服务异常（HTTP ' . $status . '）');
        }
        return (string) $response;
    }

    /**
     * 判断是否为 access_token 失效类错误
     * @param array $result
     * @return bool
     */
    protected function isTokenInvalid(array $result): bool
    {
        $code = (int) ($result['errcode'] ?? 0);
        return in_array($code, [40001, 40014, 42001, 42007, 42009], true);
    }

    /**
     * errcode 非 0 时抛出异常
     * @param array $result
     * @return void
     */
    protected function assertOk(array $result): void
    {
        $code = (int) ($result['errcode'] ?? 0);
        if ($code !== 0) {
            try {
                Log::warning('[freeadmin] wechat api error: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
            } catch (\Throwable) {
            }
            throw WechatException::fromApi($result);
        }
    }
}