<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 代码生成控制器（可视化 CRUD 生成器）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use think\facade\Db;
use think\Response;

/**
 * 代码生成
 * 页面列出数据库中可生成的数据表，选定表后调用 freeadmin:build 命令
 * 生成控制器 / 模型 / 验证器 / 视图 / JS（详见 app/common/command/Crud.php）
 */
class Build extends BaseAdminController
{
    /** 系统自带表（展示时标注，避免误操作） */
    protected const SYSTEM_TABLES = [
        'admin', 'admin_pref', 'admin_role', 'role', 'role_node', 'auth_node', 'menu',
        'config', 'config_group', 'dict_type', 'dict_item', 'log', 'login_log', 'trash',
        'upload', 'api_token', 'api_log', 'dept', 'region', 'message', 'sms_log',
        'mail_log', 'crontab', 'sensitive', 'backup',
    ];

    /**
     * 代码生成页
     * @return Response
     */
    #[AuthNode(title: '代码生成', module: '系统管理', menu: true)]
    public function index(): Response
    {
        return $this->page('build/index', [
            'page_title' => '代码生成',
        ]);
    }

    /**
     * 数据表清单（含控制器推导名与是否已生成）
     * @return Response
     */
    #[AuthNode(title: '数据表清单', module: '系统管理')]
    public function tables(): Response
    {
        $prefix = $this->tablePrefix();
        $rows   = Db::query('SHOW TABLE STATUS');
        $list   = [];
        foreach ($rows as $row) {
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                continue;
            }
            if ($prefix !== '' && !str_starts_with($name, $prefix)) {
                continue;
            }
            $short      = $prefix !== '' ? substr($name, strlen($prefix)) : $name;
            $controller = $this->studly($short);
            $list[]     = [
                'table'      => $name,
                'short'      => $short,
                'comment'    => (string) ($row['Comment'] ?? ''),
                'rows'       => (int) ($row['Rows'] ?? 0),
                'controller' => $controller,
                'generated'  => is_file($this->controllerFile($controller)) ? 1 : 0,
                'system'     => in_array($short, self::SYSTEM_TABLES, true) ? 1 : 0,
            ];
        }
        // 业务表在前，系统表在后，同组按表名排序
        usort($list, function (array $a, array $b): int {
            return [$a['system'], $a['short']] <=> [$b['system'], $b['short']];
        });

        return $this->success([
            'list'   => $list,
            'prefix' => $prefix,
            'apps'   => $this->appList(),
        ]);
    }

    /**
     * 执行代码生成（调用 freeadmin:build 命令）
     * @return Response
     */
    #[AuthNode(title: '生成 CRUD', module: '系统管理')]
    public function generate(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $data  = $this->only(['app', 'table', 'controller', 'module', 'title', 'api', 'soft', 'page', 'export', 'import', 'batch', 'inline', 'tab', 'force']);
        $table = strtolower(trim((string) ($data['table'] ?? '')));
        if ($table === '' || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
            return $this->error('请选择合法的数据表');
        }
        // 表必须真实存在于当前库（杜绝任意 SQL 注入与误传）
        $exists = Db::query('SHOW TABLES LIKE ' . Db::getPdo()->quote($table));
        if ($exists === []) {
            return $this->error('数据表不存在：' . $table);
        }

        $app = strtolower(trim((string) ($data['app'] ?? 'admin'))) ?: 'admin';
        if (in_array($app, ['common', 'api', 'install'], true)) {
            return $this->error('目标应用不能为 common / api / install');
        }
        if (!is_dir(root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller')) {
            return $this->error('目标应用不存在：app/' . $app);
        }

        $params = ['--table=' . $table, '--app=' . $app];
        foreach (['controller', 'module', 'title'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '') {
                $params[] = '--' . $key . '=' . $value;
            }
        }
        foreach (['api', 'page', 'export', 'import', 'batch', 'inline', 'tab', 'force'] as $key) {
            $params[] = '--' . $key . '=' . ((string) ($data[$key] ?? '0') === '1' ? '1' : '0');
        }
        if (isset($data['soft']) && $data['soft'] !== '') {
            $params[] = '--soft=' . ((string) $data['soft'] === '1' ? '1' : '0');
        }

        try {
            $output = $this->app->console->call('freeadmin:build', $params, 'buffer');
            $text   = (string) $output->fetch();
        } catch (\Throwable $e) {
            return $this->error('生成失败：' . $e->getMessage());
        }

        // 命令输出带 <info>/<error> 标签，先判断成败再转纯文本展示
        $failed = str_contains($text, '<error>');
        $plain  = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', strip_tags($text)));
        if ($failed) {
            return $this->error($plain !== '' ? $plain : '生成失败，请查看服务器日志');
        }

        return $this->success(['output' => $plain], '生成完成');
    }

    /**
     * 当前连接的表前缀
     * @return string
     */
    protected function tablePrefix(): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        return $prefix === '' ? 'fa_' : $prefix;
    }

    /**
     * 控制器文件路径（admin 应用）
     * @param string $controller
     * @return string
     */
    protected function controllerFile(string $controller): string
    {
        return root_path('app') . 'admin' . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . $controller . '.php';
    }

    /**
     * 可生成的目标应用列表（扫描 app 目录，排除公共与安装应用）
     * @return array<int,array{name:string,title:string}>
     */
    protected function appList(): array
    {
        $apps    = [];
        $exclude = ['common', 'api', 'install'];
        $base    = root_path('app');
        foreach ((array) glob($base . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (in_array($name, $exclude, true) || !is_dir($dir . DIRECTORY_SEPARATOR . 'controller')) {
                continue;
            }
            $apps[] = ['name' => $name, 'title' => $name === 'admin' ? '后台管理（admin）' : $name];
        }
        usort($apps, fn(array $a, array $b): int => $a['name'] <=> $b['name']);
        return $apps;
    }

    /**
     * 下划线转大驼峰（与命令 Crud::studly 保持一致）
     * @param string $value
     * @return string
     */
    protected function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $value)));
    }
}