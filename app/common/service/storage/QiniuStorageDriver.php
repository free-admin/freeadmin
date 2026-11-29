<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 七牛云 Kodo 存储驱动（原生上传凭证/QBox 签名，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\storage;

use app\common\exception\ApiException;
use app\common\service\ConfigService;

/**
 * 七牛云对象存储 Kodo
 * 上传：POST https://upload.qiniup.com/（uploadToken = ak:sign:encodedPutPolicy）
 * 删除：POST https://rs.qiniu.com/delete/{base64url(bucket:key)}（QBox 签名）
 * 文档：https://developer.qiniu.com/kodo/1208/upload-token
 */
class QiniuStorageDriver implements StorageDriverInterface
{
    /** 表单上传地址 */
    protected const UPLOAD_URL = 'https://upload.qiniup.com/';

    /** 管理接口地址 */
    protected const RS_URL = 'https://rs.qiniu.com';

    /** @var string 存储空间名称 */
    protected string $bucket;

    /** @var string AccessKey */
    protected string $accessKey;

    /** @var string SecretKey（明文，读取时已解密） */
    protected string $secretKey;

    /** @var string 访问域名（七牛绑定的 CDN 域名） */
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
        $this->bucket    = trim((string) ConfigService::get('qiniu_bucket', ''));
        $this->accessKey = trim((string) ConfigService::get('qiniu_access_key', ''));
        $this->secretKey = (string) ConfigService::getSecret('qiniu_secret_key');
        $this->domain    = trim((string) ConfigService::get('qiniu_domain', ''));
        $this->prefix    = trim((string) ConfigService::get('oss_prefix', 'uploads'), '/');
        $this->ssl       = (string) ConfigService::get('oss_ssl', '1') === '1';

        if ($this->bucket === '' || $this->accessKey === '' || $this->secretKey === '' || $this->domain === '') {
            throw new ApiException(1, '七牛云未配置完整：请在「系统设置 - 存储设置」填写 Bucket / AccessKey / SecretKey / 访问域名');
        }
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return 'qiniu';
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
        if (!function_exists('curl_init')) {
            throw new ApiException(1, '服务器未启用 curl 扩展，无法使用七牛云存储');
        }

        $ch = curl_init(self::UPLOAD_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'token' => $this->uploadToken($key),
                'key'   => $key,
                'file'  => new \CURLFile($localFile, $mime, basename($localFile)),
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 120,
        ]);
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new ApiException(1, '七牛云请求失败：' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $res = json_decode((string) $response, true);
        if ($status < 200 || $status >= 300 || !is_array($res) || !isset($res['key'])) {
            $message = is_array($res) ? (string) ($res['error'] ?? '上传失败') : mb_substr(trim((string) $response), 0, 200);
            throw new ApiException(1, '七牛云上传失败：' . $message . '（HTTP ' . $status . '）');
        }
    }

    /**
     * @param string $key
     * @return void
     */
    public function delete(string $key): void
    {
        if (!function_exists('curl_init')) {
            throw new ApiException(1, '服务器未启用 curl 扩展，无法使用七牛云存储');
        }

        $entry = self::base64Url($this->bucket . ':' . $key);
        $sign  = self::base64Url(hash_hmac('sha1', "POST /delete/{$entry}\n", $this->secretKey, true));

        $ch = curl_init(self::RS_URL . '/delete/' . $entry);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: QBox ' . $this->accessKey . ':' . $sign],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
        ]);
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new ApiException(1, '七牛云请求失败：' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        // 612 = 文件不存在，与 404 一并视为已删除
        if ($status === 612 || $status === 404) {
            return;
        }
        if ($status < 200 || $status >= 300) {
            $res     = json_decode((string) $response, true);
            $message = is_array($res) ? (string) ($res['error'] ?? '删除失败') : mb_substr(trim((string) $response), 0, 200);
            throw new ApiException(1, '七牛云删除失败：' . $message . '（HTTP ' . $status . '）');
        }
    }

    /**
     * @param string $key
     * @return string
     */
    public function url(string $key): string
    {
        $scheme = $this->ssl ? 'https://' : 'http://';
        $base   = preg_match('#^https?://#i', $this->domain) ? $this->domain : $scheme . $this->domain;

        return rtrim($base, '/') . '/' . $key;
    }

    /**
     * 生成上传凭证
     * @param string $key 对象键
     * @return string
     */
    protected function uploadToken(string $key): string
    {
        $policy = json_encode([
            'scope'      => $this->bucket . ':' . $key,
            'deadline'   => time() + 3600,
            'insertOnly' => 0,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($policy === false) {
            throw new ApiException(1, '七牛云上传策略编码失败');
        }

        $encodedPolicy = self::base64Url($policy);
        $sign          = self::base64Url(hash_hmac('sha1', $encodedPolicy, $this->secretKey, true));

        return $this->accessKey . ':' . $sign . ':' . $encodedPolicy;
    }

    /**
     * URL 安全 Base64（保留 padding，与七牛官方 SDK 一致）
     * @param string $data
     * @return string
     */
    protected static function base64Url(string $data): string
    {
        return str_replace(['+', '/'], ['-', '_'], base64_encode($data));
    }
}