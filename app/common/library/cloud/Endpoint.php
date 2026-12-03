<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 云服务端点（插件版）
// | 云服务地址与发布物验签密钥以「分片 + 异或 + Base64」形式内置，
// | 源码不出现明文，不提供 .env / 数据库覆盖入口，避免随部署包暴露或被直接改写指向。
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\cloud;

/**
 * 云服务端点
 * 1) 仅本类负责解码，业务代码统一调用 url() / verifySsl() / hmacSecret()；
 * 2) 更换地址或密钥须修改本文件分片（编码方式见开发文档），无配置项覆盖；
 * 3) verifySsl 按协议自动判定：https 强制校验证书，http 无需校验；
 * 4) hmacSecret 仅用于插件发布物 HMAC-SHA256 降级验签，与云服务端降级密钥一致。
 */
final class Endpoint
{
    /** 地址混淆分片：base64(原文与密钥逐字节异或) 分段存储 */
    private const DATA = ['DhU/SRlXfgMYfkMGdmIa', 'VU96DhU='];

    /** 发布物验签密钥分片（HMAC-SHA256 降级验签） */
    private const SIGN = ['AgQ9FEsVMFEMPwhU', 'FAQ/FEAQMFxGKUBaJQ=='];

    /** 解码密钥字符码（不落明文密钥，防止直接还原） */
    private const KEY_CODES = [102, 97, 75, 57, 35, 120, 81, 50, 33, 76, 109, 55, 64, 90, 52, 114];

    /**
     * 云服务地址（不带末尾斜杠）
     * @return string
     */
    public static function url(): string
    {
        return rtrim(self::decode(self::DATA), '/');
    }

    /**
     * 发布物验签密钥（HMAC-SHA256 降级方式，Ed25519 不可用时使用）
     * @return string
     */
    public static function hmacSecret(): string
    {
        return self::decode(self::SIGN);
    }

    /**
     * 是否校验 HTTPS 证书（由地址协议决定，https 强制校验）
     * @return bool
     */
    public static function verifySsl(): bool
    {
        return str_starts_with(strtolower(self::url()), 'https://');
    }

    /**
     * 分片还原：逐段 Base64 解码后与密钥循环异或
     * @param array<int,string> $parts
     * @return string
     */
    private static function decode(array $parts): string
    {
        $key = self::key();
        $len = strlen($key);
        $raw = '';
        foreach ($parts as $part) {
            $bin = (string) base64_decode($part, true);
            for ($i = 0, $n = strlen($bin); $i < $n; $i++) {
                $raw .= chr(ord($bin[$i]) ^ ord($key[$i % $len]));
            }
        }
        return $raw;
    }

    /**
     * 组装解码密钥
     * @return string
     */
    private static function key(): string
    {
        $key = '';
        foreach (self::KEY_CODES as $code) {
            $key .= chr($code);
        }
        return $key;
    }
}
