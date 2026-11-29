<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 腾讯云 COS 存储驱动（原生 V5 签名，不依赖第三方 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\storage;

use app\common\exception\ApiException;
use app\common\service\ConfigService;

/**
 * 腾讯云对象存储 COS
 * 签名：Authorization: q-sign-algorithm=sha1&q-ak=..&q-sign-time=..&q-key-time=..
 *       &q-header-list=..&q-url-param-list=..&q-signature=..
 * 文档：https://cloud.tencent.com/document/product/436/7778
 */
class CosStorageDriver implements StorageDriverInterface
{
    /** @var string 存储桶，含 APPID，如 examplebucket-1250000000 */
    protected string $bucket;

    /** @var string 地域，如 ap-guangzhou */
    protected string $region;

    /** @var string SecretId */
    protected string $secretId;

    /** @var string SecretKey（明文，读取时已解密） */
    protected string $secretKey;

    /** @var string 自定义访问域名（可含协议） */
    protected string $domain;

    /** @var string 对象前缀，如 uploads */
    protected string $prefix;

    /** @var bool 是否使用 HTTPS */
    protected bool $ssl;

    /**
     * 构造时校验配置完整性
     */
    public function __construct()
    {
        $this->bucket    = trim((string) ConfigService::get('cos_bucket', ''));
        $this->region    = trim((string) ConfigService::get('cos_region', ''));
        $this->secretId  = trim((string) ConfigService::get('cos_secret_id', ''));
        $this->secretKey = (string) ConfigService::getSecret('cos_secret_key');
        $this->domain    = trim((string) ConfigService::get('cos_domain', ''));
        $this->prefix    = trim((string) ConfigService::get('oss_prefix', 'uploads'), '/');
        $this->ssl       = (string) ConfigService::get('oss_ssl', '1') === '1';

        if ($this->bucket === '' || $this->region === '' || $this->secretId === '' || $this->secretKey === '') {
            throw new ApiException(1, 'COS 未配置完整：请在「系统设置 - 存储设置」填写 Bucket / 地域 / SecretId / SecretKey');
        }
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return 'cos';
    }

    /**
     * @param string $relative
     * @return string
     */
    public function key(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        return $this->prefix !== '' ? $this->prefix . '/' . $relative : $relative;
    }

    /**
     * @param string $localFile
     * @param string $key
     * @param string $mime
     * @return void
     */
    public function put(string $localFile, string $key, string $mime): void
    {
        $body = @file_get_contents($localFile);
        if ($body === false) {
            throw new ApiException(1, '读取待上传文件失败');
        }

        $headers = [
            'Authorization: ' . $this->authorization('put', $key),
            'Content-Type: ' . $mime,
            'Content-Length: ' . strlen($body),
            'Host: ' . $this->host(),
        ];

        [$status, $response] = $this->request('PUT', $this->objectUrl($key), $headers, $body);
        if ($status < 200 || $status >= 300) {
            throw new ApiException(1, 'COS 上传失败：' . $this->errorOf($response, $status));
        }
    }

    /**
     * @param string $key
     * @return void
     */
    public function delete(string $key): void
    {
        $headers = [
            'Authorization: ' . $this->authorization('delete', $key),
            'Host: ' . $this->host(),
        ];

        [$status, $response] = $this->request('DELETE', $this->objectUrl($key), $headers);
        // 404 视为已删除
        if ($status === 404) {
            return;
        }
        if ($status < 200 || $status >= 300) {
            throw new ApiException(1, 'COS 删除失败：' . $this->errorOf($response, $status));
        }
    }

    /**
     * @param string $key
     * @return string
     */
    public function url(string $key): string
    {
        $scheme = $this->ssl ? 'https://' : 'http://';
        if ($this->domain !== '') {
            $base = preg_match('#^https?://#i', $this->domain) ? $this->domain : $scheme . $this->domain;
            return rtrim($base, '/') . '/' . $key;
        }
        return $scheme . $this->host() . '/' . $key;
    }

    /**
     * 存储桶域名
     * @return string
     */
    protected function host(): string
    {
        return $this->bucket . '.cos.' . $this->region . '.myqcloud.com';
    }

    /**
     * 对象直传地址（不带自定义域名）
     * @param string $key
     * @return string
     */
    protected function objectUrl(string $key): string
    {
        $scheme = $this->ssl ? 'https://' : 'http://';
        return $scheme . $this->host() . '/' . $key;
    }

    /**
     * 生成 V5 签名 Authorization
     * @param string $method 小写请求方法
     * @param string $key    对象键
     * @return string
     */
    protected function authorization(string $method, string $key): string
    {
        $start   = time();
        $keyTime = $start . ';' . ($start + 3600);
        $signKey = hash_hmac('sha1', $keyTime, $this->secretKey);

        $httpString   = $method . "\n/" . $key . "\n\nhost=" . $this->host() . "\n";
        $stringToSign = "sha1\n" . $keyTime . "\n" . sha1($httpString) . "\n";
        $signature    = hash_hmac('sha1', $stringToSign, $signKey);

        return 'q-sign-algorithm=sha1'
            . '&q-ak=' . $this->secretId
            . '&q-sign-time=' . $keyTime
            . '&q-key-time=' . $keyTime
            . '&q-header-list=host'
            . '&q-url-param-list='
            . '&q-signature=' . $signature;
    }

    /**
     * 发起 HTTP 请求
     * @param string      $method
     * @param string      $url
     * @param array       $headers
     * @param string|null $body
     * @return array{0:int,1:string}
     */
    protected function request(string $method, string $url, array $headers, ?string $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new ApiException(1, '服务器未启用 curl 扩展，无法使用 COS 存储');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 120,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new ApiException(1, 'COS 请求失败：' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, (string) $response];
    }

    /**
     * 解析 COS 错误信息
     * @param string $response
     * @param int    $status
     * @return string
     */
    protected function errorOf(string $response, int $status): string
    {
        if (preg_match('#<Message>(.*?)</Message>#s', $response, $match)) {
            $message = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES, 'UTF-8'));
            if ($message !== '') {
                return $message . '（HTTP ' . $status . '）';
            }
        }
        return 'HTTP ' . $status . ' ' . mb_substr(trim(strip_tags($response)), 0, 200);
    }
}