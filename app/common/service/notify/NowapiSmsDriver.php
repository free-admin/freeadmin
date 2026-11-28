<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin NowAPI 短信驱动（表单接口，不依赖 SDK）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * NowAPI 短信驱动
 * 调用 https://sapi.k780.com/（app=sms.send）
 * 模板 ID 由调用方通过 $scene 传入，模板参数按 key=value 拼接为 tplParam
 */
class NowapiSmsDriver implements SmsDriverInterface
{
    /** 接口地址 */
    protected const ENDPOINT = 'https://sapi.k780.com/';

    /**
     * @param string $appKey 应用 AppKey
     * @param string $sign   接口签名 sign（读取时已解密）
     */
    public function __construct(
        protected string $appKey,
        protected string $sign
    ) {
    }

    /**
     * 发送短信
     * @param string $mobile
     * @param string $content 短信内容（模板驱动不使用，仅记录）
     * @param array  $params  模板参数，如 ['code' => '1234']
     * @param string $scene   模板 ID
     * @return string
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string
    {
        if ($this->appKey === '' || $this->sign === '') {
            throw new \RuntimeException('NowAPI 短信未配置 AppKey / 签名');
        }
        if ($scene === '') {
            throw new \RuntimeException('NowAPI 短信需要模板 ID（测试发送时填写在“场景/模板”中）');
        }

        $form = [
            'app'      => 'sms.send',
            'tplId'    => $scene,
            'tplParam' => http_build_query($params),
            'phone'    => $mobile,
            'appkey'   => $this->appKey,
            'sign'     => $this->sign,
            'format'   => 'json',
        ];

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($form),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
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
            throw new \RuntimeException('NowAPI 响应异常：HTTP ' . $status . ' ' . mb_substr((string) $body, 0, 200));
        }

        if ((string) ($res['success'] ?? '') !== '1') {
            throw new \RuntimeException((string) ($res['msg'] ?? '发送失败'));
        }

        $result = (array) ($res['result'] ?? []);
        if (isset($result['status']) && (string) $result['status'] !== 'OK') {
            throw new \RuntimeException((string) ($result['info'] ?? '发送失败')
                . '（' . $result['status'] . '）');
        }

        return 'nowapi smsid: ' . (string) ($result['smsid'] ?? '');
    }
}