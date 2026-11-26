<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:crontab 定时任务执行器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\service\CrontabService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 定时任务执行器
 * 用法：
 *   php think freeadmin:crontab                  常驻轮询，每 30 秒扫描一次
 *   php think freeadmin:crontab --once=1         只执行一轮后退出（适合系统 crontab 每分钟调用）
 *   php think freeadmin:crontab --interval=10     调整轮询间隔（秒，最小 10）
 */
class CrontabRun extends Command
{
    protected function configure(): void
    {
        $this->setName('freeadmin:crontab')
            ->addOption('once', 'o', Option::VALUE_OPTIONAL, '只执行一轮，1=开启', '0')
            ->addOption('interval', 'i', Option::VALUE_OPTIONAL, '轮询间隔（秒），最小 10', '30')
            ->setDescription('执行到期的定时任务');
    }

    protected function execute(Input $input, Output $output): int
    {
        $once     = (string) $input->getOption('once') === '1';
        $interval = max(10, (int) $input->getOption('interval'));

        do {
            $tasks = CrontabService::due(20);
            if ($tasks === []) {
                if ($once) {
                    $output->writeln('<comment>当前没有到期任务</comment>');
                }
            }
            foreach ($tasks as $task) {
                $result = CrontabService::runTask($task);
                $line   = sprintf(
                    '[%s] #%d %s => %s（%d ms）',
                    date('Y-m-d H:i:s'),
                    (int) $task['id'],
                    (string) $task['name'],
                    $result['status'] === 1 ? '成功' : '失败',
                    $result['duration']
                );
                $output->writeln($result['status'] === 1 ? '<info>' . $line . '</info>' : '<error>' . $line . '</error>');
                if ($result['status'] !== 1) {
                    $output->writeln('<error>  ' . mb_substr($result['output'], 0, 500) . '</error>');
                }
            }
            if (!$once) {
                sleep($interval);
            }
        } while (!$once);

        return 0;
    }
}