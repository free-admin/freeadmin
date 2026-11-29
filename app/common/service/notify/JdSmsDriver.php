<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 京东云短信驱动（JDCLOUD2-HMAC-SHA256 签名，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 京东云短信驱动
 * 调用 /v1/regions/{region}/send（smsv2.jdcloud-api.com）
 * 模板 ID 由调用方通过 $scene 传入，签名使用控制台审核通过的签名 ID
 */
class JdSmsDriver implements SmsDriverInterface
{
    /** 接口域名 */
    protected const HOST = 'smsv2.jdcloud-api.com';

    /** 服务名（参与签名派生） */
    protected const SERVICE = 'sms';

    /**
     * @param string $accessKey AccessKey
     * @param string $secretKey SecretKey（读取时已解密）
     * @param string $signId    短信签名 ID
     * @param string $region    接入地域，如 cn-north-1
     */
    public function __construct(
        protected string $accessKey,
        protected string $secretKey,
        protected string $signId,
        protected string $region = 'cn-north-1'
    ) {
    }

    /**
     * 发送短信
     * @param string $mobile
     * @param string $content 短信内容（模板驱动不使用，仅记录）
     * @param array  $params  模板参数，按顺序填入模板占位符
     * @param string $scene   模板 ID
     * @return string
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string
    {
        if ($this->accessKey === '' || $this->secretKey === '' || $this->signId === '') {
            throw new \RuntimeException('京东云短信未配置 AccessKey / SecretKey / 签名 ID');
        }
        if ($scene === '') {
            throw new \RuntimeException('京东云短信需要模板 ID（测试发送时填写在“场景/模板”中）');
        }

        $region = $this->region !== '' ? $this->region : 'cn-north-1';
        $uri    = "/v1/regions/{$region}/send";

        $payload = json_encode([
            'signId'     => $this->signId,
            'templateId' => $scene,
            'phoneList'  => [$mobile],
            'params'     => array_values(array_map('strval', $params)),
        ], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new \RuntimeException('京东云短信请求体编码失败');
        }

        // JDCLOUD2 签名：规范请求 → 待签字符串 → 逐级派生密钥
        $datetime = gmdate('Ymd\THis\Z');
        $date     = substr($datetime, 0, 8);
        $nonce    = bin2hex(random_bytes(16));

        $canonicalHeaders = "content-type:application/json\nhost:" . self::HOST
            . "\nx-jdcloud-date:{$datetime}\nx-jdcloud-nonce:{$nonce}\n";
        $signedHeaders    = 'content-type;host;x-jdcloud-date;x-jdcloud-nonce';
        $canonicalRequest = "POST\n{$uri}\n\n{$canonicalHeaders}\n{$signedHeaders}\n" . hash('sha256', $payload);
        $stringToSign     = "JDCLOUD2-HMAC-SHA256\n{$datetime}\n{$region}\n" . self::SERVICE . "\n" . hash('sha256', $canonicalRequest);

        $secretDate    = hash_hmac('sha256', $date, 'JDCLOUD2' . $this->secretKey, true);
        $secretRegion  = hash_hmac('sha256', $region, $secretDate, true);
        $secretService = hash_hmac('sha256', self::SERVICE, $secretRegion, true);
        $secretSigning = hash_hmac('sha256', 'jdcloud2_request', $secretService, true);
        $signature     = hash_hmac('sha256', $stringToSign, $secretSigning);

        $headers = [
            'Authorization: JDCLOUD2-HMAC-SHA256 Credential=' . $this->accessKey . '/' . $date . '/' . $region
                . '/' . self::SERVICE . '/jdcloud2_request, SignedHeaders=' . $signedHeaders . ', Signature=' . $signature,
            'Content-Type: application/json',
            'Host: ' . self::HOST,
            'x-jdcloud-algorithm: JDCLOUD2-HMAC-SHA256',
            'x-jdcloud-date: ' . $datetime,
            'x-jdcloud-nonce: ' . $nonce,
        ];

        [$status, $body] = $this->request($uri, $headers, $payload);
        $res = json_decode($body, true);
        if (!is_array($res)) {
            throw new \RuntimeException('京东云短信响应异常：HTTP ' . $status . ' ' . mb_substr($body, 0, 200));
        }

        if (isset($res['error'])) {
            throw new \RuntimeException((string) ($res['error']['message'] ?? '发送失败')
                . '（' . ($res['error']['code'] ?? '') . '）');
        }

        $result = (array) ($res['result'] ?? []);
        if (($result['status'] ?? false) !== true) {
            throw new \RuntimeException((string) ($result['message'] ?? '发送失败')
                . '（' . ($result['code'] ?? 'unknown') . '）');
        }

        return 'jdcloud requestId: ' . (string) ($res['requestId'] ?? '');
    }

    /**
     * 发起请求
     * @param string $uri
     * @param array  $headers
     * @param string $payload
     * @return array{0:int,1:string}
     */
    protected function request(string $uri, array $headers, string $payload): array
    {
        $ch = curl_init('https://' . self::HOST . $uri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('短信网关请求失败：' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, (string) $body];
    }
}