<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 路由配置
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // pathinfo 分隔符
    'pathinfo_depr'         => '/',
    // URL 伪静态后缀
    'url_html_suffix'       => 'html',
    // URL 普通参数分隔符
    'url_param_type'        => 0,
    // 是否开启路由延迟解析
    'url_lazy_route'        => false,
    // 是否强制使用路由
    'url_route_must'        => false,
    // 合并路由规则
    'route_rule_merge'      => false,
    // 路由是否完全匹配
    'route_complete_match'  => false,
    // 访问控制器层名称
    'controller_layer'      => 'controller',
    // 空控制器名
    'empty_controller'      => 'Error',
    // 是否使用控制器后缀
    'controller_suffix'     => false,
    // 默认的控制方法
    'default_action'        => 'index',
    // 默认的请求缓存规则
    'request_cache_key'     => false,
    // 请求缓存有效期
    'request_cache_expire'  => null,
    // 参数排序设置
    'request_cache_sort'    => 'key',
    // 是否自动加载子目录控制器
    'controller_auto_search' => false,
    // 默认中间件命名空间
    'default_middleware_namespace'   => 'app\\middleware\\',
    // 默认验证器命名空间（各应用独立 validate 目录）
    'default_validate_namespace'     => 'app\\validate\\',
    // 默认应用（多应用模式下由 think-multi-app 接管）
    'default_app'                    => env('default_app', 'admin'),
    // 禁止访问的应用列表
    'deny_app_list'                  => ['common'],
    // 应用映射
    'app_map'                        => [],
    // 域名绑定
    'domain_bind'                    => [],
];
