<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 华为云短信驱动（WSSE 认证，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 华为云短信驱动（MSGSMS）
 * 调用 batchSendSms（/sms/batchSendSms/v1），X-WSSE 认证
 * 模板 ID 由调用方通过 $scene 传入，模板参数按数组顺序放入 templateParas
 */
class HuaweiSmsDriver implements SmsDriverInterface
{
    /**
     * @param string $appKey    应用 Key
     * @param string $appSecret 应用 Secret（读取时已解密）
     * @param string $channel   国内短信通道号（from），如 +86137xxxxxxx
     * @param string $sign      短信签名名称
     * @param string $endpoint  接入地址（区域不同地址不同）
     */
    public function __construct(
        protected string $appKey,
        protected string $appSecret,
        protected string $channel,
        protected string $sign,
        protected string $endpoint = 'https://smsapi.cn-north-4.myhuaweicloud.com'
    ) {
    }

    /**
     * 发送短信
     * @param string $mobile
     * @param string $content 短信内容（模板驱动不使用，仅记录）
     * @param array  $params  模板参数，按顺序填入模板占位符 ${1}、${2}
     * @param string $scene   模板 ID
     * @return string
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string
    {
        if ($this->appKey === '' || $this->appSecret === '' || $this->channel === '' || $this->sign === '') {
            throw new \RuntimeException('华为云短信未配置 AppKey / AppSecret / 通道号 / 签名');
        }
        if ($scene === '') {
            throw new \RuntimeException('华为云短信需要模板 ID（测试发送时填写在“场景/模板”中）');
        }

        // WSSE：PasswordDigest = Base64(SHA256(Nonce + Created + AppSecret))
        $nonce   = bin2hex(random_bytes(16));
        $created = gmdate('Y-m-d\TH:i:s\Z');
        $digest  = base64_encode(hash('sha256', $nonce . $created . $this->appSecret, true));

        $form = [
            'from'          => $this->channel,
            // 华为云要求 E.164 格式，国内号码补 +86
            'to'            => str_starts_with($mobile, '+') ? $mobile : '+86' . $mobile,
            'templateId'    => $scene,
            'templateParas' => json_encode(array_values(array_map('strval', $params)), JSON_UNESCAPED_UNICODE),
            'signature'     => $this->sign,
        ];

        $endpoint = rtrim($this->endpoint !== '' ? $this->endpoint : 'https://smsapi.cn-north-4.myhuaweicloud.com', '/');
        $ch = curl_init($endpoint . '/sms/batchSendSms/v1');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($form),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: WSSE realm="SDP",profile="UsernameToken",type="Appkey"',
                'X-WSSE: UsernameToken Username="' . $this->appKey . '",PasswordDigest="' . $digest
                    . '",Nonce="' . $nonce . '",Created="' . $created . '"',
            ],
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

        $res = json_decode((string) $body, true);
        if (!is_array($res)) {
            throw new \RuntimeException('华为云短信响应异常：HTTP ' . $status . ' ' . mb_substr((string) $body, 0, 200));
        }
        if ((string) ($res['code'] ?? '') !== '000000') {
            throw new \RuntimeException((string) ($res['description'] ?? '发送失败')
                . '（' . ($res['code'] ?? '') . '）');
        }

        $msgId = (string) ($res['result'][0]['smsMsgId'] ?? '');

        return 'huawei smsMsgId: ' . $msgId;
    }
}