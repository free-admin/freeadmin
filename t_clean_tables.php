<?php
// 临时：清理测试安装产生的 fa_ 前缀数据表（create_time 证实为本次安装产物）
require __DIR__ . '/vendor/autoload.php';

$app = new \think\App();
$app->initialize();

$tables = \think\facade\Db::query('SHOW TABLES');
$list = [];
foreach ($tables as $row) {
    $name = (string) array_values($row)[0];
    if (str_starts_with($name, 'fa_') || str_starts_with($name, 'zt_')) {
        $list[] = $name;
    }
}
echo '待删除表数：' . count($list) . PHP_EOL;
\think\facade\Db::execute('SET FOREIGN_KEY_CHECKS=0');
foreach ($list as $name) {
    try {
        \think\facade\Db::execute('DROP TABLE IF EXISTS `' . $name . '`');
    } catch (\Throwable $e) {
        echo '删除失败 ' . $name . '：' . $e->getMessage() . PHP_EOL;
    }
}
\think\facade\Db::execute('SET FOREIGN_KEY_CHECKS=1');

$left = \think\facade\Db::query('SHOW TABLES');
echo '清理后剩余表数：' . count($left) . PHP_EOL;