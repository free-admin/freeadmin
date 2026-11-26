<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 应用入口文件
// +----------------------------------------------------------------------

declare(strict_types=1);

// PHP 版本自检
if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    header('HTTP/1.1 500 Service Unavailable');
    header('Content-Type: text/html; charset=utf-8');
    echo 'FreeAdmin 需要 PHP >= 8.2，当前 PHP 版本为 ' . PHP_VERSION;
    exit;
}

// 加载 Composer 自动加载
require __DIR__ . '/../vendor/autoload.php';

// 执行 HTTP 请求
// run() 生成响应 → send() 输出到客户端 → end() 触发 HttpEnd（会话落盘、日志写入等收尾工作）
$app  = new think\App();
$http = $app->http;

$response = $http->run();
$response->send();
$http->end($response);
