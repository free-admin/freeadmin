<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin AES-256-CBC 加解密工具类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library;

use app\common\library\crypt\AesCrypto;
use RuntimeException;
use think\facade\Config;

/**
 * AES 加解密统一入口（底层实现类：app\common\library\crypt\AesCrypto）
 * 算法：AES-256-CBC + PKCS7（openssl 默认填充）
 * 密文格式：base64(random_iv(16) + cipher_text)
 * 密钥来源：config('freeadmin.api.aes_key')，最终回落到 .env 的 SECURITY.AES_KEY
 * 兼容处理：密钥长度不为 32 字节时用 sha256 派生，避免运行期直接崩溃
 */
class Encrypt
{
    /** 算法名 */
    public const CIPHER = 'aes-256-cbc';

    /** IV 长度（字节） */
    public const IV_LEN = 16;

    /** 密钥长度（字节） */
    public const KEY_LEN = 32;

    /**
     * 取密钥（严格 32 字节，不足则用 sha256 派生，保证任何配置都能稳定工作）
     */
    public static function key(): string
    {
        $key = (string) (Config::get('freeadmin.api.aes_key') ?: env('security.aes_key', ''));
        if ($key === '') {
            throw new RuntimeException('AES 密钥未配置，请在 .env 中设置 SECURITY.AES_KEY（32 字节字符串）');
        }
        // 配置要求 32 字节；若长度不符则做 sha256 派生，避免运行期直接崩溃
        if (strlen($key) !== self::KEY_LEN) {
            $key = substr(hash('sha256', $key), 0, self::KEY_LEN);
        }
        return $key;
    }

    /**
     * 加密
     * @param string|array $data 明文字符串或数组（数组自动 json_encode）
     * @return string base64 密文
     */
    public static function encrypt(string|array $data): string
    {
        return (new AesCrypto(self::key()))->encrypt($data);
    }

    /**
     * 解密
     * @param string $cipherText base64 密文
     * @return string 明文
     */
    public static function decrypt(string $cipherText): string
    {
        return (new AesCrypto(self::key()))->decrypt($cipherText);
    }

    /**
     * 解密为数组
     * @param string $cipherText
     * @return array 非 JSON 时包装为 ['data' => 明文]
     */
    public static function decryptToArray(string $cipherText): array
    {
        return (new AesCrypto(self::key()))->decryptToArray($cipherText);
    }

    /**
     * 生成一把符合要求的随机密钥（命令行初始化用）
     */
    public static function generateKey(): string
    {
        return AesCrypto::makeKey();
    }
}
