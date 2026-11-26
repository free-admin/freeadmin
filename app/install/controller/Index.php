<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 在线安装向导控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\install\controller;

use app\common\base\BaseInstallController;
use app\common\exception\ApiException;
use app\common\service\InstallService;
use app\install\validate\InstallValidate;
use think\Response;

/**
 * 安装向导
 * 路由（见 app/install/route/app.php）：
 *   GET  /install            安装向导首页（环境检测 → 参数填写 → 执行安装）
 *   POST /install/env        运行环境复检（PHP 版本 / 扩展 / 目录权限 / php.ini）
 *   POST /install/dbtest     数据库连通性检测（含建库权限、MySQL 版本、已有数据识别）
 *   POST /install/run        执行安装（写 .env → 建库 → 建表 → 初始化数据 → 超管 → 节点扫描）
 *   POST /install/reinstall  清空旧表重装（仅当 install.reinstall = true 且确认串一致）
 * 安全：
 *   1) 所有写操作要求会话令牌（BaseInstallController::checkToken）
 *   2) 已安装（runtime/install.lock 或库中存在超级管理员）一律拒绝，返回 code=4002
 *   3) config('freeadmin.install.enable') = false 时整个入口关闭
 *   4) 重装额外需 config('freeadmin.install.reinstall') = true + 页面逐字输入确认串
 */
class Index extends BaseInstallController
{
    /**
     * 安装向导首页
     * @return Response
     */
    public function index(): Response
    {
        if (!config('freeadmin.install.enable', true)) {
            throw new ApiException(403, '在线安装已关闭，请使用命令行安装：php think freeadmin:install');
        }

        $check = InstallService::checkEnvironment([]);
        $info  = InstallService::installInfo();
        $db    = $this->prefill();

        return $this->page('index/index', [
            'installed'     => $info['installed'],
            'info'          => [
                'installed_at' => $info['installed_at'] !== '' ? $info['installed_at'] : '未知',
                'db'           => $info['db'] !== '' ? $info['db'] : '-',
                'admin'        => $info['admin'] !== '' ? $info['admin'] : '-',
            ],
            'lock_file'     => (string) config('freeadmin.install.lock_file', 'install.lock'),
            'env_pass'      => $check['pass'],
            'env_items'     => $check['items'],
            'env_failures'  => $check['failures'],
            'env_summary'   => $check['summary'],
            'require'       => [
                'min_php'      => InstallService::MIN_PHP,
                'min_mysql'    => InstallService::minMysql(),
                'mysql_strict' => InstallService::mysqlStrict(),
                'ext'          => implode(' / ', InstallService::REQUIRED_EXT),
                'tables'       => (string) count(InstallService::SYSTEM_TABLES),
            ],
            'db'            => $db,
            'admin'         => ['username' => 'admin', 'nickname' => '超级管理员'],
            'with_demo'     => (bool) config('freeadmin.install.with_demo', true),
            'login_url'     => $this->base() . (string) config('freeadmin.admin.login_url', '/admin/login/index'),
            // 建表方式：迁移 / SQL 脚本
            'mode'          => InstallService::modeInput((string) config('freeadmin.install.mode', 'migrate')),
            'modes'         => InstallService::modes(),
            'sql'           => InstallService::sqlState(),
            // 旧数据与重装入口（按服务器现有配置探查，不使用表单预填的空密码）
            'legacy'        => $info['installed'] ? InstallService::legacyTables(InstallService::existingDbConfig()) : [],
            'reinstall'     => (bool) config('freeadmin.install.reinstall', false),
            'confirm_text'  => (string) config('freeadmin.install.confirm_text', 'RESET'),
        ]);
    }

    /**
     * 运行环境检测（不含数据库）
     * @return Response
     */
    public function env(): Response
    {
        $this->assertEnable();

        $check = InstallService::checkEnvironment([]);

        return $this->success([
            'pass'     => $check['pass'],
            'items'    => $check['items'],
            'failures' => $check['failures'],
            'summary'  => $check['summary'],
        ], $check['pass'] ? '环境检测通过' : '环境检测未通过，请先处理：' . implode('、', $check['failures']));
    }

    /**
     * 数据库连通性检测
     * @return Response
     */
    public function dbtest(): Response
    {
        $this->assertEnable();
        $this->checkToken();

        $db    = $this->dbInput();
        $this->validate(InstallValidate::class, $db, 'db');

        $result  = InstallService::testDatabase($db);
        $check   = InstallService::checkEnvironment($db);
        $legacy  = InstallService::legacyTables($db);
        $dbItems = array_values(array_filter($check['items'], static fn(array $item): bool => $item['group'] === '数据库'));

        return $this->success([
            'result'  => $result,
            'items'   => $dbItems,
            'pass'    => $result['ok'] && $check['pass'],
            'exists'  => $result['exists'],
            'tables'  => $result['tables'],
            'version' => $result['version'],
            'legacy'  => $legacy,
        ], $result['msg']);
    }

