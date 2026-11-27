<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 请求结束监听器（响应发送后异步落库日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\listener;

use app\common\service\ApiService;
use app\common\service\LogService;
use think\event\HttpEnd;

/**
 * HttpEnd 监听器
 * 响应已经发送给客户端之后触发，把请求期间缓存的
 * 操作日志 / 接口日志在这里批量写入，保证不阻塞主流程。
 */
class HttpEndListener
{
    /**
     * @param HttpEnd $event
     * @return void
     */
    public function handle(HttpEnd $event): void
    {
        // 操作日志与登录日志批量写库（内部 try/catch，失败只记文件日志）
        LogService::flush();
        // API 接口日志批量写库
        ApiService::flush();
    }
}
