<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | api 应用中间件（与后台完全隔离，不使用 Session 登录态）
// | 顺序：跨域 → 接口日志 → 限流 → 加解密与签名 → 敏感词过滤 → Token 鉴权 → 演示模式拦截
// | 说明：限流阈值与开关见「系统设置 - 接口设置」（api_rate_limit / api_rate_max / api_rate_window）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    \app\common\middleware\CrossDomain::class,
    \app\common\middleware\ApiLog::class,
    \app\common\middleware\RateLimit::class,
    \app\common\middleware\ApiCrypt::class,
    \app\common\middleware\SensitiveFilter::class,
    \app\common\middleware\ApiAuth::class,
    \app\common\middleware\DemoGuard::class,
];
