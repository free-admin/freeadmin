<?php
// 临时：查看 fa_ 表创建时间，判断是否本次安装产物
require __DIR__ . '/vendor/autoload.php';

$app = new \think\App();
$app->initialize();

$db = (string) config('database.connections.mysql.database');
$rows = \think\facade\Db::query(
    'select table_name, create_time from information_schema.tables where table_schema = ? and table_name like ? order by create_time',
    [$db, 'fa\_%']
);
foreach ($rows as $r) {
    $v = array_values($r);
    echo $v[0] . '  ' . $v[1] . PHP_EOL;
}