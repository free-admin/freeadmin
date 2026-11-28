<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 腾讯云短信驱动（TC3-HMAC-SHA256 签名，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 腾讯云短信驱动
 * 调用 SendSms（sms.tencentcloudapi.com，接口版本 2021-01-11）
 * 模板 ID 由调用方通过 $scene 传入，模板参数按数组顺序放入 TemplateParamSet
 */
class TencentSmsDriver implements SmsDriverInterface
{
    /** 接口域名 */
    protected const HOST = 'sms.tencentcloudapi.com';

    /** 服务名（参与签名派生） */
    protected const SERVICE = 'sms';

    /** 接口版本 */
    protected const VERSION = '2021-01-11';

    /**
     * @param string $secretId  SecretId（CAM 密钥）
     * @param string $secretKey SecretKey（CAM 密钥，读取时已解密）
     * @param string $appId     短信应用 SdkAppId，如 1400xxxxxx
     * @param string $sign      短信签名内容
     * @param string $region    接入地域，如 ap-guangzhou
     */
    public function __construct(
        protected string $secretId,
        protected string $secretKey,
        protected string $appId,
        protected string $sign,
        protected string $region = 'ap-guangzhou'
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
        if ($this->secretId === '' || $this->secretKey === '' || $this->appId === '' || $this->sign === '') {
            throw new \RuntimeException('腾讯云短信未配置 SecretId / SecretKey / SdkAppId / 签名');
        }
        if ($scene === '') {
            throw new \RuntimeException('腾讯云短信需要模板 ID（测试发送时填写在“场景/模板”中）');
        }

        $payload = json_encode([
            'PhoneNumberSet'   => ['+86' . $mobile],
            'SmsSdkAppId'      => $this->appId,
            'SignName'         => $this->sign,
            'TemplateId'       => $scene,
            'TemplateParamSet' => array_values(array_map('strval', $params)),
        ], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new \RuntimeException('腾讯云短信请求体编码失败');
        }

        $timestamp = time();
        $date      = gmdate('Y-m-d', $timestamp);
        $region    = $this->region !== '' ? $this->region : 'ap-guangzhou';

        // TC3 签名：规范请求 → 待签字符串 → 逐级派生密钥
        $canonicalHeaders = "content-type:application/json; charset=utf-8\nhost:" . self::HOST . "\n";
        $signedHeaders    = 'content-type;host';
        $canonicalRequest = "POST\n/\n\n{$canonicalHeaders}\n{$signedHeaders}\n" . hash('sha256', $payload);
        $scope            = "{$date}/" . self::SERVICE . '/tc3_request';
        $stringToSign     = "TC3-HMAC-SHA256\n{$timestamp}\n{$scope}\n" . hash('sha256', $canonicalRequest);

        $secretDate    = hash_hmac('sha256', $date, 'TC3' . $this->secretKey, true);
        $secretService = hash_hmac('sha256', self::SERVICE, $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature     = hash_hmac('sha256', $stringToSign, $secretSigning);

        $headers = [
            'Authorization: TC3-HMAC-SHA256 Credential=' . $this->secretId . '/' . $scope
                . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature,
            'Content-Type: application/json; charset=utf-8',
            'Host: ' . self::HOST,
            'X-TC-Action: SendSms',
            'X-TC-Version: ' . self::VERSION,
            'X-TC-Timestamp: ' . $timestamp,
            'X-TC-Region: ' . $region,
        ];

        [$status, $body] = $this->request($headers, $payload);
        $res = json_decode($body, true);
        if (!is_array($res)) {
            throw new \RuntimeException('腾讯云短信响应异常：HTTP ' . $status . ' ' . mb_substr($body, 0, 200));
        }

        $response = (array) ($res['Response'] ?? []);
        if (isset($response['Error'])) {
            throw new \RuntimeException((string) ($response['Error']['Message'] ?? '发送失败')
                . '（' . ($response['Error']['Code'] ?? '') . '）');
        }

        $statusItem = (array) ($response['SendStatusSet'][0] ?? []);
        if (($statusItem['Code'] ?? '') !== 'Ok') {
            throw new \RuntimeException((string) ($statusItem['Message'] ?? '发送失败')
                . '（' . ($statusItem['Code'] ?? 'unknown') . '）');
        }

        return 'tencent SerialNo: ' . (string) ($statusItem['SerialNo'] ?? '');
    }

    /**
     * 发起请求
     * @param array  $headers
     * @param string $payload
     * @return array{0:int,1:string}
     */
    protected function request(array $headers, string $payload): array
    {
        $ch = curl_init('https://' . self::HOST);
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