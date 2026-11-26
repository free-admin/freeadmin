<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin AES-256-CBC 加解密实现类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\crypt;

use RuntimeException;

/**
 * AES-256-CBC 加解密
 * 密钥 32 字节（config('freeadmin.api.aes_key')），IV 16 字节
 * 每次加密随机生成 IV，与密文一起 base64 传输（IV 前置）
 */
class Aes
{
    /** 密钥（二进制，固定 32 字节） */
    private string $key;

    /**
     * @param string|null $key 32 字节密钥；为空则读取配置
     * @throws RuntimeException 密钥长度不合法时抛出
     */
    public function __construct(?string $key = null)
    {
        $this->key = $key ?: (string) config('freeadmin.api.aes_key');
        if (strlen($this->key) !== 32) {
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
        $iv     = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $iv);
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
        if ($raw === false || strlen($raw) < 17) {
            throw new RuntimeException('密文格式错误');
        }
        $iv     = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain  = openssl_decrypt($cipher, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $iv);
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
