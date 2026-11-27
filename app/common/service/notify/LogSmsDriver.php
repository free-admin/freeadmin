<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 日志短信驱动（调试用，不真正发送）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 日志短信驱动
 * 将发送内容追加写入 runtime/sms/sms-YYYYMMDD.log，便于本地联调
 */
class LogSmsDriver implements SmsDriverInterface
{
    /**
     * 写入运行日志并视为发送成功
     * @param string $mobile
     * @param string $content
     * @param array  $params
     * @param string $scene
     * @return string
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string
    {
        $dir = runtime_path() . 'sms';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = sprintf(
            "[%s] %s scene=%s params=%s content=%s\n",
            date('Y-m-d H:i:s'),
            $mobile,
            $scene,
            json_encode($params, JSON_UNESCAPED_UNICODE),
            $content
        );
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'sms-' . date('Ymd') . '.log', $line, FILE_APPEND | LOCK_EX);

        return 'log driver: 已写入运行日志';
    }
}