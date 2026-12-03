<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | admin 应用插件相关路由
// | 契约固定回调地址：/admin/plugin/oauth/callback（think-multi-app 已剥离 admin 前缀）
// +----------------------------------------------------------------------

declare(strict_types=1);

use think\facade\Route;

// 云登录 OAuth 回调（授权码 + PKCE）
Route::get('plugin/oauth/callback', 'PluginCloud/oauth');
