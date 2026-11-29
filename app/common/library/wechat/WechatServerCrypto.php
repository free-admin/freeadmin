<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 公众号服务器回调加解密（签名校验 / 消息解密 / 回复加密 / XML）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

use app\common\model\WechatAccount;
use SimpleXMLElement;

/**
 * 公众号服务器回调加解密
 * 说明：
 * 1) 明文模式：checkSignature() 校验 URL 接入签名
 * 2) 安全/兼容模式：checkMsgSignature() + decrypt() 解出业务 XML，encrypt() 生成加密回复
 * 3) 加密算法：AES-256-CBC（EncodingAESKey 为 43 位，补 "=" 后 base64 解码得 32 字节密钥），
 *    报文结构：16 字节随机串 + 4 字节消息长度 + 消息体 + AppID，PKCS#7 按 32 字节块填充
 */
class WechatServerCrypto
{
    /** Token（公众号后台「服务器配置」中填写） */
    protected string $token;

    /** EncodingAESKey（43 位） */
    protected string $encodingAesKey;

    /** 公众号 AppID */
    protected string $appid;

    /** 解码后的 32 字节 AES 密钥 */
    protected string $aesKey;

    /**
     * @param string $token          服务器配置 Token
     * @param string $encodingAesKey 消息加解密密钥（43 位，明文模式可留空）
     * @param string $appid          公众号 AppID
     */
    public function __construct(string $token, string $encodingAesKey = '', string $appid = '')
    {
        $this->token          = $token;
        $this->encodingAesKey = $encodingAesKey;
        $this->appid          = $appid;

        $aesKey = $encodingAesKey === '' ? '' : (string) base64_decode($encodingAesKey . '=', true);
        if ($encodingAesKey !== '' && strlen($aesKey) !== 32) {
            throw new WechatException('EncodingAESKey 不合法，应为 43 位字符');
        }
        $this->aesKey = $aesKey;
    }

    /**
     * 由账号配置构造
     * @param WechatAccount $account
     * @return self
     */
    public static function fromAccount(WechatAccount $account): self
    {
        return new self((string) $account->token, (string) $account->aes_key, (string) $account->appid);
    }

    /**
     * 校验接入签名（GET 验证服务器地址）
     * @param string $signature 微信签名
     * @param string $timestamp
     * @param string $nonce
     * @return bool
     */
    public function checkSignature(string $signature, string $timestamp, string $nonce): bool
    {
        if ($signature === '' || $this->token === '') {
            return false;
        }
        return hash_equals($this->signature([$this->token, $timestamp, $nonce]), strtolower($signature));
    }

    /**
     * 校验消息体签名（安全/兼容模式）
     * @param string $signature msg_signature
     * @param string $timestamp
     * @param string $nonce
     * @param string $encrypt   密文
     * @return bool
     */
    public function checkMsgSignature(string $signature, string $timestamp, string $nonce, string $encrypt): bool
    {
        if ($signature === '' || $this->token === '') {
            return false;
        }
        return hash_equals($this->signature([$this->token, $timestamp, $nonce, $encrypt]), strtolower($signature));
    }

    /**
     * 解密回调消息
     * @param string $msgSignature msg_signature
     * @param string $timestamp
     * @param string $nonce
     * @param string $encrypted    XML 中的 Encrypt 节点值
     * @return string 解密后的业务 XML
     */
    public function decrypt(string $msgSignature, string $timestamp, string $nonce, string $encrypted): string
    {
        if ($this->aesKey === '') {
            throw new WechatException('公众号未配置 EncodingAESKey，无法解密回调消息');
        }
        if (!$this->checkMsgSignature($msgSignature, $timestamp, $nonce, $encrypted)) {
            throw new WechatException('回调消息签名校验失败');
        }

        $cipher = base64_decode($encrypted, true);
        if ($cipher === false || strlen($cipher) < 32) {
            throw new WechatException('回调消息密文格式异常');
        }
        $plain = openssl_decrypt(
            $cipher,
            'AES-256-CBC',
            $this->aesKey,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            substr($this->aesKey, 0, 16)
        );
        if ($plain === false || strlen($plain) < 20) {
            throw new WechatException('回调消息解密失败');
        }

        // 去除 PKCS#7 填充（微信按 32 字节块填充）
        $pad = ord(substr($plain, -1));
        if ($pad >= 1 && $pad <= 32) {
            $plain = substr($plain, 0, strlen($plain) - $pad);
        }

        // 16 字节随机串 + 4 字节长度 + 消息体 + AppID
        $content = substr($plain, 16);
        if (strlen($content) < 4) {
            throw new WechatException('回调消息内容异常');
        }
        $length = unpack('N', substr($content, 0, 4))[1];
        $msg    = substr($content, 4, (int) $length);
        if ($this->appid !== '' && substr($content, 4 + (int) $length) !== $this->appid) {
            throw new WechatException('回调消息 AppID 不匹配');
        }
        return $msg;
    }

