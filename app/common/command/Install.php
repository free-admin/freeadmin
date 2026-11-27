<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:install 一键安装
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\common\service\InstallService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 安装命令（薄壳）
 * 全部安装逻辑收敛在 app\common\service\InstallService，与在线安装向导共用一套实现，
 * 避免命令行与 Web 安装出现两套差异行为。
 * 执行内容：
 *   1) 运行环境与 PHP 扩展检测（未达最低要求直接终止）
 *   2) 若无 .env，则依据参数生成本地配置文件并写入随机安全密钥
 *   3) 校验数据库连接，必要时自动建库
 *   4) 建表：默认执行全部数据表迁移（等价 php think migrate:run）；--mode=sql 则导入 database/sql/freeadmin.sql
 *   5) 写入初始化数据（迁移模式下读 database/seeds，SQL 模式下由脚本自带，两者结果一致）
 *   5.1) 导入内置全国省市区数据（database/data/region.csv，两种建表方式统一执行）
 *   6) 创建超级管理员并扫描注册权限节点，最后写入 runtime/install.lock
 * 用法：
 *   php think freeadmin:install
 *   php think freeadmin:install --db-host=127.0.0.1 --db-name=freeadmin --db-user=root --db-pass=123456
 *   php think freeadmin:install --admin=admin --password=123456 --nick=超级管理员 --with-demo=0
 *   php think freeadmin:install --mode=sql            （用 SQL 脚本建表，不走迁移）
 *   php think freeadmin:install --force=1             （已安装时保留旧数据，幂等补齐）
 *   php think freeadmin:install --reset=1 --yes=1     （清空 FreeAdmin 数据表后全新重装，不可恢复）
 */
class Install extends Command
{
    protected function configure(): void
    {
        $this->setName('freeadmin:install')
            ->addOption('db-host', null, Option::VALUE_OPTIONAL, '数据库地址', '')
            ->addOption('db-name', null, Option::VALUE_OPTIONAL, '数据库名', '')
            ->addOption('db-user', null, Option::VALUE_OPTIONAL, '数据库账号', '')
            ->addOption('db-pass', null, Option::VALUE_OPTIONAL, '数据库密码', '')
            ->addOption('db-port', null, Option::VALUE_OPTIONAL, '数据库端口', '')
            ->addOption('prefix', null, Option::VALUE_OPTIONAL, '数据表前缀', '')
            ->addOption('admin', null, Option::VALUE_OPTIONAL, '超级管理员账号', 'admin')
            ->addOption('password', null, Option::VALUE_OPTIONAL, '超级管理员密码', '123456')
            ->addOption('nick', null, Option::VALUE_OPTIONAL, '超级管理员昵称', '超级管理员')
            ->addOption('with-demo', null, Option::VALUE_OPTIONAL, '是否写入演示字典数据（1=写入）', '1')
            ->addOption('mode', null, Option::VALUE_OPTIONAL, '建表方式：migrate=数据表迁移（默认）/ sql=导入 database/sql/freeadmin.sql', '')
            ->addOption('reset', null, Option::VALUE_OPTIONAL, '是否先清空 FreeAdmin 数据表再安装（1=清空，重装使用）', '0')
            ->addOption('yes', null, Option::VALUE_OPTIONAL, '确认清空操作（与 --reset=1 配合使用，缺失则拒绝执行）', '0')
            ->addOption('write-env', null, Option::VALUE_OPTIONAL, '是否强制回写 .env（1=强制）', '0')
            ->addOption('force', null, Option::VALUE_OPTIONAL, '已安装时是否强制继续（1=强制，保留旧数据幂等补齐）', '0')
            ->setDescription('FreeAdmin 一键安装：环境检测 + 生成 .env + 建表（迁移或 SQL）+ 初始化数据 + 注册节点');
    }

