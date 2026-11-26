<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 接口签名与防重放实现类（HMAC-SHA256）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\crypt;

use RuntimeException;
use think\facade\Cache;
use think\facade\Config;

/**
 * 签名校验
 * 算法：HMAC-SHA256
 * 待签串（换行分隔，顺序固定）：METHOD LF PATH LF TIMESTAMP LF NONCE LF BODY_MD5
 * 请求头：X-Client-Id、X-Timestamp、X-Nonce、X-Sign
 * 规则：timestamp 与服务器时差 <= api.sign_expire；nonce 缓存期内不可重复；
 *       sign 使用 hash_equals 比对，防时序攻击
 */
class Sign
{
    /**
     * 计算签名
     * @param string $method    HTTP 方法
     * @param string $path      请求路径（不含域名与 query）
     * @param int    $timestamp 秒级时间戳
     * @param string $nonce     随机串
     * @param string $body      原始请求体
     * @return string 64 位十六进制
     */
    public static function make(string $method, string $path, int $timestamp, string $nonce, string $body = ''): string
    {
        return hash_hmac('sha256', self::build($method, $path, $timestamp, $nonce, $body), self::secret());
    }

    /**
     * 组装待签串
     * @return string
     */
    public static function build(string $method, string $path, int $timestamp, string $nonce, string $body = ''): string
    {
        return strtoupper($method) . "\n"
            . $path . "\n"
            . $timestamp . "\n"
            . $nonce . "\n"
            . ($body === '' ? '' : md5($body));
    }

    /**
     * 完整校验：时间戳窗口 + nonce 去重 + 签名比对
     * @param string $method
     * @param string $path
     * @param int    $timestamp
     * @param string $nonce
     * @param string $sign
     * @param string $body
     * @param bool   $useNonce 是否消费 nonce（重试验证时传 false）
     * @return array{0:bool,1:string} [是否通过, 错误说明]
     */
    public static function verify(string $method, string $path, int $timestamp, string $nonce, string $sign, string $body = '', bool $useNonce = true): array
    {
        $expire = (int) Config::get('freeadmin.api.sign_expire', 300);
        if ($timestamp <= 0 || abs(time() - $timestamp) > $expire) {
            return [false, '请求已过期'];
        }
        if ($nonce === '' || strlen($nonce) < 8) {
            return [false, '随机串不合法'];
        }
        if ($useNonce && !self::checkNonce($nonce, $expire)) {
            return [false, '请求重复（nonce 已使用）'];
        }
        $expect = self::make($method, $path, $timestamp, $nonce, $body);
        if (!hash_equals($expect, strtolower($sign))) {
            return [false, '签名校验失败'];
        }
        return [true, ''];
    }

    /**
     * nonce 唯一性校验（首次使用返回 true 并写入缓存）
     * @param string $nonce
     * @param int    $window 时间窗口秒数
     * @return bool
     */
    public static function checkNonce(string $nonce, int $window = 300): bool
    {
        $key = 'fa_api_nonce_' . md5($nonce);
        if (Cache::get($key)) {
            return false;
        }
        Cache::set($key, 1, $window * 2);
        return true;
    }

    /**
     * 签名密钥
     * @return string
     * @throws RuntimeException 未配置时抛出
     */
    public static function secret(): string
    {
        $secret = (string) (Config::get('freeadmin.api.sign_secret') ?: env('security.sign_secret', ''));
        if ($secret === '') {
            throw new RuntimeException('签名密钥未配置，请在 .env 中设置 SECURITY.SIGN_SECRET');
        }
        return $secret;
    }

    /**
     * 生成一把随机签名密钥（安装命令写 .env 用）
     * @return string
     */
    public static function makeSecret(): string
    {
        return bin2hex(random_bytes(16));
    }
}