    /**
     * 解密 XML 格式的加密回调（自动取出 Encrypt 节点）
     * @param string $msgSignature
     * @param string $timestamp
     * @param string $nonce
     * @param string $xmlBody 微信推送的加密 XML
     * @return array 解密后的消息数组
     */
    public function decryptXml(string $msgSignature, string $timestamp, string $nonce, string $xmlBody): array
    {
        $wrapper   = self::parseXml($xmlBody);
        $encrypted = (string) ($wrapper['Encrypt'] ?? '');
        if ($encrypted === '') {
            throw new WechatException('回调消息缺少 Encrypt 节点');
        }
        return self::parseXml($this->decrypt($msgSignature, $timestamp, $nonce, $encrypted));
    }

    /**
     * 生成加密回复 XML
     * @param string $msg        业务回复 XML（明文）
     * @param string $timestamp
     * @param string $nonce
     * @return string
     */
    public function encrypt(string $msg, string $timestamp = '', string $nonce = ''): string
    {
        if ($this->aesKey === '') {
            throw new WechatException('公众号未配置 EncodingAESKey，无法加密回复消息');
        }
        $timestamp = $timestamp !== '' ? $timestamp : (string) time();
        $nonce     = $nonce !== '' ? $nonce : (string) random_int(100000000, 999999999);

        // 16 字节随机串 + 4 字节消息长度 + 消息体 + AppID
        $text = random_bytes(16) . pack('N', strlen($msg)) . $msg . $this->appid;

        // PKCS#7 填充至 32 字节整数倍
        $pad  = 32 - (strlen($text) % 32);
        $text .= str_repeat(chr($pad), $pad);

        $cipher = openssl_encrypt(
            $text,
            'AES-256-CBC',
            $this->aesKey,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            substr($this->aesKey, 0, 16)
        );
        if ($cipher === false) {
            throw new WechatException('回复消息加密失败');
        }
        $encrypted = base64_encode($cipher);

        return self::toXml([
            'Encrypt'      => $encrypted,
            'MsgSignature' => $this->signature([$this->token, $timestamp, $nonce, $encrypted]),
            'TimeStamp'    => $timestamp,
            'Nonce'        => $nonce,
        ]);
    }

    /**
     * 按微信规则生成签名（参数排序后 sha1）
     * @param array $parts
     * @return string
     */
    protected function signature(array $parts): string
    {
        sort($parts, SORT_STRING);
        return sha1(implode('', $parts));
    }

    // ------------------------------------------------------------------
    // XML 工具
    // ------------------------------------------------------------------

    /**
     * 解析微信 XML 为数组（CDATA 自动还原，同名节点合并为列表）
     * @param string $xml
     * @return array
     */
    public static function parseXml(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '') {
            return [];
        }
        if (!function_exists('simplexml_load_string')) {
            throw new WechatException('服务器未启用 SimpleXML 扩展，无法解析微信消息');
        }
        $element = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        if ($element === false) {
            throw new WechatException('微信消息 XML 解析失败');
        }
        return self::elementToArray($element);
    }

    /**
     * 数组转微信 XML（字符串自动包裹 CDATA）
     * @param array $data
     * @return string
     */
    public static function toXml(array $data): string
    {
        $xml = '<xml>';
        foreach ($data as $key => $value) {
            $xml .= self::nodeXml((string) $key, $value);
        }
        return $xml . '</xml>';
    }

    /**
     * 递归节点解析
     * @param SimpleXMLElement $element
     * @return array
     */
    protected static function elementToArray(SimpleXMLElement $element): array
    {
        $result = [];
        foreach ($element->children() as $name => $child) {
            $key   = (string) $name;
            $value = $child->children()->count() > 0 ? self::elementToArray($child) : (string) $child;
            if (array_key_exists($key, $result)) {
                if (!is_array($result[$key]) || !array_is_list($result[$key])) {
                    $result[$key] = [$result[$key]];
                }
                $result[$key][] = $value;
            } else {
                $result[$key] = $value;
            }
        }
        return $result;
    }

    /**
     * 递归节点生成
     * @param string $key
     * @param mixed  $value
     * @return string
     */
    protected static function nodeXml(string $key, mixed $value): string
    {
        if (is_array($value)) {
            $inner = '';
            foreach ($value as $k => $v) {
                $inner .= self::nodeXml((string) $k, $v);
            }
            return '<' . $key . '>' . $inner . '</' . $key . '>';
        }
        $text = (string) $value;
        if (str_starts_with($text, '<![CDATA[') || is_numeric($text)) {
            return '<' . $key . '>' . $text . '</' . $key . '>';
        }
        $text = str_replace(']]>', ']]]]><![CDATA[>', $text);
        return '<' . $key . '><![CDATA[' . $text . ']]></' . $key . '>';
    }
}