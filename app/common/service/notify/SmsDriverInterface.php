<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 短信驱动接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * 短信驱动契约
 * 实现类通过 SmsService 统一装配配置并记录 fa_sms_log
 * 模板驱动下 $scene 为模板 ID/CODE，$params 按顺序填入模板占位符
 */
interface SmsDriverInterface
{
    /**
     * 发送短信
     * @param string $mobile  接收手机号
     * @param string $content 短信内容（日志驱动直接输出；模板驱动可作为兜底）
     * @param array  $params  模板参数（如 ['code' => '1234']）
     * @param string $scene   业务场景，模板驱动下即模板 ID/CODE
     * @return string 网关返回摘要（写入日志）
     * @throws \RuntimeException 发送失败
     */
    public function send(string $mobile, string $content, array $params = [], string $scene = ''): string;
}