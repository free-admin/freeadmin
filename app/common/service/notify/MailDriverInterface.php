<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 邮件驱动接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 邮件驱动契约
 * 实现类通过 MailService 统一装配配置并记录 fa_mail_log
 */
interface MailDriverInterface
{
    /**
     * 发送 HTML 邮件
     * @param string $to      收件人邮箱
     * @param string $subject 邮件主题
     * @param string $html    正文（HTML）
     * @return string 发送结果摘要（写入日志）
     * @throws \RuntimeException 发送失败
     */
    public function send(string $to, string $subject, string $html): string;
}