    /**
     * 执行安装
     * @return Response
     */
    public function run(): Response
    {
        $this->assertEnable();

        if (!$this->request->isPost()) {
            throw new ApiException(405, '安装必须通过 POST 请求提交');
        }
        $this->checkToken();

        if (InstallService::installed()) {
            return $this->error(
                '系统已安装，禁止重复安装。如需重装：命令行执行 php think freeadmin:install --reset=1 --yes=1，'
                . '或将 config/freeadmin.php 的 install.reinstall 置为 true 后在本页使用“清空并重装”（仅删 runtime/'
                . config('freeadmin.install.lock_file', 'install.lock') . ' 无效，库中表存在时会自动补写）',
                4002
            );
        }

        $db    = $this->dbInput();
        $admin = $this->adminInput();

        // 验证器使用 admin_* 字段名，不能直接与数据库参数合并（两者都有 username / password）
        $this->validate(InstallValidate::class, array_merge($db, [
            'admin_user'     => $admin['username'],
            'admin_password' => $admin['password'],
            'admin_nickname' => $admin['nickname'],
        ]), 'run');

        // 放开超时限制，避免迁移过程中被 PHP 中断
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $logs   = [];
        $logger = static function (string $line) use (&$logs): void {
            $logs[] = $line;
        };

        try {
            $result = InstallService::install([
                'db'         => $db,
                'admin'      => $admin,
                'with_demo'  => $this->request->param('with_demo') ? true : false,
                'write_env'  => (bool) config('freeadmin.install.write_env', true),
                'mode'       => InstallService::modeInput((string) $this->request->param('mode', '')),
            ], $logger);
        } catch (\Throwable $e) {
            $logs[] = '× 安装失败：' . $e->getMessage();
            // ApiException 继承 HttpException，getCode() 恒为 0，业务码必须取 getBusinessCode()
            $code   = $e instanceof ApiException && $e->getBusinessCode() >= 400 ? $e->getBusinessCode() : 500;
            return $this->error($e->getMessage(), $code, ['logs' => $logs]);
        }

        $logs[]    = '√ 安装完成，安装锁已写入 runtime/' . config('freeadmin.install.lock_file', 'install.lock');
        $result['logs'] = $logs;
        $result['login_url'] = $this->base() . (string) config('freeadmin.admin.login_url', '/admin/login/index');
        $result['admin_user'] = $admin['username'];

        // 安装完成后作废令牌，防止重复触发
        $this->destroyToken();

        return $this->success($result, '安装完成');
    }

    /**
     * 清空旧表重装（破坏性操作，四道闸门）
     * 1) 在线安装入口未关闭；2) POST + 会话令牌；3) install.reinstall 开关已打开；4) 确认串逐字一致
     * 执行后：删安装锁 + 只删除“当前前缀 + 系统表白名单”命中的表，库内其他业务表不受影响
     * @return Response
     */
    public function reinstall(): Response
    {
        $this->assertEnable();

        if (!$this->request->isPost()) {
            throw new ApiException(405, '重装必须通过 POST 请求提交');
        }
        $this->checkToken();

        if (!config('freeadmin.install.reinstall', false)) {
            return $this->error('重装入口默认关闭，请将 config/freeadmin.php 中的 install.reinstall 置为 true 后重试', 4003);
        }

        $db      = $this->dbInput();
        $confirm = (string) $this->request->param('confirm', '');

        $logs   = [];
        $logger = static function (string $line) use (&$logs): void {
            $logs[] = $line;
        };

        try {
            $result = InstallService::reinstall($db, $confirm, $logger);
        } catch (\Throwable $e) {
            $logs[] = '× 清理失败：' . $e->getMessage();
            $code   = $e instanceof ApiException && $e->getBusinessCode() >= 400 ? $e->getBusinessCode() : 500;
            return $this->error($e->getMessage(), $code, ['logs' => $logs]);
        }

        // 重装属于新一轮安装，旧令牌作废，页面刷新后会下发新的
        $this->destroyToken();
        $logs[] = '√ 清理完成，请重新填写参数完成安装';

        return $this->success([
            'dropped' => $result['dropped'],
            'db'      => $result['db'],
            'logs'    => $logs,
            'next'    => InstallService::installUrl($this->request),
        ], '旧数据表已清空');
    }

    // ------------------------------------------------------------------
    // 内部方法
    // ------------------------------------------------------------------

    /**
     * 在线安装开关
     * @return void
     */
    protected function assertEnable(): void
    {
        if (!config('freeadmin.install.enable', true)) {
            throw new ApiException(403, '在线安装已关闭，请使用命令行 php think freeadmin:install');
        }
    }

    /**
     * 接收数据库参数；密码留空表示沿用 .env 中的既有配置
     * @return array
     */
    protected function dbInput(): array
    {
        $data = $this->only(['hostname', 'hostport', 'database', 'username', 'prefix', 'charset']);
        $data['charset'] = $data['charset'] ?? 'utf8mb4';

        $password = $this->request->param('password', '');
        if (is_string($password) && $password !== '') {
            // 密码不做 trim，避免含空格的密码被截断
            $data['password'] = $password;
        }

        return InstallService::normalizeDb($data);
    }

    /**
     * 接收超级管理员参数
     * @return array
     */
    protected function adminInput(): array
    {
        $data = $this->only(['admin_user', 'admin_nickname']);
        $password = $this->request->param('admin_password', '');

        return [
            'username' => (string) ($data['admin_user'] ?? ''),
            'password' => is_string($password) ? $password : '',
            'nickname' => (string) ($data['admin_nickname'] ?? ''),
        ];
    }

    /**
     * 表单预填（沿用当前 .env / config 中的数据库配置，密码不回显）
     * @return array
     */
    protected function prefill(): array
    {
        $db = InstallService::existingDbConfig();
        $db['password'] = '';

        return $db;
    }

    /**
     * 站点根路径（兼容子目录部署）
     * 不直接用 request->root()：部分 Nginx 配置下会把 /install 误判为入口目录
     * @return string
     */
    protected function base(): string
    {
        return InstallService::sitePrefix($this->request);
    }
}
