<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:region 省市区数据导入
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\service\RegionService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 省市区导入命令
 * 内置 database/data/region.csv 已包含全国省、市、区县（含港澳台，3800+ 条），
 * 安装时会自动导入；本命令用于手动补齐、更新或替换为自定义数据。
 * 用法：
 *   php think freeadmin:region                              导入 database/data/region.csv
 *   php think freeadmin:region --file=d:/region.csv         指定 CSV（code,name,parent_code[,sort]）
 *   php think freeadmin:region --file=d:/region.csv --truncate=1  清空后重建
 */
class RegionImport extends Command
{
    protected function configure(): void
    {
        $this->setName('freeadmin:region')
            ->addOption('file', 'f', Option::VALUE_OPTIONAL, 'CSV 文件路径，默认 database/data/region.csv', '')
            ->addOption('truncate', 't', Option::VALUE_OPTIONAL, '导入前清空 fa_region，1=清空', '0')
            ->setDescription('导入省市区数据（CSV：code,name,parent_code[,sort]）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $file = trim((string) $input->getOption('file'));
        if ($file === '') {
            $file = $this->app->getRootPath() . 'database' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'region.csv';
        }
        $truncate = (string) $input->getOption('truncate') === '1';

        $output->writeln('<info>开始导入区域数据：' . $file . '</info>');
        if ($truncate) {
            $output->writeln('<comment>已开启清空重建，将先删除 fa_region 现有数据</comment>');
        }

        $result = RegionService::import($file, $truncate);

        $output->writeln('<comment>解析总数：' . $result['total'] . ' 条</comment>');
        $output->writeln('<comment>新增：' . $result['created'] . ' 条</comment>');
        $output->writeln('<comment>更新：' . $result['updated'] . ' 条</comment>');
        $output->writeln('<comment>跳过：' . $result['skipped'] . ' 条</comment>');
        foreach ($result['errors'] as $error) {
            $output->writeln('<error>  ! ' . $error . '</error>');
        }
        $output->writeln('<info>区域数据导入完成。</info>');

        return 0;
    }
}