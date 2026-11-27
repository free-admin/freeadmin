<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 阿里云短信驱动（原生 RPC 签名，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 阿里云短信驱动
 * 调用 SendSms（dysmsapi.aliyuncs.com），HMAC-SHA1 签名
 */
class AliyunSmsDriver implements SmsDriverInterface
{
    /**
     * @param string $key    AccessKey ID
     * @param string $secret AccessKey Secret
     * @param string $sign   短信签名
     * @param string $region 接入地域
     */
    public function __construct(
        protected string $key,
        protected string $secret,
        protected string $sign,
        protected string $region = 'cn-hangzhou'
    ) {
    }

    /**
     * 发送短信
     * @param string $mobile
     * @param string $content 短信内容（模板驱动不使用，仅记录）
     * @param array  $params  模板参数
     * @param string $scene  模板 CODE
     * @return string
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string
    {
        if ($this->key === '' || $this->secret === '' || $this->sign === '') {
            throw new \RuntimeException('阿里云短信未配置 AccessKey 或签名');
        }
        if ($scene === '') {
            throw new \RuntimeException('阿里云短信需要模板 CODE（测试发送时填写在“场景/模板”中）');
        }

        $query = [
            'AccessKeyId'      => $this->key,
            'Action'           => 'SendSms',
            'Format'           => 'JSON',
            'PhoneNumbers'     => $mobile,
            'RegionId'         => $this->region !== '' ? $this->region : 'cn-hangzhou',
            'SignName'         => $this->sign,
            'SignatureMethod'  => 'HMAC-SHA1',
            'SignatureNonce'   => bin2hex(random_bytes(16)),
            'SignatureVersion' => '1.0',
            'TemplateCode'     => $scene,
            'TemplateParam'    => json_encode($params === [] ? new \stdClass() : $params, JSON_UNESCAPED_UNICODE),
            'Timestamp'        => gmdate('Y-m-d\TH:i:s\Z'),
            'Version'          => '2017-05-25',
        ];
        ksort($query);
        $pairs = [];
        foreach ($query as $k => $v) {
            $pairs[] = $this->percentEncode((string) $k) . '=' . $this->percentEncode((string) $v);
        }
        $canonical   = implode('&', $pairs);
        $stringToSign = 'GET&%2F&' . $this->percentEncode($canonical);
        $signature    = base64_encode(hash_hmac('sha1', $stringToSign, $this->secret . '&', true));
        $url = 'https://dysmsapi.aliyuncs.com/?Signature=' . $this->percentEncode($signature) . '&' . $canonical;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new \RuntimeException('短信网关请求失败：' . $err);
        }
        $res = json_decode((string) $body, true);
        if (!is_array($res)) {
            throw new \RuntimeException('短信网关响应异常：' . mb_substr((string) $body, 0, 200));
        }
        if (($res['Code'] ?? '') !== 'OK') {
            throw new \RuntimeException((string) ($res['Message'] ?? '发送失败') . '（' . ($res['Code'] ?? '') . '）');
        }

        return 'aliyun BizId: ' . (string) ($res['BizId'] ?? '');
    }

    /**
     * 阿里云 RPC 特殊编码
     * @param string $value
     * @return string
     */
    protected function percentEncode(string $value): string
    {
        return str_replace(['+', '*', '%7E'], ['%20', '%2A', '~'], rawurlencode($value));
    }
}