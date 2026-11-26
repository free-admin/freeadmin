<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 中间件配置（别名 / 执行优先级）
// | 全局中间件注册位置是 app/middleware.php，本文件不做注册
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 中间件别名：路由与控制器中可用别名引用
    'alias'    => [
        'install.check'   => \app\common\middleware\InstallCheck::class,
        'session.init'    => \think\middleware\SessionInit::class,
        'admin.auth'      => \app\common\middleware\AdminAuth::class,
        'permission'      => \app\common\middleware\Permission::class,
        'form.token'      => \app\common\middleware\FormToken::class,
        'operation.log'   => \app\common\middleware\OperationLog::class,
        'api.log'         => \app\common\middleware\ApiLog::class,
        'api.crypt'       => \app\common\middleware\ApiCrypt::class,
        'api.auth'        => \app\common\middleware\ApiAuth::class,
        'cross.domain'    => \app\common\middleware\CrossDomain::class,
    ],

    // 执行优先级：靠前的先进入（外层），未列出的保持声明顺序并排在最后
    'priority' => [
        \app\common\middleware\InstallCheck::class,
        \think\middleware\SessionInit::class,
        \app\common\middleware\CrossDomain::class,
        \app\common\middleware\AdminAuth::class,
        \app\common\middleware\Permission::class,
        \app\common\middleware\FormToken::class,
        \app\common\middleware\ApiLog::class,
        \app\common\middleware\ApiCrypt::class,
        \app\common\middleware\ApiAuth::class,
        \app\common\middleware\OperationLog::class,
    ],
];
