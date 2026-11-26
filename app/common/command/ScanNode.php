<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:node 权限节点扫描
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\model\AuthNode;
use app\common\model\RoleNode;
use app\common\service\NodeService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 权限节点扫描命令
 * 扫描各应用控制器上的 #[AuthNode] 注解，同步写入 fa_auth_node
 * 用法：
 *   php think freeadmin:node                 扫描全部应用
 *   php think freeadmin:node --app=admin     仅扫描 admin 应用
 *   php think freeadmin:node --list=1        只列出现有节点，不写库
 *   php think freeadmin:node --clean=1       扫描后物理删除失效节点
 */
class ScanNode extends Command
{
    protected function configure(): void
    {
        $this->setName('freeadmin:node')
            ->addOption('app', 'a', Option::VALUE_OPTIONAL, '要扫描的应用名，* 表示全部应用', '*')
            ->addOption('list', 'l', Option::VALUE_NONE, '仅列出数据库中的节点，不执行扫描')
            ->addOption('clean', 'c', Option::VALUE_OPTIONAL, '扫描后物理删除 status=0 的失效节点，1=删除', '0')
            ->setDescription('扫描控制器上的 #[AuthNode] 注解并同步权限节点');
    }

    protected function execute(Input $input, Output $output): int
    {
        $app = trim((string) $input->getOption('app'));
        if ($app === '') {
            $app = '*';
        }

        if ($input->getOption('list')) {
            return $this->showList($output, $app);
        }

        $output->writeln('<info>开始扫描权限节点，目标应用：' . $app . '</info>');
        $result = NodeService::scan($app);

        $output->writeln('<comment>新增节点：' . $result['add'] . ' 个</comment>');
        $output->writeln('<comment>更新节点：' . $result['update'] . ' 个</comment>');
        $output->writeln('<comment>重新启用：' . $result['enable'] . ' 个</comment>');
        $output->writeln('<comment>无变化：' . $result['none'] . ' 个</comment>');
        $output->writeln('<comment>失效节点：' . $result['disable'] . ' 个</comment>');
        foreach ($result['apps'] as $name => $count) {
            $output->writeln('  - ' . $name . '：' . $count . ' 个控制器方法');
        }
        foreach ($result['errors'] as $error) {
            $output->writeln('<error>  ! 控制器加载失败已跳过：' . $error . '</error>');
        }

        if ((string) $input->getOption('clean') === '1') {
            $output->writeln('<comment>清理失效节点：' . $this->clean($app) . ' 个</comment>');
        }

        NodeService::clearCache();
        $output->writeln('<info>节点扫描完成，权限缓存已清理。</info>');

        return 0;
    }

    /**
     * 物理删除失效节点（status=0），并清理角色节点关联
     * @param string $app
     * @return int
     */
    protected function clean(string $app): int
    {
        $query = AuthNode::where('status', 0);
        if ($app !== '*') {
            $query->where('app', $app);
        }
        $ids    = $query->column('id');
        if ($ids === []) {
            return 0;
        }
        RoleNode::whereIn('node_id', $ids)->delete();
        AuthNode::destroy($ids);

        return count($ids);
    }

    /**
     * 列出节点（按应用、控制器分组）
     * @param Output $output
     * @param string $app
     * @return int
     */
    protected function showList(Output $output, string $app): int
    {
        $list = NodeService::nodeList($app === '*' ? '' : $app);
        if ($list === []) {
            $output->writeln('<comment>暂无权限节点，请先执行 php think freeadmin:node</comment>');
            return 0;
        }
        $output->writeln('<info>权限节点列表（共 ' . count($list) . ' 个）</info>');
        foreach ($list as $row) {
            $state = (int) $row['status'] === 1 ? '启用' : '失效';
            $output->writeln(sprintf(
                '  [%s] %-14s %-10s %-16s %s',
                $state,
                (string) $row['app'],
                (string) $row['controller'],
                (string) $row['action'],
                (string) $row['title']
            ));
        }
        return 0;
    }
}
