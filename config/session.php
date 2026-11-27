<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 会话配置（空闲 2 小时自动退出）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // session 名
    'name'        => 'FREEADMINSESSID',
    // 驱动类型：file / redis / cache
    'type'        => env('session.type', 'file'),
    // 全局有效期（秒）
    'expire'      => (int) env('session.expire', 7200),
    // 是否自动开启会话
    'auto_start'  => true,
    // 数据前缀
    'prefix'      => '',
    // 存储目录（file 驱动）
    // 必须固定：多应用模式下 runtime_path() 会在解析应用后切到 runtime/{应用}/，
    // 留空会导致各应用会话分目录存储而无法互通（此处取项目 runtime 根）
    'path'        => env('session.path', rtrim(runtime_path(), '/\\') . DIRECTORY_SEPARATOR . 'session'),
    // 存储连接（redis / cache 驱动）
    'store'       => '',
];
