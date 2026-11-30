<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 代码生成控制器（可视化 CRUD 生成器）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\api\support\ApiRoutes;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\DictType;
use app\common\service\GeneratedAppService;
use app\common\service\InstallService;
use app\common\service\TableSchemaService;
use think\facade\Db;
use think\Response;

/**
 * 代码生成
 * 页面列出数据库中可生成的数据表，选定表后调用 freeadmin:build 命令
 * 生成控制器 / 模型 / 验证器 / 视图 / JS（详见 app/common/command/Crud.php）
 */
class Build extends BaseAdminController
{
    /** 系统自带表（不展示也不允许生成，清单与安装校验保持一致） */
    protected const SYSTEM_TABLES = InstallService::SYSTEM_TABLES;

    /** 框架自带表（迁移记录等，同样不属于业务表） */
    protected const FRAMEWORK_TABLES = ['migrations'];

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
     * 数据表清单（仅业务表，含控制器推导名与是否已生成）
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
            $short = $prefix !== '' ? substr($name, strlen($prefix)) : $name;
            // 系统表与框架表不展示：只能对业务表生成 CRUD，避免误覆盖系统代码
            if (in_array($short, self::SYSTEM_TABLES, true) || in_array($short, self::FRAMEWORK_TABLES, true)) {
                continue;
            }
            $controller = $this->studly($short);
            $list[]     = [
                'table'      => $name,
                'short'      => $short,
                'comment'    => (string) ($row['Comment'] ?? ''),
                'rows'       => (int) ($row['Rows'] ?? 0),
                'controller' => $controller,
                'generated'  => is_file($this->controllerFile($controller)) ? 1 : 0,
            ];
        }
        // 按表名排序
        usort($list, function (array $a, array $b): int {
            return strcmp($a['short'], $b['short']);
        });

        return $this->success([
            'list'   => $list,
            'prefix' => $prefix,
            'apps'   => $this->appList(),
            // API 版本清单（生成弹窗下拉，默认版本控制器写 api/controller 顶层）
            'api_versions' => $this->apiVersions(),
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

        $data  = $this->only(['app', 'table', 'controller', 'module', 'title', 'api', 'api_version', 'soft', 'page', 'export', 'import', 'batch', 'inline', 'tab', 'tree', 'tree_pid', 'force', 'fields']);
        $table = strtolower(trim((string) ($data['table'] ?? '')));
        if ($table === '' || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
            return $this->error('请选择合法的数据表');
        }
        // 表必须真实存在于当前库（表名已通过正则白名单，消灭注入风险）
        $exists = Db::query("SHOW TABLES LIKE '" . $table . "'");
        if ($exists === []) {
            return $this->error('数据表不存在：' . $table);
        }
        // 系统表与框架表不允许生成（与列表展示口径一致）
        $prefix = $this->tablePrefix();
        $short  = ($prefix !== '' && str_starts_with($table, $prefix)) ? substr($table, strlen($prefix)) : $table;
        if (in_array($short, self::SYSTEM_TABLES, true) || in_array($short, self::FRAMEWORK_TABLES, true)) {
            return $this->error('系统表不支持生成 CRUD');
        }

        $app = strtolower(trim((string) ($data['app'] ?? 'admin'))) ?: 'admin';
        if (in_array($app, ['common', 'api', 'install'], true)) {
            return $this->error('目标应用不能为 common / api / install');
        }
        if (!is_dir(root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller')) {
            return $this->error('目标应用不存在：app/' . $app);
        }

        $params = ['--table=' . $table, '--app=' . $app];
        // API 版本：仅开启 API 时校验并传递（默认取 freeadmin.api.prefix 的版本段）
        if ((string) ($data['api'] ?? '0') === '1') {
            $apiVersion = strtolower(trim((string) ($data['api_version'] ?? ''))) ?: ApiRoutes::defaultVersion();
            if (!isset(ApiRoutes::versions()[$apiVersion])) {
                return $this->error('API 版本未登记：' . $apiVersion . '，请先在 config/freeadmin.php 的 api.versions 中配置');
            }
            $params[] = '--api-version=' . $apiVersion;
        }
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

        // 树状数据：必须指定表内真实存在的上级 ID 字段
        $tree    = (string) ($data['tree'] ?? '0') === '1';
        $treePid = trim((string) ($data['tree_pid'] ?? ''));
        if ($tree) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $treePid) !== 1) {
                return $this->error('请选择树状数据的上级 ID 字段');
            }
            if (!in_array($treePid, array_column(TableSchemaService::columns($table), 'Field'), true)) {
                return $this->error('上级 ID 字段不存在：' . $treePid);
            }
        } else {
            $treePid = '';
        }
        $params[] = '--tree=' . ($tree ? '1' : '0');
        if ($tree) {
            $params[] = '--tree-pid=' . $treePid;
        }

        // 字段配置（后台字段配置界面提交的 JSON，按字段名逐项覆盖默认推断）
        $fieldConfig = [];
        $fieldsJson  = trim((string) ($data['fields'] ?? ''));
        if ($fieldsJson !== '') {
            if (strlen($fieldsJson) > 262144) {
                return $this->error('字段配置内容过大');
            }
            $decoded = json_decode($fieldsJson, true);
            if (!is_array($decoded)) {
                return $this->error('字段配置格式错误');
            }
            foreach ($decoded as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '' || preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                    continue;
                }
                $fieldConfig[] = [
                    'name'        => $name,
                    'title'       => mb_substr(trim((string) ($item['title'] ?? '')), 0, 50),
                    'component'   => trim((string) ($item['component'] ?? '')),
                    'option_text' => mb_substr(trim((string) ($item['option_text'] ?? '')), 0, 1000),
                    'form'        => (int) ($item['form'] ?? 0) === 1 ? 1 : 0,
                    'list'        => (int) ($item['list'] ?? 0) === 1 ? 1 : 0,
                    'search'      => trim((string) ($item['search'] ?? 'none')),
                    'require'     => (int) ($item['require'] ?? 0) === 1 ? 1 : 0,
                    'unique'      => (int) ($item['unique'] ?? 0) === 1 ? 1 : 0,
                    'sort'        => (int) ($item['sort'] ?? 0),
                ];
            }
            if ($fieldConfig !== []) {
                $params[] = '--fields=' . json_encode($fieldConfig, JSON_UNESCAPED_UNICODE);
            }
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

        // 保存字段配置与树状配置，下次打开生成弹窗时自动回填
        if ($fieldConfig !== []) {
            $ctrl = trim((string) ($data['controller'] ?? ''));
            $ctrl = $ctrl !== '' ? $ctrl : $this->studly($short);
            $this->saveFieldConfig($app, $ctrl, $table, $fieldConfig, [
                'tree'     => $tree ? 1 : 0,
                'tree_pid' => $treePid,
            ]);
        }

        return $this->success(['output' => $plain], '生成完成');
    }

    /**
     * 应用清单（含内置应用与生成应用）
     * @return Response
     */
    #[AuthNode(title: '应用列表', module: '系统管理')]
    public function apps(): Response
    {
        return $this->success([
            'list'     => GeneratedAppService::all(),
            'builtin'  => GeneratedAppService::BUILTIN,
            'is_super' => $this->isSuper() ? 1 : 0,
        ]);
    }

    /**
     * 数据表字段配置（生成前读取字段与默认控件，并回填上次配置）
     * @return Response
     */
    #[AuthNode(title: '数据表字段', module: '系统管理')]
    public function fields(): Response
    {
        $table = strtolower(trim((string) $this->request->param('table', '')));
        if ($table === '' || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
            return $this->error('请选择合法的数据表');
        }
        $prefix = $this->tablePrefix();
        if ($prefix !== '' && !str_starts_with($table, $prefix)) {
            $table = $prefix . $table;
        }

        $rows = TableSchemaService::columns($table);
        if ($rows === []) {
            return $this->error('数据表不存在：' . $table);
        }
        $pk     = TableSchemaService::primaryKey($rows);
        $fields = TableSchemaService::config(TableSchemaService::analyze($rows, $pk));

        // 同一应用与控制器保存过的配置优先回填
        $app        = strtolower(trim((string) $this->request->param('app', 'admin'))) ?: 'admin';
        $controller = trim((string) $this->request->param('controller', ''));
        if ($controller === '' || preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            $short      = ($prefix !== '' && str_starts_with($table, $prefix)) ? substr($table, strlen($prefix)) : $table;
            $controller = $this->studly($short);
        }
        $saved = $this->loadFieldConfig($app, $controller);
        if ($saved['fields'] !== []) {
            foreach ($fields as &$field) {
                $cfg = $saved['fields'][$field['name']] ?? null;
                if (!is_array($cfg)) {
                    continue;
                }
                foreach (['title', 'component', 'form', 'list', 'search', 'require', 'unique', 'options', 'dict', 'option_text', 'sort'] as $key) {
                    if (array_key_exists($key, $cfg)) {
                        $field[$key] = $cfg[$key];
                    }
                }
            }
            unset($field);
            usort($fields, static fn(array $a, array $b): int => ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0));
        }

        return $this->success([
            'table'    => $table,
            'pk'       => $pk,
            'fields'   => $fields,
            'dicts'    => $this->dictList(),
            'tree'     => $saved['tree'],
            'tree_pid' => $saved['tree_pid'],
        ]);
    }

    /**
     * 可用数据字典（启用状态的字典类型）
     * @return array<int,array{code:string,name:string}>
     */
    protected function dictList(): array
    {
        $list = [];
        $rows = DictType::where('status', 1)->order('id asc')->field('name,code')->select();
        foreach ($rows as $row) {
            $code = trim((string) $row['code']);
            if ($code === '') {
                continue;
            }
            $list[] = ['code' => $code, 'name' => (string) $row['name']];
        }
        return $list;
    }

    /**
     * 生成应用（调用 freeadmin:app 命令）
     * type=admin 后台应用（菜单/登录/角色）；type=front 前台应用（仅登录，无后台菜单）
     * 可选：subject=1 绑定主体表（应用核心实体，按主体隔离数据）；auth=independent 独立权限体系
     * @return Response
     */
    #[AuthNode(title: '生成应用', module: '系统管理')]
    public function appGenerate(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $data = $this->only(['name', 'title', 'type', 'menu', 'subject', 'subject_table', 'subject_pk', 'subject_title', 'auth']);
        $name = strtolower(trim((string) ($data['name'] ?? '')));
        if ($name === '' || preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            return $this->error('应用名必须以小写字母开头，仅允许小写字母、数字与下划线');
        }
        if (strlen($name) > 30) {
            return $this->error('应用名不能超过 30 个字符');
        }
        if (GeneratedAppService::isBuiltin($name)) {
            return $this->error('应用名已被系统占用：' . $name);
        }
        if (is_dir(root_path('app') . $name)) {
            return $this->error('应用目录已存在：app/' . $name);
        }

        // 应用类型：后台应用生成菜单/登录/角色，前台应用仅生成登录入口
        $type = strtolower(trim((string) ($data['type'] ?? 'admin')));
        if (!in_array($type, GeneratedAppService::TYPES, true)) {
            return $this->error('请选择应用类型：后台应用或前台应用');
        }

        // 名称只保留可见字符，避免命令行参数与页面输出异常
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) ($data['title'] ?? '')));
        if ($title === '') {
            $title = $name;
        }
        if (mb_strlen($title) > 30) {
            return $this->error('应用名称不能超过 30 个字符');
        }
        // 前台应用不参与后台菜单体系
        $menu = $type === 'admin' && isset($data['menu']) && (string) $data['menu'] === '1';

        // 主体绑定与权限体系
        $subject      = (string) ($data['subject'] ?? '0') === '1';
        $subjectTable = trim((string) ($data['subject_table'] ?? ''));
        $subjectPk    = trim((string) ($data['subject_pk'] ?? 'id')) ?: 'id';
        $subjectTitle = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) ($data['subject_title'] ?? ''))), 0, 20) ?: '主体';
        $auth         = strtolower(trim((string) ($data['auth'] ?? 'inherit'))) ?: 'inherit';
        if (!in_array($auth, ['inherit', 'independent'], true)) {
            return $this->error('请选择权限体系：继承总后台或独立权限');
        }
        if ($type === 'front' && ($subject || $auth === 'independent')) {
            return $this->error('前台应用不支持绑定主体表或独立权限体系');
        }
        if ($subject) {
            if ($subjectTable === '' || preg_match('/^[A-Za-z0-9_]+$/', $subjectTable) !== 1) {
                return $this->error('请选择主体表');
            }
            $prefix = $this->tablePrefix();
            if ($prefix !== '' && !str_starts_with($subjectTable, $prefix)) {
                $subjectTable = $prefix . $subjectTable;
            }
            if (Db::query("SHOW TABLES LIKE '" . $subjectTable . "'") === []) {
                return $this->error('主体表不存在：' . $subjectTable);
            }
            $short = $prefix !== '' && str_starts_with($subjectTable, $prefix) ? substr($subjectTable, strlen($prefix)) : $subjectTable;
            if (in_array($short, self::SYSTEM_TABLES, true) || in_array($short, self::FRAMEWORK_TABLES, true)) {
                return $this->error('系统表不能作为应用主体：' . $subjectTable);
            }
            if (preg_match('/^[A-Za-z0-9_]+$/', $subjectPk) !== 1) {
                return $this->error('主体主键字段仅允许字母、数字与下划线');
            }
            $columns = [];
            foreach ((array) Db::query('SHOW COLUMNS FROM `' . $subjectTable . '`') as $col) {
                $columns[] = (string) ($col['Field'] ?? '');
            }
            if ($columns !== [] && !in_array($subjectPk, $columns, true)) {
                return $this->error('主体表 ' . $subjectTable . ' 不存在字段：' . $subjectPk);
            }
        } else {
            $subjectTable = '';
        }

        $params = [
            '--name=' . $name,
            '--title=' . $title,
            '--type=' . $type,
            '--menu=' . ($menu ? '1' : '0'),
            '--subject=' . ($subject ? '1' : '0'),
            '--subject-table=' . $subjectTable,
            '--subject-pk=' . $subjectPk,
            '--subject-title=' . $subjectTitle,
            '--auth=' . $auth,
        ];

        try {
            $output = $this->app->console->call('freeadmin:app', $params, 'buffer');
            $text   = (string) $output->fetch();
        } catch (\Throwable $e) {
            return $this->error('创建失败：' . $e->getMessage());
        }

        $failed = str_contains($text, '<error>');
        $plain  = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', strip_tags($text)));
        if ($failed) {
            return $this->error($plain !== '' ? $plain : '应用创建失败，请查看服务器日志');
        }

        return $this->success([
            'name'          => $name,
            'title'         => $title,
            'type'          => $type,
            'type_text'     => GeneratedAppService::TYPE_TITLES[$type] ?? $type,
            'menu'          => $menu ? 1 : 0,
            'subject'       => $subject ? 1 : 0,
            'subject_table' => $subjectTable,
            'subject_pk'    => $subjectPk,
            'subject_title' => $subjectTitle,
            'auth'          => $auth,
            'auth_text'     => $auth === 'independent' ? '独立权限体系' : '继承总后台',
            'login_url'     => '/' . $name . '/login/index',
            'home_url'      => '/' . $name . '/index/index',
            'output'        => $plain,
        ], '应用创建成功');
    }

    /**
     * 删除生成应用（清理代码、静态脚本、菜单、权限节点及创建应用时生成的权限表；业务数据表保留）
     * @return Response
     */
    #[AuthNode(title: '删除应用', module: '系统管理')]
    public function appDelete(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }
        if (!$this->isSuper()) {
            return $this->error('仅超级管理员可删除生成应用', 403);
        }

        $data    = $this->only(['name', 'confirm']);
        $name    = strtolower(trim((string) ($data['name'] ?? '')));
        $confirm = trim((string) ($data['confirm'] ?? ''));
        if ($name === '') {
            return $this->error('请选择要删除的应用');
        }
        if ($confirm !== $name) {
            return $this->error('请输入应用名确认删除');
        }

        try {
            $stat = GeneratedAppService::delete($name);
        } catch (ApiException $e) {
            return $this->error($e->getMessage(), $e->getBusinessCode());
        } catch (\Throwable $e) {
            return $this->error('删除失败：' . $e->getMessage());
        }

        $msg = '应用 ' . $name . ' 已删除，已清理创建时生成的数据表 ' . (int) ($stat['tables'] ?? 0) . ' 张，业务数据表已保留';
        if (!empty($stat['incomplete'])) {
            $msg .= '；部分文件未能清理，请手动检查 app 与 public/static 目录';
        }

        return $this->success($stat, $msg);
    }

    /**
     * API 版本清单（供生成弹窗下拉选择）
     * @return array<int,array{version:string,prefix:string,default:int}>
     */
    protected function apiVersions(): array
    {
        $default = ApiRoutes::defaultVersion();
        $list    = [];
        foreach (ApiRoutes::versions() as $version => $prefix) {
            $list[] = [
                'version' => $version,
                'prefix'  => $prefix,
                'default' => $version === $default ? 1 : 0,
            ];
        }
        return $list;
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
     * 读取已保存的字段配置（字段名 => 配置）与树状配置
     * @param string $app
     * @param string $controller
     * @return array{fields:array<string,array>,tree:int,tree_pid:string}
     */
    protected function loadFieldConfig(string $app, string $controller): array
    {
        $empty = ['fields' => [], 'tree' => 0, 'tree_pid' => ''];
        $file  = $this->fieldConfigFile($app, $controller);
        if ($file === '' || !is_file($file)) {
            return $empty;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || !isset($data['fields']) || !is_array($data['fields'])) {
            return $empty;
        }
        $rows = [];
        foreach ($data['fields'] as $row) {
            if (is_array($row) && isset($row['name'])) {
                $rows[(string) $row['name']] = $row;
            }
        }

        return [
            'fields'   => $rows,
            'tree'     => (int) ($data['tree'] ?? 0) === 1 ? 1 : 0,
            'tree_pid' => trim((string) ($data['tree_pid'] ?? '')),
        ];
    }

    /**
     * 保存字段配置（runtime 目录，不进入版本库）
     * @param string $app
     * @param string $controller
     * @param string $table
     * @param array  $fields
     * @param array  $build 树状配置（tree / tree_pid）
     * @return void
     */
    protected function saveFieldConfig(string $app, string $controller, string $table, array $fields, array $build = []): void
    {
        $file = $this->fieldConfigFile($app, $controller);
        if ($file === '') {
            return;
        }
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $data = [
            'table'      => $table,
            'app'        => $app,
            'controller' => $controller,
            'updated_at' => date('Y-m-d H:i:s'),
            'tree'       => (int) ($build['tree'] ?? 0) === 1 ? 1 : 0,
            'tree_pid'   => trim((string) ($build['tree_pid'] ?? '')),
            'fields'     => $fields,
        ];
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    /**
     * 字段配置文件路径（非法应用/控制器返回空串）
     * @param string $app
     * @param string $controller
     * @return string
     */
    protected function fieldConfigFile(string $app, string $controller): string
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $app) !== 1 || preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            return '';
        }

        return root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR
            . $app . DIRECTORY_SEPARATOR . $controller . '.json';
    }

    /**
     * 可生成的目标应用列表（扫描 app 目录，排除公共与安装应用）
     * @return array<int,array{name:string,title:string}>
     */
    protected function appList(): array
    {
        $apps = [];
        foreach (GeneratedAppService::all() as $app) {
            if (in_array($app['name'], ['common', 'api', 'install'], true)) {
                continue;
            }
            $apps[] = [
                'name'  => $app['name'],
                'title' => $app['builtin'] ? '后台管理（admin）' : $app['title'] . '（' . $app['name'] . '）',
            ];
        }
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