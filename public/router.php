<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | PHP 内置服务器调试入口（仅用于本地快速自测，生产环境请使用 Nginx/Apache）
// | 用法：php -S 127.0.0.1:8000 -t public public/router.php
// | 规则：静态文件交给内置服务器，其余请求交给 index.php
// +----------------------------------------------------------------------

declare(strict_types=1);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $path);

if ($path !== '/' && $path !== '' && is_file($file)) {
    // 静态资源交给内置服务器输出
    return false;
}

require __DIR__ . '/index.php';