    protected function execute(Input $input, Output $output): int
    {
        @set_time_limit(0);

        $output->writeln('<info>========================================</info>');
        $output->writeln('<info> FreeAdmin 安装程序</info>');
        $output->writeln('<info>========================================</info>');

        $db    = $this->dbInput($input);
        $admin = $this->adminInput($input);
        $mode  = InstallService::modeInput((string) $input->getOption('mode'));
        $reset = (string) $input->getOption('reset') === '1';

        // 清空重装不可逆，必须同时给出 --reset=1 与 --yes=1
        if ($reset && (string) $input->getOption('yes') !== '1') {
            $output->writeln('<error>--reset=1 会删除当前库内全部 FreeAdmin 数据表，且不可恢复。</error>');
            $output->writeln('<comment>请确认已备份数据，并追加 --yes=1 表示知情同意：</comment>');
            $output->writeln('<comment>  php think freeadmin:install --reset=1 --yes=1</comment>');
            return 1;
        }

        // 已安装保护：除非 --force=1 或 --reset=1，否则拒绝再次执行
        if (!$reset && (string) $input->getOption('force') !== '1' && InstallService::installed()) {
            $output->writeln('<error>系统已安装（安装锁：' . InstallService::lockFile() . '）。</error>');
            $output->writeln('<comment>仅删除安装锁无效：库中存在系统表时会自动补写。请按需选择：</comment>');
            $output->writeln('<comment>  保留旧数据幂等补齐　--force=1</comment>');
            $output->writeln('<comment>  清空 FreeAdmin 表重装　--reset=1 --yes=1</comment>');
            return 1;
        }

        // 环境检测明细先行输出，未达标时便于定位缺哪个扩展/目录
        if (!$this->printEnvironment($output, $db)) {
            return 1;
        }

        $result = null;
        try {
            $result = InstallService::install([
                'db'         => $db,
                'admin'      => $admin,
                'with_demo'  => (string) $input->getOption('with-demo') === '1',
                'write_env'  => $this->shouldWriteEnv($input, $db),
                'mode'       => $mode,
                'reset'      => $reset,
            ], static function (string $line) use ($output): void {
                $output->writeln($line);
            });
        } catch (\Throwable $e) {
            $output->writeln('<error>安装失败：' . $e->getMessage() . '</error>');
            $output->writeln('<comment>可修正问题后重新执行本命令，或访问 /install 使用在线安装向导。</comment>');
            return 1;
        }

        $output->writeln('');
        $output->writeln('<info>FreeAdmin 安装完成！</info>');
        $output->writeln('  后台地址：' . $result['login_url']);
        $output->writeln('  登录账号：' . $result['admin']);
        $output->writeln('  接口文档：' . $result['doc_url']);
        $output->writeln('  系统表数：' . $result['tables'] . ' 张（建表方式：' . $result['mode'] . '）');
        if ($result['dropped'] > 0) {
            $output->writeln('  清空旧表：' . $result['dropped'] . ' 张');
        }
        $output->writeln('  配置文件：' . $result['env']);
        $output->writeln('  安装锁：' . InstallService::lockFile());
        $output->writeln('<comment>提示：生产环境建议将 config/freeadmin.php 中 install.enable 置为 false 以关闭在线安装入口。</comment>');

        return 0;
    }

    /**
     * 数据库参数（未传入的键交由 InstallService 沿用 .env / config）
     * @param Input $input
     * @return array
     */
    protected function dbInput(Input $input): array
    {
        $map = [
            'hostname' => 'db-host',
            'database' => 'db-name',
            'username' => 'db-user',
            'password' => 'db-pass',
            'hostport' => 'db-port',
            'prefix'   => 'prefix',
        ];

        $db = [];
        foreach ($map as $key => $option) {
            $value = (string) $input->getOption($option);
            if ($value !== '') {
                $db[$key] = $value;
            }
        }
        return $db;
    }

    /**
     * 超级管理员参数
     * @param Input $input
     * @return array
     */
    protected function adminInput(Input $input): array
    {
        return [
            'username' => trim((string) $input->getOption('admin')),
            'password' => (string) $input->getOption('password'),
            'nickname' => trim((string) $input->getOption('nick')),
        ];
    }

    /**
     * 是否回写 .env
     * 规则：文件不存在必须生成；显式传入了数据库参数或 --write-env=1 则更新；
     *       其余情况保留原文件（含注释），仅把既有配置同步到当前进程。
     * @param Input  $input
     * @param array  $db
     * @return bool
     */
    protected function shouldWriteEnv(Input $input, array $db): bool
    {
        if (!is_file(InstallService::envFile())) {
            return true;
        }
        return $db !== [] || (string) $input->getOption('write-env') === '1';
    }

    /**
     * 输出环境检测结果
     * @param Output $output
     * @param array  $db
     * @return bool 必过项是否全部通过
     */
    protected function printEnvironment(Output $output, array $db): bool
    {
        $output->writeln('<comment>环境预检 …</comment>');

        $check = InstallService::checkEnvironment($db);
        foreach ($check['items'] as $item) {
            if ($item['ok']) {
                continue;
            }
            $mark = $item['level'] === 'required' ? '<error>×</error>' : '<comment>!</comment>';
            $line = sprintf(
                '  %s %s：要求 %s，当前 %s',
                $mark,
                $item['item'],
                $item['need'],
                $item['now']
            );
            if ($item['tip'] !== '') {
                $line .= '　' . $item['tip'];
            }
            $output->writeln($line);
        }

        $ext = array_values(array_filter(InstallService::REQUIRED_EXT, 'extension_loaded'));
        $output->writeln(sprintf(
            '  PHP %s（已加载必需扩展 %d/%d）· 服务器 %s',
            PHP_VERSION,
            count($ext),
            count(InstallService::REQUIRED_EXT),
            $check['summary']['os']
        ));

        if (!$check['pass']) {
            $output->writeln('<error>  环境未达要求，缺失项：' . implode('、', $check['failures']) . '</error>');
            $output->writeln('<comment>  请安装对应扩展或调整目录权限后重试（必需扩展：' . implode(', ', InstallService::REQUIRED_EXT) . '）。</comment>');
            return false;
        }

        $output->writeln('  √ 必过项全部通过');
        return true;
    }
}
