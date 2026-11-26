<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | install 应用路由定义
// | think-multi-app 已把应用名 install 从 pathinfo 中剥离，
// | 因此此处的规则均不含 install 前缀（对外地址形如 /install/dbtest）
// | 根地址 /install 由自动路由解析到 Index::index
// +----------------------------------------------------------------------

declare(strict_types=1);

use think\facade\Route;

// 环境复检（GET 便于命令行自测，页面内以 POST 提交）
Route::rule('env', 'index/env');
// 数据库连通性检测
Route::rule('dbtest', 'index/dbtest');
// 执行安装（控制器内强制要求 POST）
Route::rule('run', 'index/run');
// 清空旧表重装（控制器内强制 POST，并校验开关 + 会话令牌 + 确认串）
Route::rule('reinstall', 'index/reinstall');
