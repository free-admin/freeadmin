<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 短信服务（驱动装配 + 发送 + 日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\SmsLog;
use app\common\service\notify\AliyunSmsDriver;
use app\common\service\notify\HuaweiSmsDriver;
use app\common\service\notify\JdSmsDriver;
use app\common\service\notify\LogSmsDriver;
use app\common\service\notify\NowapiSmsDriver;
use app\common\service\notify\SmsDriverInterface;
use app\common\service\notify\TencentSmsDriver;

/**
 * 短信服务
 * 配置来源：系统配置 → 短信设置（sms_driver/sms_sign/sms_{厂商}_*）
 * 每次发送均写入 fa_sms_log，业务代码只需调用 send()
 */
class SmsService
{
    /** 可用驱动 */
    public const DRIVERS = [
        'log'     => '日志（调试）',
        'aliyun'  => '阿里云短信',
        'tencent' => '腾讯云短信',
        'huawei'  => '华为云短信',
        'jd'      => '京东云短信',
        'nowapi'  => 'NowAPI 短信',
    ];

    /**
     * 当前驱动标识
     * @return string
     */
    public static function driverName(): string
    {
        $name = (string) ConfigService::get('sms_driver', 'aliyun');

        return isset(self::DRIVERS[$name]) ? $name : 'aliyun';
    }

    /**
     * 中国大陆手机号校验
     * @param string $mobile
     * @return bool
     */
    public static function isValidMobile(string $mobile): bool
    {
        return (bool) preg_match('/^1[3-9]\d{9}$/', $mobile);
    }

    /**
     * 发送短信并记录日志
     * @param string $mobile  接收手机号
     * @param string $content 短信内容（日志驱动直出；模板驱动可留空）
     * @param string $scene   业务场景，模板驱动下即模板 ID/CODE
     * @param array  $params  模板参数
     * @param int    $adminId 操作人
     * @return array{status:int,result:string,id:int}
     */
    public static function send(string $mobile, string $content, string $scene = '', array $params = [], int $adminId = 0): array
    {
        $mobile = trim($mobile);
        $scene  = trim($scene);
        $driver = self::driverName();

        if (!self::isValidMobile($mobile)) {
            return self::record($mobile, $driver, $scene, $params, $content, 0, '手机号格式不正确', $adminId);
        }
        // 日志驱动直发内容；模板驱动必须提供模板 ID/CODE（scene）
        if ($driver === 'log') {
            if (trim($content) === '') {
                return self::record($mobile, $driver, $scene, $params, $content, 0, '短信内容不能为空', $adminId);
            }
        } elseif ($scene === '') {
            return self::record($mobile, $driver, $scene, $params, $content, 0, '模板驱动需填写模板 ID/CODE（场景/模板）', $adminId);
        }

        try {
            $result = self::driver($driver)->send($mobile, $content, $params, $scene);

            return self::record($mobile, $driver, $scene, $params, $content, 1, $result, $adminId);
        } catch (\Throwable $e) {
            return self::record($mobile, $driver, $scene, $params, $content, 0, $e->getMessage(), $adminId);
        }
    }

    /**
     * 按名称装配驱动
     * @param string $name
     * @return SmsDriverInterface
     */
    protected static function driver(string $name): SmsDriverInterface
    {
        return match ($name) {
            'aliyun' => new AliyunSmsDriver(
                (string) ConfigService::get('sms_aliyun_key', ''),
                ConfigService::getSecret('sms_aliyun_secret'),
                (string) ConfigService::get('sms_sign', ''),
                (string) ConfigService::get('sms_aliyun_region', 'cn-hangzhou')
            ),
            'tencent' => new TencentSmsDriver(
                (string) ConfigService::get('sms_tencent_secret_id', ''),
                ConfigService::getSecret('sms_tencent_secret_key'),
                (string) ConfigService::get('sms_tencent_app_id', ''),
                (string) ConfigService::get('sms_sign', ''),
                (string) ConfigService::get('sms_tencent_region', 'ap-guangzhou')
            ),
            'huawei' => new HuaweiSmsDriver(
                (string) ConfigService::get('sms_huawei_app_key', ''),
                ConfigService::getSecret('sms_huawei_app_secret'),
                (string) ConfigService::get('sms_huawei_channel', ''),
                (string) ConfigService::get('sms_sign', ''),
                (string) ConfigService::get('sms_huawei_endpoint', 'https://smsapi.cn-north-4.myhuaweicloud.com')
            ),
            'jd' => new JdSmsDriver(
                (string) ConfigService::get('sms_jd_access_key', ''),
                ConfigService::getSecret('sms_jd_secret_key'),
                (string) ConfigService::get('sms_jd_sign_id', ''),
                (string) ConfigService::get('sms_jd_region', 'cn-north-1')
            ),
            'nowapi' => new NowapiSmsDriver(
                (string) ConfigService::get('sms_nowapi_appkey', ''),
                ConfigService::getSecret('sms_nowapi_sign')
            ),
            default => new LogSmsDriver(),
        };
    }

    /**
     * 写入发送日志
     * @return array{status:int,result:string,id:int}
     */
    protected static function record(
        string $mobile,
        string $driver,
        string $scene,
        array $params,
        string $content,
        int $status,
        string $result,
        int $adminId
    ): array {
        $log = SmsLog::create([
            'mobile'   => $mobile,
            'driver'   => $driver,
            'scene'    => mb_substr($scene, 0, 50),
            'params'   => $params,
            'content'  => mb_substr($content, 0, 500),
            'status'   => $status,
            'result'   => mb_substr($result, 0, 500),
            'admin_id' => $adminId,
            'ip'       => self::ip(),
        ]);

        return ['status' => $status, 'result' => $result, 'id' => (int) $log->id];
    }

    /**
     * 请求来源 IP
     * @return string
     */
    protected static function ip(): string
    {
        try {
            return (string) app('request')->ip();
        } catch (\Throwable $e) {
            return '';
        }
    }
}