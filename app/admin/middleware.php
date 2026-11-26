<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | admin 应用中间件
// | 顺序：登录校验 → 演示模式拦截 → 权限节点校验 → 表单令牌（防重复提交） → 敏感词过滤 → 操作日志
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    \app\common\middleware\AdminAuth::class,
    \app\common\middleware\DemoGuard::class,
    \app\common\middleware\Permission::class,
    \app\common\middleware\FormToken::class,
    \app\common\middleware\SensitiveFilter::class,
    \app\common\middleware\OperationLog::class,
];
