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
use app\common\service\GenConfigService;
use app\common\service\GeneratedAppService;
use app\common\service\NodeService;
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
        return $this->success([
            'list'   => GenConfigService::tableList('admin'),
            'prefix' => GenConfigService::tablePrefix(),
            'apps'   => GenConfigService::appList(),
            // API 版本清单（生成弹窗下拉，默认版本控制器写 api/controller 顶层）
            'api_versions' => GenConfigService::apiVersions(),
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

        $data  = $this->only(['app', 'table', 'controller', 'module', 'title', 'api', 'api_version', 'api_actions', 'soft', 'page', 'export', 'import', 'batch', 'update', 'remove', 'inline', 'tab', 'tree', 'tree_pid', 'force', 'fields', 'joins']);
        $table = GenConfigService::normalizeTable((string) ($data['table'] ?? ''));
        if ($table === '') {
            return $this->error('请选择合法的数据表');
        }
        // 表必须真实存在于当前库（表名已通过正则白名单，消灭注入风险）
        if (!GenConfigService::tableExists($table)) {
            return $this->error('数据表不存在：' . $table);
        }
        // 系统表与框架表不允许生成（与列表展示口径一致）
        $short = GenConfigService::shortName($table);
        if (GenConfigService::isReserved($short)) {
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
            // 接口动作：列表/详情/增删改均按勾选输出，至少选择一项
            $actionsRaw = strtolower(trim((string) ($data['api_actions'] ?? 'list,detail,save,update,remove')));
            $actions    = $actionsRaw === '' ? [] : array_values(array_unique(array_map('trim', explode(',', $actionsRaw))));
            if ($actions === []) {
                return $this->error('请至少勾选一项接口动作（list/detail/save/update/remove）');
            }
            foreach ($actions as $action) {
                if (!in_array($action, ['list', 'detail', 'save', 'update', 'remove'], true)) {
                    return $this->error('API 动作不合法：' . $action . '（仅支持 list/detail/save/update/remove）');
                }
            }
            $params[] = '--api-actions=' . implode(',', $actions);
        }
        foreach (['controller', 'module', 'title'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '') {
                $params[] = '--' . $key . '=' . $value;
            }
        }
        foreach (['api', 'page', 'export', 'import', 'batch', 'update', 'remove', 'inline', 'tab', 'force'] as $key) {
            // 修改/删除为后加选项，未提交时按开启处理，避免旧页面缓存生成残缺 CRUD
            $default  = in_array($key, ['update', 'remove'], true) ? '1' : '0';
            $params[] = '--' . $key . '=' . ((string) ($data[$key] ?? $default) === '1' ? '1' : '0');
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
        // 多表联查配置（与接口管理共用同一份校验/规范化逻辑）
        try {
            $fieldConfig = GenConfigService::normalizeFields((string) ($data['fields'] ?? ''));
            $joinsSave   = GenConfigService::normalizeJoins((string) ($data['joins'] ?? ''), $table);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }
        if ($fieldConfig !== []) {
            $params[] = '--fields=' . json_encode($fieldConfig, JSON_UNESCAPED_UNICODE);
        }
        if ($joinsSave !== []) {
            $params[] = '--joins=' . json_encode(['tables' => $joinsSave['tables']], JSON_UNESCAPED_UNICODE);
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

        // 保存字段配置、树状配置与联查配置，下次打开生成弹窗时自动回填
        if ($fieldConfig !== [] || $joinsSave !== []) {
            $ctrl = trim((string) ($data['controller'] ?? ''));
            $ctrl = $ctrl !== '' ? $ctrl : GenConfigService::studly($short);
            GenConfigService::saveFieldConfig($app, $ctrl, $table, $fieldConfig, [
                'tree'     => $tree ? 1 : 0,
                'tree_pid' => $treePid,
                'joins'    => $joinsSave,
            ]);
        }

        return $this->success(['output' => $plain], '生成完成');
    }

    /**
     * 删除已生成的后台 CRUD 代码（控制器/模型/验证器/视图/页面脚本）
     * 接口文件（app/api）不在本操作内，需在「接口管理」删除；菜单项如有需手动删除
     * @return Response
     */
    #[AuthNode(title: '删除生成代码', module: '系统管理')]
    public function delete(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $data  = $this->only(['app', 'table', 'controller']);
        $table = GenConfigService::normalizeTable((string) ($data['table'] ?? ''));
        if ($table === '') {
            return $this->error('请选择合法的数据表');
        }
        $short = GenConfigService::shortName($table);
        if (GenConfigService::isReserved($short)) {
            return $this->error('系统表没有生成代码');
        }

        $app = strtolower(trim((string) ($data['app'] ?? 'admin'))) ?: 'admin';
        if (in_array($app, ['common', 'api', 'install'], true)
            || !is_dir(root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller')) {
            return $this->error('目标应用不存在：app/' . $app);
        }

        $controller = trim((string) ($data['controller'] ?? ''));
        $controller = $controller !== '' ? $controller : GenConfigService::studly($short);
        try {
            $deleted = GenConfigService::deleteCrudFiles($app, $controller);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }
        if ($deleted === []) {
            return $this->error('未找到已生成的代码：' . $controller);
        }

        // 接口文件仍存在时保留字段配置（接口生成弹窗继续回填），否则一并清理
        if (!GenConfigService::hasApiFiles($controller)) {
            GenConfigService::deleteFieldConfig($app, $controller);
        }
        // 扫描节点：源码已删除的方法置为禁用（保留角色授权历史）
        NodeService::scan($app);
        ApiRoutes::clearCache();

        return $this->success(['files' => $deleted], '已删除 ' . count($deleted) . ' 个文件');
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
        try {
            $data = GenConfigService::fields(
                (string) $this->request->param('table', ''),
                (string) $this->request->param('app', 'admin'),
                (string) $this->request->param('controller', '')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success($data);
    }

    /**
     * 联查表字段（多表联查配置：字段清单、主键、主表关联字段猜测）
     * @return Response
     */
    #[AuthNode(title: '联查字段', module: '系统管理')]
    public function joinTable(): Response
    {
        try {
            $data = GenConfigService::joinTable(
                (string) $this->request->param('table', ''),
                (string) $this->request->param('main', '')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success($data);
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
            $prefix = GenConfigService::tablePrefix();
            if ($prefix !== '' && !str_starts_with($subjectTable, $prefix)) {
                $subjectTable = $prefix . $subjectTable;
            }
            if (Db::query("SHOW TABLES LIKE '" . $subjectTable . "'") === []) {
                return $this->error('主体表不存在：' . $subjectTable);
            }
            $short = GenConfigService::shortName($subjectTable);
            if (GenConfigService::isReserved($short)) {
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
}