<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 应用配置（多应用模式）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 应用命名空间（多应用下必须留空：think-multi-app 会按 app\{应用名} 逐请求设置，
    // 一旦写死会导致控制器解析为 app\controller\Xxx 而全部 404）
    'app_namespace'    => '',

    // 默认应用（URL 中不带应用名时访问 admin）
    'default_app'      => env('default_app', 'admin'),

    // 默认时区
    'default_timezone' => env('app.default_timezone', 'Asia/Shanghai'),

    // 应用映射（安全需要，禁止外部通过别名访问）
    'app_map'          => [],

    // 域名绑定
    'domain_bind'      => [],

    // 禁止通过 URL 直接访问的应用（common 为公共层，不可对外）
    'deny_app_list'    => ['common'],

    // 异常页面的模板文件
    'exception_tmpl'   => app()->getThinkPath() . 'tpl/think_exception.tpl',

    // 非调试模式下展示给用户的错误信息
    'error_message'    => '系统繁忙，请稍后重试',

    // 是否显示详细错误信息（由 .env 中 APP_DEBUG 控制）
    'show_error_msg'   => env('app_debug', false),
];
