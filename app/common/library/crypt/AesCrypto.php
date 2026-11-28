<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin AesCrypto —— AES-256-CBC 加解密实现类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\crypt;

use RuntimeException;

/**
 * AesCrypto：接口数据双向加密使用的 AES-256-CBC 实现
 *
 * 算法约定（客户端必须保持一致）：
 *   1) 密钥 32 字节（不足由服务端 sha256 派生）
 *   2) 每次加密随机生成 16 字节 IV
 *   3) 密文 = base64(iv + cipher_text)，PKCS7 填充（openssl 默认）
 *   4) 明文字符串如需结构化，请使用 JSON（解密后自动 json_decode）
 *
 * 示例（PHP）：
 *   AesCrypto::encrypt(['id' => 1])  → base64 密文
 *   AesCrypto::decryptToArray($text) → ['id' => 1]
 */
class AesCrypto
{
    /** 算法名 */
    public const CIPHER = 'AES-256-CBC';

    /** IV 长度（字节） */
    public const IV_LEN = 16;

    /** 密钥长度（字节） */
    public const KEY_LEN = 32;

    /** 密钥（二进制，固定 32 字节） */
    private string $key;

    /**
     * @param string|null $key 32 字节密钥；为空则读取配置
     * @throws RuntimeException 密钥长度不合法时抛出
     */
    public function __construct(?string $key = null)
    {
        $this->key = $key ?: (string) config('freeadmin.api.aes_key');
        if (strlen($this->key) !== self::KEY_LEN) {
            throw new RuntimeException('AES 密钥必须为 32 字节');
        }
    }

    /**
     * 加密
     * @param string|array $data 明文或数组（数组自动 JSON_UNESCAPED_UNICODE）
     * @return string base64(iv + cipher)
     */
    public function encrypt(string|array $data): string
    {
        $plain  = is_array($data) ? (string) json_encode($data, JSON_UNESCAPED_UNICODE) : $data;
        $iv     = random_bytes(self::IV_LEN);
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('加密失败');
        }
        return base64_encode($iv . $cipher);
    }

    /**
     * 解密
     * @param string $cipherText base64 密文
     * @return string 明文
     */
    public function decrypt(string $cipherText): string
    {
        $raw = base64_decode($cipherText, true);
        if ($raw === false || strlen($raw) < self::IV_LEN + 1) {
            throw new RuntimeException('密文格式错误');
        }
        $iv     = substr($raw, 0, self::IV_LEN);
        $cipher = substr($raw, self::IV_LEN);
        $plain  = openssl_decrypt($cipher, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            throw new RuntimeException('解密失败');
        }
        return $plain;
    }

    /**
     * 解密为数组（非 JSON 明文包装为 ['data' => 原文]）
     * @param string $cipherText
     * @return array
     */
    public function decryptToArray(string $cipherText): array
    {
        $json = $this->decrypt($cipherText);
        $arr  = json_decode($json, true);
        return is_array($arr) ? $arr : ['data' => $json];
    }

    /**
     * 生成符合要求的 32 字节随机密钥（安装命令写 .env 用）
     * @return string
     */
    public static function makeKey(): string
    {
        return bin2hex(random_bytes(16));
    }
}