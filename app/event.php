<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 事件定义
// +----------------------------------------------------------------------

declare(strict_types=1);

use think\event\HttpEnd;

return [
    'listen' => [
        // 请求完全结束后（响应已发送给客户端）统一落库操作日志与接口日志，
        // 使日志写入不占用主流程耗时；失败仅在 LogService 内部降级为文件日志。
        HttpEnd::class => [\app\common\listener\HttpEndListener::class],
    ],
];
