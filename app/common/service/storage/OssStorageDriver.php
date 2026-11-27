<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 阿里云 OSS 存储驱动（原生 V1 签名，不依赖第三方 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\storage;

use app\common\exception\ApiException;
use app\common\service\ConfigService;

/**
 * 阿里云对象存储
 * 签名：Authorization: OSS {AccessKeyId}:base64(hmac-sha1(secret, VERB
Content-MD5
Content-Type
Date
CanonicalizedResource))
 * 文档：https://help.aliyun.com/zh/oss/developer-reference/include-signatures-in-the-authorization-header
 */
class OssStorageDriver implements StorageDriverInterface
{
    /** @var string 如 oss-cn-hangzhou.aliyuncs.com（不含协议） */
    protected string $endpoint;

    /** @var string Bucket 名称 */
    protected string $bucket;

    /** @var string AccessKey ID */
    protected string $accessKey;

    /** @var string AccessKey Secret（明文，读取时已解密） */
    protected string $secret;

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
        $this->endpoint  = (string) preg_replace('#^https?://#i', '', trim((string) ConfigService::get('oss_endpoint', '')));
        $this->bucket    = trim((string) ConfigService::get('oss_bucket', ''));
        $this->accessKey = trim((string) ConfigService::get('oss_access_key', ''));
        $this->secret    = (string) ConfigService::getSecret('oss_secret');
        $this->domain    = trim((string) ConfigService::get('oss_domain', ''));
        $this->prefix    = trim((string) ConfigService::get('oss_prefix', 'uploads'), '/');
        $this->ssl       = (string) ConfigService::get('oss_ssl', '1') === '1';

        if ($this->endpoint === '' || $this->bucket === '' || $this->accessKey === '' || $this->secret === '') {
            throw new ApiException(1, 'OSS 未配置完整：请在「系统设置 - 存储设置」填写 Endpoint / Bucket / AccessKey / Secret');
        }
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return 'oss';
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

        $date    = gmdate('D, d M Y H:i:s') . ' GMT';
        $sign    = base64_encode(hash_hmac('sha1', "PUT\n\n{$mime}\n{$date}\n/{$this->bucket}/{$key}", $this->secret, true));
        $headers = [
            'Date: ' . $date,
            'Content-Type: ' . $mime,
            'Content-Length: ' . strlen($body),
            'Authorization: OSS ' . $this->accessKey . ':' . $sign,
        ];

        [$status, $response] = $this->request('PUT', $this->objectUrl($key), $headers, $body);
        if ($status < 200 || $status >= 300) {
            throw new ApiException(1, 'OSS 上传失败：' . $this->errorOf($response, $status));
        }
    }

    /**
     * @param string $key
     * @return void
     */
    public function delete(string $key): void
    {
        $date    = gmdate('D, d M Y H:i:s') . ' GMT';
        $sign    = base64_encode(hash_hmac('sha1', "DELETE\n\n\n{$date}\n/{$this->bucket}/{$key}", $this->secret, true));
        $headers = [
            'Date: ' . $date,
            'Authorization: OSS ' . $this->accessKey . ':' . $sign,
        ];

        [$status, $response] = $this->request('DELETE', $this->objectUrl($key), $headers);
        // 404 视为已删除
        if ($status === 404) {
            return;
        }
        if ($status < 200 || $status >= 300) {
            throw new ApiException(1, 'OSS 删除失败：' . $this->errorOf($response, $status));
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
        return $scheme . $this->bucket . '.' . $this->endpoint . '/' . $key;
    }

    /**
     * 对象直传地址（不带自定义域名）
     * @param string $key
     * @return string
     */
    protected function objectUrl(string $key): string
    {
        $scheme = $this->ssl ? 'https://' : 'http://';
        return $scheme . $this->bucket . '.' . $this->endpoint . '/' . $key;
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
            throw new ApiException(1, '服务器未启用 curl 扩展，无法使用 OSS 存储');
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
            throw new ApiException(1, 'OSS 请求失败：' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, (string) $response];
    }

    /**
     * 解析 OSS 错误信息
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