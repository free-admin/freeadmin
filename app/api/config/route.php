<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | api 应用路由配置（由 think-multi-app 在加载应用时合并到全局 route 配置）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 强制使用路由：未在 app/api/route/app.php 注册的地址一律 404
    // 作用是屏蔽默认 URL 调度带来的 /api/{controller}/{action} 旁路，
    // 保证接口只能通过文档约定的 /api/v1/{controller}/{action} 访问
    'url_route_must' => true,
    // 路由完全匹配，避免 /api/v1/user/list/extra 这类多余后缀命中规则
    'route_complete_match' => true,
];
