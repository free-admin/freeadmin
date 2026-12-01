<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 接口管理控制器（按版本生成 API 接口代码）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\api\support\ApiRoutes;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\GenConfigService;
use app\common\service\NodeService;
use think\Response;

/**
 * 接口管理
 *
 * 与「代码生成」是两套独立入口，但共用同一套字段推断与多表联查配置：
 *   - 代码生成：控制器 / 模型 / 验证器 / 视图 / JS（可勾选追加 API）
 *   - 接口管理：仅生成指定版本的 API 控制器与验证器（模型缺失时补生成，已存在绝不覆盖）
 *
 * 生成命令：php think freeadmin:build --api-only=1 --api-version=v2 --joins=...
 */
class ApiBuild extends BaseAdminController
{
    /**
     * 接口管理页
     * @return Response
     */
    #[AuthNode(title: '接口管理', module: '接口服务', menu: true)]
    public function index(): Response
    {
        return $this->page('apibuild/index', [
            'page_title' => '接口管理',
        ]);
    }

    /**
     * 接口清单（业务表 + 已生成接口版本）
     * @return Response
     */
    #[AuthNode(title: '接口清单', module: '接口服务')]
    public function endpoints(): Response
    {
        $versions  = GenConfigService::apiVersions();
        $prefixMap = [];
        foreach ($versions as $item) {
            $prefixMap[$item['version']] = $item['prefix'];
        }

        $list = GenConfigService::tableList('admin');
        foreach ($list as &$row) {
            // 自定义控制器名优先（与生成弹窗默认值保持一致）
            $ctrl      = (string) ($row['saved_controllers'][0] ?? $row['controller']);
            $generated = [];
            foreach ($row['api_versions'] as $version) {
                $prefix      = $prefixMap[$version] ?? ApiRoutes::prefix($version);
                $generated[] = [
                    'version' => $version,
                    'prefix'  => $prefix,
                    'url'     => $prefix . '/' . ApiRoutes::controller($ctrl) . '/' . $this->firstAction($ctrl, $version),
                ];
            }
            $row['api_versions'] = $generated;
            $row['api_generated'] = $generated === [] ? 0 : 1;
        }
        unset($row);

        return $this->success([
            'list'            => $list,
            'apps'            => GenConfigService::appList(),
            'api_versions'    => $versions,
            'default_version' => ApiRoutes::defaultVersion(),
        ]);
    }

    /**
     * 已生成接口的首个可用动作（接口清单展示访问地址用；找不到文件时按 list 处理）
     * @param string $controller 控制器短名（大驼峰）
     * @param string $version    API 版本
     * @return string
     */
    protected function firstAction(string $controller, string $version): string
    {
        $dir  = ApiRoutes::versionDirs()[$version] ?? '';
        $file = $dir === '' ? '' : $dir . DIRECTORY_SEPARATOR . $controller . '.php';
        $code = $file !== '' && is_file($file) ? (string) file_get_contents($file) : '';
        foreach (['list', 'detail', 'save', 'update', 'remove'] as $action) {
            if (str_contains($code, 'function ' . $action . '(')) {
                return $action;
            }
        }

        return 'list';
    }

