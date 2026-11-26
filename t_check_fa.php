<?php
// 临时：确认 fa_ 表为本次安装产物（验证后随清理删除）
require __DIR__ . '/vendor/autoload.php';

$app = new \think\App();
$app->initialize();

$rows = \think\facade\Db::query('select id, username, create_time, last_login_time from fa_admin');
echo 'fa_admin 行数：' . count($rows) . PHP_EOL;
echo json_encode($rows, JSON_UNESCAPED_UNICODE) . PHP_EOL;
$menu = \think\facade\Db::query('select count(*) as c from fa_menu');
echo 'fa_menu 行数：' . (int) array_values($menu[0])[0] . PHP_EOL;