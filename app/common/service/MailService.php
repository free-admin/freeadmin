<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 邮件服务（驱动装配 + 发送 + 日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\MailLog;
use app\common\service\notify\LogMailDriver;
use app\common\service\notify\MailDriverInterface;
use app\common\service\notify\SmtpMailDriver;

/**
 * 邮件服务
 * 配置来源：系统配置 → 邮件设置（mail_host/mail_port/mail_secure/mail_user/mail_pass/mail_from/mail_from_name）
 * 配置了 SMTP 主机走 SMTP，未配置时退回日志驱动便于本地调试
 */
class MailService
{
    /** 可用驱动 */
    public const DRIVERS = [
        'log'  => '日志（调试）',
        'smtp' => 'SMTP 邮件',
    ];

    /**
     * 当前驱动标识（以是否配置 SMTP 主机为准）
     * @return string
     */
    public static function driverName(): string
    {
        return trim((string) ConfigService::get('mail_host', '')) !== '' ? 'smtp' : 'log';
    }

    /**
     * 发送邮件并记录日志
     * @param string $to      收件人
     * @param string $subject 主题
     * @param string $html    正文（HTML）
     * @param string $scene   业务场景
     * @param int    $adminId 操作人
     * @return array{status:int,error:string,id:int}
     */
    public static function send(string $to, string $subject, string $html, string $scene = '', int $adminId = 0): array
    {
        $to      = trim($to);
        $subject = trim($subject);
        $scene   = trim($scene);

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::record($to, $subject, $scene, $html, 0, '收件人邮箱格式不正确', $adminId);
        }
        if ($subject === '') {
            return self::record($to, $subject, $scene, $html, 0, '邮件主题不能为空', $adminId);
        }
        if (trim($html) === '') {
            return self::record($to, $subject, $scene, $html, 0, '邮件内容不能为空', $adminId);
        }

        try {
            self::driver()->send($to, $subject, $html);

            return self::record($to, $subject, $scene, $html, 1, '', $adminId);
        } catch (\Throwable $e) {
            return self::record($to, $subject, $scene, $html, 0, $e->getMessage(), $adminId);
        }
    }

    /**
     * 装配驱动
     * @return MailDriverInterface
     */
    protected static function driver(): MailDriverInterface
    {
        $host = trim((string) ConfigService::get('mail_host', ''));
        if ($host === '') {
            return new LogMailDriver();
        }

        return new SmtpMailDriver(
            $host,
            (int) ConfigService::get('mail_port', 465),
            (string) ConfigService::get('mail_secure', 'ssl'),
            (string) ConfigService::get('mail_user', ''),
            ConfigService::getSecret('mail_pass'),
            (string) ConfigService::get('mail_from', ''),
            (string) ConfigService::get('mail_from_name', '')
        );
    }

    /**
     * 写入发送日志
     * @return array{status:int,error:string,id:int}
     */
    protected static function record(string $to, string $subject, string $scene, string $html, int $status, string $error, int $adminId): array
    {
        $log = MailLog::create([
            'to_addr'  => mb_substr($to, 0, 255),
            'subject'  => mb_substr($subject, 0, 255),
            'scene'    => mb_substr($scene, 0, 50),
            'content'  => $html,
            'status'   => $status,
            'error'    => mb_substr($error, 0, 500),
            'admin_id' => $adminId,
        ]);

        return ['status' => $status, 'error' => $error, 'id' => (int) $log->id];
    }
}