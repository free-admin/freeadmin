<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 全局中间件定义（对所有应用生效，按数组顺序执行）
// | 注意：ThinkPHP8 的全局中间件只从本文件读取；
// |       config/middleware.php 仅用于中间件别名与优先级配置
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 安装状态检查：系统未安装时自动跳转安装向导，必须最先执行
    \app\common\middleware\InstallCheck::class,
    // Session 初始化：后台登录态、验证码、表单令牌均依赖
    \think\middleware\SessionInit::class,
];
