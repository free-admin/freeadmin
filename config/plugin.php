<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件体系配置（仅插件版）
// | 契约真源：freeadmin_service/docs/plugin-spec.md、openapi.yaml
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 云服务地址（如 https://service.example.com，不带末尾斜杠）
    'service_url' => env('plugin.service_url', ''),

    // HTTP 请求设置（云服务调用）
    'http' => [
        'timeout'    => 15,
        'connect'    => 10,
        'verify_ssl' => (bool) env('plugin.http_verify_ssl', true),
        'user_agent' => 'FreeAdmin-Plugin-Client/1.0',
    ],

    // 云登录 OAuth（授权码 + PKCE 为主，账号密码直连为备选）
    'oauth' => [
        'client_id'     => 'freeadmin_plugin',
        'redirect_path' => '/admin/plugin/oauth/callback',
        'scopes'        => 'plugin.read plugin.buy license.read',
        'state_session' => 'plugin_oauth_state',
        'verifier_session' => 'plugin_oauth_verifier',
    ],

    // 插件安装目录（相对项目根目录）
    'directory' => 'plugins',

    // 安装包安全限制（plugin-spec §9）
    'limits' => [
        // 安装包大小上限 50MB
        'package_size' => 50 * 1024 * 1024,
        // 单文件解压上限 10MB
        'file_size'    => 10 * 1024 * 1024,
        // 包内文件数上限
        'file_count'   => 5000,
        // 允许的文件扩展名
        'extensions'   => [
            'php', 'js', 'css', 'html', 'htm', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico',
            'json', 'sql', 'md', 'txt', 'woff', 'woff2', 'ttf', 'eot', 'map',
        ],
    ],

    // 核心事件白名单：插件 hooks 声明中出现白名单之外的事件，订阅无效
    // 命名规范：{模块}.{动作}.{时机}
    'hooks' => [
        'admin.login.after',
        'admin.logout.after',
        'plugin.installed',
        'plugin.enabled',
        'plugin.disabled',
        'plugin.upgraded',
        'plugin.uninstalled',
    ],

    // 云账号相关配置在 fa_config 中的键（云 token 加密存储，仅存服务端）
    'config_keys' => [
        'site_id'       => 'plugin_site_id',
        'site_domain'   => 'plugin_site_domain',
        'access_token'  => 'plugin_cloud_access_token',
        'refresh_token' => 'plugin_cloud_refresh_token',
        'token_expires' => 'plugin_cloud_token_expires',
        'cloud_user'    => 'plugin_cloud_user',
    ],
];
