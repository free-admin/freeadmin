<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin Cookie 配置
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // cookie 保存时间（0 为会话级）
    'expire'    => 0,
    // cookie 保存路径
    'path'      => '/',
    // cookie 有效域名
    'domain'    => '',
    // 是否启用 mm 时间戳加密
    'prefix'    => '',
    // httponly 设置
    'httponly'  => true,
    // 是否使用 secure
    'secure'    => false,
    // SameSite 设置
    'samesite'  => 'Lax',
];
