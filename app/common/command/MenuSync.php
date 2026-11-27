<?php
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:menu 后台菜单增量同步
// | 作者：赵建闯 邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\service\NodeService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * 菜单增量同步命令
 * 安装种子只在全新安装时执行；已安装环境升级后执行本命令，
 * 可把 database/seeds/menu.php 中新增的菜单/按钮幂等补插到 fa_menu。
 * 用法：
 *   php think freeadmin:menu                补插缺失菜单并扫描权限节点
 *   php think freeadmin:menu --dry=1        仅预览将新增的菜单，不写库
 *   php think freeadmin:menu --nodes=0      只同步菜单，不扫描节点
 */
class MenuSync extends Command
{
    protected function configure(): void
    {
        $this->setName('freeadmin:menu')
            ->addOption('dry', '', Option::VALUE_OPTIONAL, '1=仅预览不写库', '0')
            ->addOption('nodes', '', Option::VALUE_OPTIONAL, '1=同步后扫描权限节点', '1')
            ->setDescription('增量同步 database/seeds/menu.php 中的后台菜单到数据库');
    }

    protected function execute(Input $input, Output $output): int
    {
        $file = root_path() . 'database' . DIRECTORY_SEPARATOR . 'seeds' . DIRECTORY_SEPARATOR . 'menu.php';
        if (!is_file($file)) {
            $output->writeln('<error>未找到 seeds/menu.php：' . $file . '</error>');
            return 1;
        }

        $rows = (array) include $file;
        $dry  = (string) $input->getOption('dry') === '1';

        $output->writeln('<info>开始同步后台菜单' . ($dry ? '（预览模式，不写库）' : '') . '……</info>');
        [$add, $skip] = $this->merge($rows, 0, $dry);
        $output->writeln('<comment>新增菜单：' . $add . ' 条，已存在跳过：' . $skip . ' 条</comment>');

        if ($dry) {
            $output->writeln('<info>预览结束；去掉 --dry=1 即写入数据库。</info>');
            return 0;
        }

        if ((string) $input->getOption('nodes') === '1') {
            $result = NodeService::scan('*');
            NodeService::clearCache();
            $output->writeln('<comment>权限节点：新增 ' . $result['add'] . ' 个，更新 ' . $result['update'] . ' 个，启用 ' . $result['enable'] . ' 个</comment>');
            foreach ($result['errors'] as $error) {
                $output->writeln('<error>  ! 控制器加载失败已跳过：' . $error . '</error>');
            }
        }

        $output->writeln('<info>菜单同步完成，刷新后台页面即可看到新增菜单。</info>');
        return 0;
    }

    /**
     * 递归合并菜单（幂等：有 node_sign 按 node_sign+标题判重，目录按父级+标题判重）
     * @param array $rows
     * @param int   $pid
     * @param bool  $dry
     * @return array{0:int,1:int} [新增数, 跳过数]
     */
    protected function merge(array $rows, int $pid, bool $dry): array
    {
        $now  = time();
        $add  = 0;
        $skip = 0;
        foreach ($rows as $row) {
            $children = (array) ($row['children'] ?? []);
            unset($row['children']);

            $sign  = (string) ($row['node_sign'] ?? '');
            $title = (string) ($row['title'] ?? '');
            $old   = $sign !== ''
                ? Db::name('menu')->where('node_sign', '=', $sign)->where('title', '=', $title)->find()
                : Db::name('menu')->where('pid', '=', $pid)->where('title', '=', $title)->where('node_sign', '=', '')->find();

            if ($old !== null) {
                $menuId = (int) $old['id'];
                $skip++;
            } elseif ($dry) {
                $menuId = 0;
                $add++;
            } else {
                $row['pid']         = $pid;
                $row['create_time'] = $now;
                $row['update_time'] = $now;
                $menuId             = (int) Db::name('menu')->insertGetId($row);
                $add++;
            }

            if ($children !== []) {
                [$childAdd, $childSkip] = $this->merge($children, $menuId, $dry);
                $add  += $childAdd;
                $skip += $childSkip;
            }
        }
        return [$add, $skip];
    }
}