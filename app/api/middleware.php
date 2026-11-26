<?php
// +----------------------------------------------------------------------
// | api 应用中间件（与后台完全隔离，不使用 Session 登录态）
// | 顺序：跨域 → 接口日志 → 加解密与签名 → Token 鉴权
// | 说明：需求文档中的 RateLimit（接口限流）属于明确禁止实现项，故不注册
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    \app\common\middleware\CrossDomain::class,
    \app\common\middleware\ApiLog::class,
    \app\common\middleware\ApiCrypt::class,
    \app\common\middleware\ApiAuth::class,
];