    /**
     * 数据表字段配置（入参/返回字段与控件，回填上次配置）
     * @return Response
     */
    #[AuthNode(title: '数据表字段', module: '接口服务')]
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
    #[AuthNode(title: '联查字段', module: '接口服务')]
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
     * 生成接口（仅 API 控制器与验证器，按版本落位）
     * @return Response
     */
    #[AuthNode(title: '生成接口', module: '接口服务')]
    public function generate(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $data  = $this->only(['app', 'table', 'controller', 'module', 'title', 'api_version', 'api_actions', 'force', 'fields', 'joins']);
        $table = GenConfigService::normalizeTable((string) ($data['table'] ?? ''));
        if ($table === '') {
            return $this->error('请选择合法的数据表');
        }
        if (!GenConfigService::tableExists($table)) {
            return $this->error('数据表不存在：' . $table);
        }
        $short = GenConfigService::shortName($table);
        if (GenConfigService::isReserved($short)) {
            return $this->error('系统表不支持生成接口');
        }

        $app = strtolower(trim((string) ($data['app'] ?? 'admin'))) ?: 'admin';
        if (in_array($app, ['common', 'api', 'install'], true)) {
            return $this->error('模型应用不能为 common / api / install');
        }
        if (!is_dir(root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller')) {
            return $this->error('目标应用不存在：app/' . $app);
        }

        // API 版本：决定控制器/验证器输出目录与命名空间，需先登记
        $apiVersion = strtolower(trim((string) ($data['api_version'] ?? ''))) ?: ApiRoutes::defaultVersion();
        if (preg_match('/^v\d+$/', $apiVersion) !== 1 || !isset(ApiRoutes::versions()[$apiVersion])) {
            return $this->error('API 版本未登记：' . $apiVersion . '，请先在 config/freeadmin.php 的 api.versions 中配置');
        }

        // 接口动作：列表/详情/增删改均按勾选输出，至少选择一项
        $actionsRaw = strtolower(trim((string) ($data['api_actions'] ?? 'list,detail,save,update,remove')));
        $actions    = $actionsRaw === '' ? [] : array_values(array_unique(array_map('trim', explode(',', $actionsRaw))));
        if ($actions === []) {
            return $this->error('请至少勾选一项接口动作（list/detail/save/update/remove）');
        }
        foreach ($actions as $action) {
            if (!in_array($action, ['list', 'detail', 'save', 'update', 'remove'], true)) {
                return $this->error('接口动作不合法：' . $action . '（仅支持 list/detail/save/update/remove）');
            }
        }

        // 字段配置与多表联查配置（与代码生成共用同一套校验/规范化逻辑）
        try {
            $fieldConfig = GenConfigService::normalizeFields((string) ($data['fields'] ?? ''));
            $joinsSave   = GenConfigService::normalizeJoins((string) ($data['joins'] ?? ''), $table);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        $params = [
            '--table=' . $table,
            '--app=' . $app,
            '--api-only=1',
            '--api-version=' . $apiVersion,
            '--api-actions=' . implode(',', $actions),
            '--force=' . ((string) ($data['force'] ?? '0') === '1' ? '1' : '0'),
        ];
        foreach (['controller', 'module', 'title'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value === '' && $key === 'module') {
                $value = '接口服务';
            }
            if ($value !== '') {
                $params[] = '--' . $key . '=' . $value;
            }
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

        $failed = str_contains($text, '<error>');
        $plain  = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', strip_tags($text)));
        if ($failed) {
            return $this->error($plain !== '' ? $plain : '生成失败，请查看服务器日志');
        }

        // 保存字段与联查配置，下次打开接口生成弹窗时自动回填（与代码生成共享）
        $ctrl = trim((string) ($data['controller'] ?? ''));
        $ctrl = $ctrl !== '' ? $ctrl : GenConfigService::studly($short);
        if ($fieldConfig !== [] || $joinsSave !== []) {
            GenConfigService::saveFieldConfig($app, $ctrl, $table, $fieldConfig, [
                'joins' => $joinsSave,
            ]);
        }

        return $this->success([
            'output'      => $plain,
            'table'       => $table,
            'controller'  => $ctrl,
            'api_version' => $apiVersion,
            'api_actions' => $actions,
            'prefix'      => ApiRoutes::prefix($apiVersion),
            'url'         => ApiRoutes::prefix($apiVersion) . '/' . ApiRoutes::controller($ctrl) . '/' . ($actions[0] ?? 'list'),
            'sign'        => ApiRoutes::sign(($apiVersion === ApiRoutes::defaultVersion() ? '' : $apiVersion . '/')
                . ApiRoutes::controller($ctrl) . '/' . ($actions[0] ?? 'list')),
        ], '接口生成完成');
    }

    /**
     * 删除接口（该表全部已生成版本的 API 控制器与验证器）
     * 不影响后台 CRUD 代码与数据表
     * @return Response
     */
    #[AuthNode(title: '删除接口', module: '接口服务')]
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
            return $this->error('系统表没有生成接口');
        }

        $controller = trim((string) ($data['controller'] ?? ''));
        $controller = $controller !== '' ? $controller : GenConfigService::studly($short);
        $deleted    = GenConfigService::deleteApiFiles($controller);
        if ($deleted === []) {
            return $this->error('未找到已生成的接口文件：' . $controller);
        }

        // 后台 CRUD 控制器不存在时，同时清理字段配置（避免列表继续展示已删除的控制器）
        $app = strtolower(trim((string) ($data['app'] ?? 'admin'))) ?: 'admin';
        if (!is_file(GenConfigService::controllerFile($app, $controller)) && !GenConfigService::hasApiFiles($controller)) {
            GenConfigService::deleteFieldConfig($app, $controller);
        }
        // 扫描 api 应用节点：已删除接口的权限节点置为禁用（保留角色授权历史）
        NodeService::scan('api');
        ApiRoutes::clearCache();

        return $this->success(['files' => $deleted], '已删除 ' . count($deleted) . ' 个接口文件');
    }
}
