<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 日志邮件驱动（调试用，不真正发送）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 日志邮件驱动
 * 将邮件内容追加写入 runtime/mail/mail-YYYYMMDD.log，便于本地联调
 */
class LogMailDriver implements MailDriverInterface
{
    /**
     * 写入运行日志并视为发送成功
     * @param string $to
     * @param string $subject
     * @param string $html
     * @return string
     */
    public function send(string $to, string $subject, string $html): string
    {
        $dir = runtime_path() . 'mail';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = sprintf(
            "[%s] to=%s subject=%s\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $to,
            $subject,
            str_repeat('-', 60),
            $html
        );
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'mail-' . date('Ymd') . '.log', $line, FILE_APPEND | LOCK_EX);

        return 'log driver: 已写入运行日志';
    }
}