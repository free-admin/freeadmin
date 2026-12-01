<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 命令：php think freeadmin:build CRUD 代码生成器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\command;

use app\api\support\ApiRoutes;
use app\common\library\Node;
use app\common\service\AppProfile;
use app\common\service\JoinConfigService;
use app\common\service\NodeService;
use app\common\service\TableSchemaService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * CRUD 代码生成器
 * 用法：
 *   php think freeadmin:build --app=shop --table=fa_demo --controller=Demo --module=shop --title=演示
 *   php think freeadmin:build --table=fa_category --controller=Category --title=分类 --tree=1 --tree-pid=pid
 * 生成：控制器、模型、验证器、view（index/add/edit）、public/static/js/{app}/{controller}.js
 * 可选：--api=1 追加 API 控制器与验证器
 * 可选：--api-actions=list,detail,save,update,remove 指定 API 动作（默认全部，至少选择一项）
 * 可选：--api-only=1 仅生成 API 代码（接口管理页使用；模型不存在时补生成，已存在不覆盖）
 * 可选：--joins=JSON 多表联查（主表别名 t，联查表 j1..j5，联查字段只读）
 * 树状数据：--tree=1 --tree-pid=上级字段（列表树形展示、表单上级下拉、删除前校验子级）
 * 生成完成后自动扫描权限节点
 */
class Crud extends Command
{
    /** 系统字段，不进入表单 */
    protected const SKIP_FORM = ['create_time', 'update_time', 'delete_time'];

    /** 选项值 */
    protected string $targetApp = '';
    protected string $table = '';
    protected string $tableShort = '';
    protected string $controller = '';
    protected string $controllerLower = '';
    protected string $module = '';
    protected string $title = '';
    protected string $pk = 'id';
    protected bool $withApi = false;
    /** API 版本（默认版本控制器在 app/api/controller 顶层，其余版本在 controller/{版本} 子目录） */
    protected string $apiVersion = '';

    /** API 动作（list=列表、detail=详情、save=新增、update=修改、remove=删除；至少选择一项） */
    protected array $apiActions = [
        'list'   => true,
        'detail' => true,
        'save'   => true,
        'update' => true,
        'remove' => true,
    ];

    /** 仅生成 API 控制器/验证器（模型不存在时补生成，已存在不覆盖） */
    protected bool $apiOnly = false;

    /** 多表联查配置（JoinConfigService::normalize 结果） */
    protected array $joinConfig = ['enabled' => false, 'tables' => []];

    protected bool $softDelete = false;
    protected bool $withPage = true;
    protected bool $withExport = true;
    protected bool $withImport = false;
    protected bool $withBatch = true;
    protected bool $withInline = false;
    protected bool $withTab = false;
    protected bool $force = false;

    /** 修改功能（编辑页、编辑按钮与更新方法） */
    protected bool $withUpdate = true;

    /** 删除功能（删除方法、删除按钮与批量删除） */
    protected bool $withRemove = true;

    /** 树状数据（列表树形展示、表单上级下拉、删除前校验子级） */
    protected bool $tree = false;

    /** 树状数据的上级 ID 字段 */
    protected string $treePid = '';

    /** 原始列信息 */
    protected array $columns = [];

    /** 分析后的字段定义 */
    protected array $fields = [];

    /** 后台字段配置（字段名 => 配置） */
    protected array $fieldConfig = [];

    /** 文件快照：path => 原内容（null 表示新建） */
    protected array $snapshot = [];

    /** 本次写入的文件列表 */
    protected array $written = [];

    /** 主体绑定注入片段（懒加载，见 subjectInject()） */
    protected array $subjectInject = [];

    protected function configure(): void
    {
        $this->setName('freeadmin:build')
            ->addOption('app', null, Option::VALUE_OPTIONAL, '目标应用（admin 或任意业务应用）', 'admin')
            ->addOption('table', null, Option::VALUE_REQUIRED, '数据表名（含前缀），如 fa_demo')
            ->addOption('controller', null, Option::VALUE_OPTIONAL, '控制器名（大驼峰），默认取表名', '')
            ->addOption('module', null, Option::VALUE_OPTIONAL, '模块分组（权限节点 module）', '')
            ->addOption('title', null, Option::VALUE_OPTIONAL, '模块中文名', '')
            ->addOption('api', null, Option::VALUE_OPTIONAL, '同时生成 API 接口代码 1/0', '0')
            ->addOption('api-only', null, Option::VALUE_OPTIONAL, '仅生成 API 控制器与验证器 1/0（模型不存在时补生成）', '0')
            ->addOption('api-version', null, Option::VALUE_OPTIONAL, 'API 版本（v1/v2...，默认取 freeadmin.api.prefix 的版本段）', '')
            ->addOption('api-actions', null, Option::VALUE_OPTIONAL, 'API 动作（list,detail,save,update,remove 逗号分隔，默认全部，至少选择一项）', 'list,detail,save,update,remove')
            ->addOption('joins', null, Option::VALUE_OPTIONAL, '多表联查配置 JSON（主表别名 t，联查表 j1..j5）', '')
            ->addOption('soft', null, Option::VALUE_OPTIONAL, '启用软删除/回收站 1/0（默认按表结构判断）', '')
            ->addOption('page', null, Option::VALUE_OPTIONAL, '列表分页 1/0', '1')
            ->addOption('export', null, Option::VALUE_OPTIONAL, '生成导出 1/0', '1')
            ->addOption('import', null, Option::VALUE_OPTIONAL, '生成导入 1/0', '0')
            ->addOption('batch', null, Option::VALUE_OPTIONAL, '生成批量删除/批量状态 1/0', '1')
            ->addOption('update', null, Option::VALUE_OPTIONAL, '生成修改功能（编辑页/编辑按钮） 1/0', '1')
            ->addOption('remove', null, Option::VALUE_OPTIONAL, '生成删除功能（删除按钮/批量删除） 1/0', '1')
            ->addOption('inline', null, Option::VALUE_OPTIONAL, '生成行内编辑 1/0', '0')
            ->addOption('tab', null, Option::VALUE_OPTIONAL, '表单 Tab 分组 1/0', '0')
            ->addOption('tree', null, Option::VALUE_OPTIONAL, '树状数据 1/0（如分类/部门）', '0')
            ->addOption('tree-pid', null, Option::VALUE_OPTIONAL, '上级 ID 字段（树状数据时指定，如 parent_id）', '')
            ->addOption('force', null, Option::VALUE_OPTIONAL, '目标文件已存在时覆盖 1/0', '0')
            ->addOption('fields', null, Option::VALUE_OPTIONAL, '字段配置 JSON（后台字段配置传递）', '')
            ->setAliases(['freeadmin:crud'])
            ->setDescription('CRUD 代码生成器（控制器/模型/验证器/视图/JS，可选 API）');
    }

    protected function execute(Input $input, Output $output): int
    {
        if (!$this->readOptions($input, $output)) {
            return 1;
        }

        try {
            $this->loadColumns($output);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return 1;
        }
        if (!$this->prepareTree($output)) {
            return 1;
        }

        $output->writeln('<info>FreeAdmin CRUD 生成器</info>');
        $output->writeln('  应用：' . $this->targetApp . '    数据表：' . $this->table . '    控制器：' . $this->controller);
        $output->writeln('  字段：' . count($this->fields) . ' 个，其中表单字段 ' . count($this->formFields()) . ' 个');
        if ($this->hasJoins()) {
            $names = [];
            foreach ($this->joinTables() as $table) {
                $names[] = $table['alias'] . '=' . $table['table'];
            }
            $output->writeln('  多表联查：' . count($names) . ' 张（' . implode('，', $names) . '）');
        }
        if ($this->apiOnly) {
            $output->writeln('  生成模式：仅 API（' . $this->apiVersion . '，动作：' . implode(', ', $this->apiActionNames()) . '，已有模型不覆盖）');
        } elseif ($this->withApi) {
            $output->writeln('  API 动作：' . implode(', ', $this->apiActionNames()));
        }

        try {
            $this->assertWritable($output);
            $this->writeAll();
        } catch (\Throwable $e) {
            $this->rollback();
            $output->writeln('<error>生成失败，已回滚本次写入：' . $e->getMessage() . '</error>');
            return 1;
        }

        // 自动节点扫描（仅 API 时只扫描 api；常规生成时一并扫描 api 节点）
        if ($this->apiOnly) {
            $scan = NodeService::scan('api');
        } else {
            $scan = NodeService::scan($this->targetApp);
            if ($this->withApi) {
                $apiScan = NodeService::scan('api');
                foreach (['add', 'update', 'enable', 'none', 'disable', 'skip'] as $key) {
                    $scan[$key] = (int) ($scan[$key] ?? 0) + (int) ($apiScan[$key] ?? 0);
                }
                $scan['errors'] = array_merge($scan['errors'], $apiScan['errors']);
            }
        }
        NodeService::clearCache();

        $output->writeln('<info>生成完成，文件清单：</info>');
        foreach ($this->written as $file) {
            $output->writeln('  + ' . $this->relative($file));
        }
        $output->writeln('  节点扫描：新增 ' . $scan['add'] . ' 个，更新 ' . $scan['update'] . ' 个，无变化 ' . $scan['none'] . ' 个');
        foreach ($scan['errors'] as $error) {
            $output->writeln('<error>  ! 控制器加载失败已跳过：' . $error . '</error>');
        }
        $output->writeln('<comment>下一步操作指引：</comment>');
        // 接口地址与权限节点按首个已选动作生成示例（list 优先）
        $firstAction = $this->apiActionNames()[0] ?? 'list';
        if ($this->apiOnly) {
            $apiName = ($this->apiVersion === ApiRoutes::defaultVersion() ? '' : $this->apiVersion . '/')
                . $this->controllerLower . '/' . $firstAction;
            $output->writeln('  1) 接口地址：' . ApiRoutes::prefix($this->apiVersion) . '/' . $this->controllerLower . '/' . $firstAction . '（需 Token 与签名）');
            $output->writeln('  2) 权限节点：' . ApiRoutes::sign($apiName) . '（到「角色管理」勾选后即可访问）');
            $output->writeln('  3) 接口说明：打开「接口管理 / 接口文档」查看入参与返回定义');
            return 0;
        }
        $output->writeln('  1) 到「菜单管理」新增菜单，绑定节点 ' . Node::sign($this->targetApp, $this->controller, 'index'));
        $output->writeln('  2) 到「角色管理」为角色勾选 ' . $this->targetApp . '/' . Node::controller($this->controller) . '/* 节点后分配给管理员');
        $output->writeln('  3) 访问 /' . $this->targetApp . '/' . $this->controllerLower . '/index 验证增删改查');
        if ($this->withApi) {
            $apiName = ($this->apiVersion === ApiRoutes::defaultVersion() ? '' : $this->apiVersion . '/')
                . $this->controllerLower . '/' . $firstAction;
            $output->writeln('  4) API 接口（' . $this->apiVersion . '）：' . ApiRoutes::prefix($this->apiVersion)
                . '/' . $this->controllerLower . '/' . $firstAction . '（需 Token 与签名，权限节点 ' . ApiRoutes::sign($apiName) . '）');
        }
        return 0;
    }

    // ------------------------------------------------------------------
    // 参数处理
    // ------------------------------------------------------------------

    /**
     * 读取并校验命令行参数
     * @param Input  $input
     * @param Output $output
     * @return bool
     */
    protected function readOptions(Input $input, Output $output): bool
    {
        $this->targetApp      = strtolower(trim((string) $input->getOption('app'))) ?: 'admin';
        $this->table    = strtolower(trim((string) $input->getOption('table')));
        $controller     = trim((string) $input->getOption('controller'));
        $this->module   = trim((string) $input->getOption('module'));
        $this->title    = trim((string) $input->getOption('title'));
        $this->withApi    = $this->boolOpt($input, 'api');
        $this->apiOnly    = $this->boolOpt($input, 'api-only');
        // 仅生成 API 时必然包含 API 控制器与验证器
        if ($this->apiOnly) {
            $this->withApi = true;
        }
        $this->apiVersion = strtolower(trim((string) $input->getOption('api-version'))) ?: ApiRoutes::defaultVersion();
        // API 动作：列表/详情/增删改均按勾选输出，至少选择一项
        $actionsRaw = $input->getOption('api-actions');
        $actionsRaw = $actionsRaw === null ? 'list,detail,save,update,remove' : strtolower(trim((string) $actionsRaw));
        $actions    = $actionsRaw === '' ? [] : array_values(array_unique(array_map('trim', explode(',', $actionsRaw))));
        if ($actions === []) {
            $output->writeln('<error>--api-actions 至少选择一项（list,detail,save,update,remove）</error>');
            return false;
        }
        foreach ($actions as $action) {
            if (!in_array($action, ['list', 'detail', 'save', 'update', 'remove'], true)) {
                $output->writeln('<error>--api-actions 仅支持 list,detail,save,update,remove（逗号分隔）：' . $action . '</error>');
                return false;
            }
        }
        $this->apiActions = [
            'list'   => in_array('list', $actions, true),
            'detail' => in_array('detail', $actions, true),
            'save'   => in_array('save', $actions, true),
            'update' => in_array('update', $actions, true),
            'remove' => in_array('remove', $actions, true),
        ];
        $this->withPage   = $this->boolOpt($input, 'page');
        $this->withExport = $this->boolOpt($input, 'export');
        $this->withImport = $this->boolOpt($input, 'import');
        $this->withBatch  = $this->boolOpt($input, 'batch');
        $this->withUpdate = $this->boolOpt($input, 'update');
        $this->withRemove = $this->boolOpt($input, 'remove');
        $this->withInline = $this->boolOpt($input, 'inline');
        $this->withTab    = $this->boolOpt($input, 'tab');
        // 未生成修改功能时行内编辑无处落地，自动关闭
        if (!$this->withUpdate) {
            $this->withInline = false;
        }
        $this->tree       = $this->boolOpt($input, 'tree');
        $this->treePid    = trim((string) $input->getOption('tree-pid'));
        $this->force      = $this->boolOpt($input, 'force');
        $softOpt          = $input->getOption('soft');
        $this->softDelete = $softOpt === null || trim((string) $softOpt) === ''
            ? true
            : trim((string) $softOpt) === '1';

        $fieldsJson = trim((string) $input->getOption('fields'));
        if ($fieldsJson !== '') {
            $decoded = json_decode($fieldsJson, true);
            if (!is_array($decoded)) {
                $output->writeln('<error>--fields 字段配置必须是 JSON 数组</error>');
                return false;
            }
            $this->fieldConfig = $this->parseFieldConfig($decoded);
        }

        if ($this->targetApp === 'common' || $this->targetApp === 'api') {
            $output->writeln('<error>--app 不能为 common 或 api，请指定 admin 或业务应用</error>');
            return false;
        }
        if (preg_match('/^v\d+$/', $this->apiVersion) !== 1
            || !isset(ApiRoutes::versions()[$this->apiVersion])) {
            $output->writeln('<error>--api-version 未登记：' . $this->apiVersion
                . '，请在 config/freeadmin.php 的 api.versions 中配置，当前可用：'
                . implode(', ', array_keys(ApiRoutes::versions())) . '</error>');
            return false;
        }
        if (!is_dir(root_path('app') . $this->targetApp . DIRECTORY_SEPARATOR . 'controller')) {
            $output->writeln('<error>应用不存在：app/' . $this->targetApp . '，请先执行 php think freeadmin:app --name=' . $this->targetApp . '</error>');
            return false;
        }
        if ($this->table === '') {
            $output->writeln('<error>必须指定 --table</error>');
            return false;
        }
        // 自动补表前缀
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        $prefix = $prefix === '' ? 'fa_' : $prefix;
        if (!str_starts_with($this->table, $prefix)) {
            $this->table = $prefix . $this->table;
        }
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $this->table)) {
            $output->writeln('<error>非法表名：' . $this->table . '</error>');
            return false;
        }
        $this->tableShort = substr($this->table, strlen($prefix));

        // 多表联查配置（表名已补前缀，主表字段在此处校验）
        try {
            $this->joinConfig = JoinConfigService::normalize((string) $input->getOption('joins'), $this->table);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return false;
        }

        if ($controller === '') {
            $controller = $this->studly($this->tableShort);
        }
        if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller)) {
            $output->writeln('<error>--controller 必须为大驼峰字母数字，如 Goods、ArticleCategory</error>');
            return false;
        }
        $this->controller       = $controller;
        $this->controllerLower  = $this->snake($controller);
        $this->module  = $this->module !== '' ? $this->module : ($this->targetApp === 'admin' ? $this->tableShort : $this->targetApp);
        $this->title   = $this->title !== '' ? $this->title : $controller;

        return true;
    }

    /**
     * 解析字段配置（按字段名索引，仅保留合法项）
     * @param array $rows
     * @return array<string,array>
     */
    protected function parseFieldConfig(array $rows): array
    {
        $config = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '' || preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                continue;
            }
            $config[$name] = $row;
        }

        return $config;
    }

    /**
     * 选项布尔值
     * @param Input  $input
     * @param string $name
     * @return bool
     */
    protected function boolOpt(Input $input, string $name): bool
    {
        return trim((string) $input->getOption($name)) === '1';
    }

    /**
     * 下划线转大驼峰
     * @param string $value
     * @return string
     */
    protected function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $value)));
    }

    /**
     * 大驼峰转下划线（小写）
     * @param string $value
     * @return string
     */
    protected function snake(string $value): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $value));
    }

    /**
     * 相对路径（输出用）
     * @param string $path
     * @return string
     */
    protected function relative(string $path): string
    {
        return str_replace(root_path(), '', str_replace(DIRECTORY_SEPARATOR, '/', $path));
    }

    // ------------------------------------------------------------------
    // 表结构读取与字段分析
    // ------------------------------------------------------------------

    /**
     * 读取表结构（SHOW FULL COLUMNS）
     * @param Output $output
     * @return void
     */
    protected function loadColumns(Output $output): void
    {
        $rows = TableSchemaService::columns($this->table);
        if ($rows === []) {
            throw new \RuntimeException('数据表不存在或无字段：' . $this->table);
        }
        $this->columns = $rows;
        $this->pk      = TableSchemaService::primaryKey($rows);

        // 软删除自动判定
        $hasDeleteTime = in_array('delete_time', array_column($rows, 'Field'), true);
        if (!$hasDeleteTime) {
            $this->softDelete = false;
        }
        $output->writeln('  主键：' . $this->pk . '    软删除：' . ($this->softDelete ? '是' : '否'));

        $this->fields = TableSchemaService::analyze($rows, $this->pk);
        if ($this->fields === []) {
            throw new \RuntimeException('没有可生成的字段');
        }

        // 应用后台字段配置（控件、选项、搜索、校验、排序）
        $this->applyFieldConfig();
    }

    /**
     * 应用后台字段配置
     * 支持：标题、控件类型、选项/字典、表单/列表显示、搜索方式、必填、唯一、排序
     * @return void
     */
    protected function applyFieldConfig(): void
    {
        if ($this->fieldConfig === []) {
            return;
        }

        foreach ($this->fields as &$field) {
            $cfg = $this->fieldConfig[$field['name']] ?? null;
            if (!is_array($cfg)) {
                continue;
            }

            // 字段标题（覆盖数据库注释）
            $title = trim((string) ($cfg['title'] ?? ''));
            if ($title !== '') {
                $field['comment'] = $title;
            }

            // 控件类型
            $component = strtolower(trim((string) ($cfg['component'] ?? '')));
            if (in_array($component, TableSchemaService::COMPONENTS, true)) {
                $field['component'] = $component;
            }

            // 选项 / 字典
            $optionText = trim((string) ($cfg['option_text'] ?? ''));
            if ($optionText !== '') {
                if (preg_match('/^dict\s*[：:]\s*([a-zA-Z0-9_]+)$/u', $optionText, $match) === 1) {
                    $field['options'] = [];
                    $field['dict']    = $match[1];
                } else {
                    $options = $this->parseOptionText($optionText);
                    if ($options !== []) {
                        $field['options'] = $options;
                        $field['dict']    = '';
                    }
                }
            } elseif (isset($cfg['options']) && is_array($cfg['options'])) {
                $options = $this->normalizeOptions($cfg['options']);
                if ($options !== []) {
                    $field['options'] = $options;
                    $field['dict']    = '';
                }
            }
            if (array_key_exists('dict', $cfg)) {
                $dict = trim((string) $cfg['dict']);
                if ($dict === '' || preg_match('/^[a-zA-Z0-9_]+$/', $dict) === 1) {
                    $field['dict'] = $dict;
                }
            }

            // 选择类控件必须有可选项，否则回退为文本，避免生成空控件
            if (in_array($field['component'], ['select', 'radio', 'checkbox'], true)
                && $field['options'] === [] && $field['dict'] === '') {
                $field['component'] = 'text';
            }

            // 显示与搜索
            if (array_key_exists('form', $cfg)) {
                $field['form'] = (int) $cfg['form'] === 1;
            }
            if (array_key_exists('list', $cfg)) {
                $field['list'] = (int) $cfg['list'] === 1;
            }
            if (isset($cfg['search'])) {
                $search = strtolower(trim((string) $cfg['search']));
                if (in_array($search, ['none', 'like', 'equal', 'range'], true)) {
                    $field['search'] = $search;
                }
            }
            if ($field['component'] === 'checkbox' && $field['search'] === 'equal') {
                // 多选字段存储为逗号分隔，精确匹配无法命中，统一关闭
                $field['search'] = 'none';
            }

            // 校验规则
            if (array_key_exists('require', $cfg)) {
                $this->toggleRule($field, 'require', (int) $cfg['require'] === 1);
            }
            if (array_key_exists('unique', $cfg)) {
                $field['unique'] = (int) $cfg['unique'] === 1;
                $this->toggleRule($field, 'UNIQUE', $field['unique']);
            }
            $this->syncInRule($field);

            // 排序
            $field['sort'] = (int) ($cfg['sort'] ?? $field['sort']);
        }
        unset($field);

        // 按配置顺序重排字段（表单与列表共用）
        uasort($this->fields, static fn(array $a, array $b): int => ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0));
    }

    /**
     * 树状数据参数校验（--tree=1 时必须指定有效的整型上级字段）
     * @param Output $output
     * @return bool
     */
    protected function prepareTree(Output $output): bool
    {
        if (!$this->tree) {
            $this->treePid = '';
            return true;
        }
        $pid = $this->treePid;
        if ($pid === '') {
            // 未指定时自动探测常见上级字段
            foreach (['pid', 'parent_id', 'parentid', 'father_id'] as $guess) {
                if (isset($this->fields[$guess])) {
                    $pid = $guess;
                    break;
                }
            }
        }
        if ($pid === '' || preg_match('/^[A-Za-z0-9_]+$/', $pid) !== 1 || !isset($this->fields[$pid])) {
            $output->writeln('<error>树状数据必须指定存在的上级 ID 字段（--tree-pid），当前：' . ($pid !== '' ? $pid : '未指定') . '</error>');
            return false;
        }
        if ($pid === $this->pk) {
            $output->writeln('<error>上级 ID 字段不能为主键：' . $pid . '</error>');
            return false;
        }
        if (!in_array($this->fields[$pid]['db_type'], ['int', 'bigint', 'mediumint', 'smallint', 'tinyint'], true)) {
            $output->writeln('<error>上级 ID 字段必须为整型：' . $pid . '</error>');
            return false;
        }
        $this->treePid = $pid;
        // 上级字段必须出现在表单中，否则无法选择上级
        $this->fields[$pid]['form'] = true;
        $output->writeln('  树状数据：是    上级字段：' . $pid . '    名称字段：' . $this->treeTitleField());

        return true;
    }

    /**
     * 树状数据的名称字段（用于上级下拉显示）
     * @return string
     */
    protected function treeTitleField(): string
    {
        foreach (['name', 'title', 'label', 'nickname', 'username'] as $guess) {
            if (isset($this->fields[$guess]) && !$this->fields[$guess]['is_system']) {
                return $guess;
            }
        }
        foreach ($this->fields as $field) {
            if (!$field['is_pk'] && !$field['is_system'] && $field['name'] !== $this->treePid
                && in_array($field['component'], ['text', 'textarea'], true)) {
                return $field['name'];
            }
        }

        return $this->pk;
    }

    /**
     * 树形表格箭头所在的列表列（优先名称字段，回退首个非主键列表列）
     * @return string
     */
    protected function treeJsTitleField(): string
    {
        $name = $this->treeTitleField();
        foreach ($this->listFields() as $field) {
            if ($field['name'] === $name) {
                return $name;
            }
        }
        foreach ($this->listFields() as $field) {
            if (!$field['is_system'] && !$field['is_pk']) {
                return $field['name'];
            }
        }

        return $this->pk;
    }

    /**
     * 解析选项文本：1=启用,0=禁用（兼容 = : ：）
     * @param string $text
     * @return array<int,array{value:string,label:string}>
     */
    protected function parseOptionText(string $text): array
    {
        $items   = preg_split('/[,，;；]+/u', $text) ?: [];
        $options = [];
        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (preg_match('/^([0-9a-zA-Z_\-\.\+]+)\s*[=:：]\s*(.+)$/u', $item, $m) !== 1) {
                return [];
            }
            $options[] = ['value' => $m[1], 'label' => trim($m[2])];
        }

        return $options;
    }

    /**
     * 兼容前端数组形式的选项
     * @param array $items
     * @return array<int,array{value:string,label:string}>
     */
    protected function normalizeOptions(array $items): array
    {
        $options = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $value = trim((string) ($item['value'] ?? ''));
                $label = trim((string) ($item['label'] ?? ''));
            } else {
                $value = '';
                $label = trim((string) $item);
            }
            if ($value === '' || $label === '') {
                continue;
            }
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * 启用/关闭单条校验规则
     * @param array  $field
     * @param string $rule
     * @param bool   $on
     * @return void
     */
    protected function toggleRule(array &$field, string $rule, bool $on): void
    {
        $field['rules'] = array_values(array_filter(
            $field['rules'],
            static fn(string $item): bool => $item !== $rule
        ));
        if ($on) {
            $field['rules'][] = $rule;
        }
    }

    /**
     * 选项变化后同步 in 校验规则
     * 多选字段存储为逗号分隔字符串，不适用 in 规则
     * @param array $field
     * @return void
     */
    protected function syncInRule(array &$field): void
    {
        $field['rules'] = array_values(array_filter(
            $field['rules'],
            static fn(string $item): bool => !str_starts_with($item, 'in:')
        ));
        if ($field['options'] !== [] && $field['component'] !== 'checkbox') {
            $field['rules'][] = 'in:' . implode(',', array_column($field['options'], 'value'));
        }
    }

    /**
     * 敏感字段（不进入表单、不进入列表）
     * @param string $name
     * @return bool
     */
    protected function isSensitive(string $name): bool
    {
        return TableSchemaService::isSensitive($name);
    }

    /**
     * 表单字段
     * @return array
     */
    protected function formFields(): array
    {
        return array_values(array_filter($this->fields, fn($f) => $f['form']));
    }

    /**
     * 列表字段
     * @return array
     */
    protected function listFields(): array
    {
        return array_values(array_filter($this->fields, fn($f) => $f['list']));
    }

    /**
     * 可关键字模糊搜索的字段
     * @return array<string>
     */
    protected function searchFields(): array
    {
        $list = [];
        foreach ($this->fields as $field) {
            if ($field['search'] === 'like' && count($list) < 3) {
                $list[] = $field['name'];
            }
        }
        if ($list === []) {
            foreach ($this->fields as $field) {
                if (in_array($field['component'], ['text', 'textarea'], true) && !$field['is_system']) {
                    $list[] = $field['name'];
                    break;
                }
            }
        }
        return $list;
    }

    /**
     * 独立搜索条件字段（select/switch/时间）
     * @return array
     */
    protected function filterFields(): array
    {
        return array_values(array_filter($this->fields, fn($f) => in_array($f['search'], ['equal', 'range'], true)));
    }

    /**
     * 列表接口允许接收的查询参数名（区间字段拆为 _start / _end）
     * @return array<string>
     */
    protected function filterParamNames(): array
    {
        $names = ['keyword'];
        foreach ($this->filterFields() as $field) {
            if ($field['search'] === 'range') {
                $names[] = $field['name'] . '_start';
                $names[] = $field['name'] . '_end';
                continue;
            }
            $names[] = $field['name'];
        }
        foreach ($this->joinFilterFields() as $field) {
            if ($field['search'] === 'range') {
                $names[] = $field['as'] . '_start';
                $names[] = $field['as'] . '_end';
                continue;
            }
            $names[] = $field['as'];
        }
        return array_values(array_unique($names));
    }

    /**
     * 默认参与导入的字段
     * @return array<string>
     */
    protected function importFields(): array
    {
        $list = [];
        foreach ($this->formFields() as $field) {
            if (in_array($field['component'], ['text', 'textarea', 'number', 'select', 'switch', 'date', 'datetime', 'radio', 'checkbox'], true)) {
                $list[] = $field['name'];
            }
        }
        return $list;
    }

    /**
     * 模型类名
     * @return string
     */
    protected function modelClass(): string
    {
        return $this->controller;
    }

    /**
     * 验证器类名
     * @return string
     */
    protected function validateClass(): string
    {
        return $this->controller . 'Validate';
    }

    /**
     * 允许排序的字段
     * @return array<string>
     */
    protected function sortFields(): array
    {
        $list = [$this->pk];
        foreach ($this->fields as $field) {
            if (in_array($field['name'], ['sort', 'id', 'create_time', 'update_time'], true) || $field['component'] === 'number') {
                $list[] = $field['name'];
            }
        }
        foreach ($this->joinFields() as $field) {
            $list[] = $field['as'];
        }
        return array_values(array_unique($list));
    }

    /**
     * 默认排序（文档约定：sort asc, id desc；无 sort 则 id desc；树状数据升序便于前端组装同层顺序）
     * @return string
     */
    protected function defaultOrder(): string
    {
        if ($this->tree) {
            return isset($this->fields['sort']) ? 'sort desc, ' . $this->pk . ' asc' : $this->pk . ' asc';
        }

        return isset($this->fields['sort']) ? 'sort asc, ' . $this->pk . ' desc' : $this->pk . ' desc';
    }

    // ------------------------------------------------------------------
    // 多表联查（主表别名 t，联查表 j1..j5，联查字段只读）
    // ------------------------------------------------------------------

    /**
     * 是否启用多表联查
     * @return bool
     */
    protected function hasJoins(): bool
    {
        return JoinConfigService::enabled($this->joinConfig);
    }

    /**
     * 联查表配置
     * @return array<int,array>
     */
    protected function joinTables(): array
    {
        return $this->hasJoins() ? $this->joinConfig['tables'] : [];
    }

    /**
     * 联查字段（附加所属表别名）
     * @return array<int,array>
     */
    protected function joinFields(): array
    {
        $list = [];
        foreach ($this->joinTables() as $table) {
            foreach ($table['fields'] as $field) {
                $field['alias'] = $table['alias'];
                $list[] = $field;
            }
        }

        return $list;
    }

    /**
     * 联查字段中需要独立搜索表单项的字段（精确匹配 / 时间区间）
     * @return array<int,array>
     */
    protected function joinFilterFields(): array
    {
        return array_values(array_filter(
            $this->joinFields(),
            static fn(array $field): bool => in_array($field['search'], ['equal', 'range'], true)
        ));
    }

    /**
     * 关键字模糊匹配列（联查场景带表别名）
     * @return array<string>
     */
    protected function keywordColumns(): array
    {
        $columns = [];
        foreach ($this->searchFields() as $name) {
            $columns[] = 't.' . $name;
        }
        foreach ($this->joinFields() as $field) {
            if ($field['search'] === 'like') {
                $columns[] = $field['alias'] . '.' . $field['name'];
            }
        }

        return $columns;
    }

    /**
     * 联查输出字段（主表全部 + 联查字段统一输出为 {别名}_{字段}）
     * @return string
     */
    protected function selectFieldList(): string
    {
        $fields = ['t.*'];
        foreach ($this->joinFields() as $field) {
            $fields[] = $field['alias'] . '.' . $field['name'] . ' AS ' . $field['as'];
        }

        return implode(', ', $fields);
    }

    /**
     * 联查场景默认排序（主表字段限定别名）
     * @return string
     */
    protected function defaultOrderQualified(): string
    {
        if ($this->tree) {
            return isset($this->fields['sort']) ? 't.sort desc, t.' . $this->pk . ' asc' : 't.' . $this->pk . ' asc';
        }

        return isset($this->fields['sort']) ? 't.sort asc, t.' . $this->pk . ' desc' : 't.' . $this->pk . ' desc';
    }

    /**
     * 当前生成模式的默认排序
     * @return string
     */
    protected function orderDefault(): string
    {
        return $this->hasJoins() ? $this->defaultOrderQualified() : $this->defaultOrder();
    }

    /**
     * 排序字段映射（前端字段 => 实际查询列，联查场景生成 SORT_MAP 常量）
     * @return string
     */
    protected function sortMapCode(): string
    {
        $pairs = [];
        foreach ($this->sortFields() as $name) {
            if (isset($this->fields[$name])) {
                $pairs[] = "'" . $name . "' => 't." . $name . "'";
                continue;
            }
            foreach ($this->joinFields() as $field) {
                if ($field['as'] === $name) {
                    $pairs[] = "'" . $name . "' => '" . $field['alias'] . '.' . $field['name'] . "'";
                    break;
                }
            }
        }

        return implode(', ', $pairs);
    }

    /**
     * 联查专用常量（SELECT_FIELDS / SORT_MAP），非联查返回空
     * @return string
     */
    protected function joinConstCode(): string
    {
        if (!$this->hasJoins()) {
            return '';
        }

        return "\n    /** 多表联查输出字段（联查字段以 {别名}_{字段} 命名，只读） */\n    protected const SELECT_FIELDS = '"
            . $this->escape($this->selectFieldList()) . "';\n"
            . "\n    /** 排序字段映射（前端字段 => 实际查询列） */\n    protected const SORT_MAP = [" . $this->sortMapCode() . "];\n";
    }

    /**
     * sortParam 返回值表达式（联查时经 SORT_MAP 转换为限定列）
     * @return string
     */
    protected function sortParamReturn(): string
    {
        return $this->hasJoins()
            ? "(self::SORT_MAP[\$field] ?? \$field) . ' ' . \$dir"
            : "\$field . ' ' . \$dir";
    }

    /**
     * 是否需要控制器级时间区间方法（联查时不走模型 scopeSearch）
     * @return bool
     */
    protected function needsRangeMethod(): bool
    {
        foreach (array_merge($this->filterFields(), $this->joinFilterFields()) as $field) {
            if ($field['search'] === 'range') {
                return true;
            }
        }

        return false;
    }

    /**
     * 构造列表查询方法体
     * 非联查：条件统一交给模型 scopeSearch；联查：主表别名 t，条件全部限定别名
     * @param bool $withSubject 是否追加主体隔离（API 控制器不生成主体方法）
     * @return string
     */
    protected function buildQueryBody(bool $withSubject = true): string
    {
        $subject = $this->subjectInject();
        if (!$this->hasJoins()) {
            if (!$withSubject) {
                return "        return \$this->model->scopeSearch(\$this->model->db(), \$params);\n";
            }
            return "        \$query = \$this->model->scopeSearch(\$this->model->db(), \$params);\n" . $subject['scope'];
        }

        $lines   = [];
        $lines[] = "        \$query = \$this->model->db()->alias('t');";
        if ($this->softDelete) {
            $lines[] = "        // 模型默认软删除条件带真实表名，联查后需移除并按别名显式追加";
            $lines[] = "        \$query->removeOption('soft_delete');";
        }
        foreach ($this->joinTables() as $table) {
            $on = $table['alias'] . '.' . $table['join_field'] . ' = t.' . $table['main_field'];
            if ($table['soft_delete']) {
                $on .= ' AND ' . $table['alias'] . '.delete_time IS NULL';
            }
            $join = $table['table'] . ' ' . $table['alias'];
            $lines[] = $table['type'] === 'inner'
                ? "        \$query->join('" . $join . "', '" . $on . "', 'INNER');"
                : "        \$query->leftJoin('" . $join . "', '" . $on . "');";
        }
        if ($this->softDelete) {
            $lines[] = "        \$query->whereNull('t.delete_time');";
        }
        foreach ($this->joinConditionLines($withSubject ? $subject['scope_join'] : '') as $line) {
            $lines[] = $line;
        }

        return implode("\n", $lines) . "\n        return \$query;\n";
    }

    /**
     * 联查查询条件语句（关键字 / 精确 / 时间区间 / 主体隔离）
     * @param string $subjectScope 主体隔离片段
     * @return array<string>
     */
    protected function joinConditionLines(string $subjectScope = ''): array
    {
        $lines = [];

        $keywords = $this->keywordColumns();
        if ($keywords !== []) {
            $lines[] = "        \$keyword = trim((string) (\$params['keyword'] ?? ''));";
            $lines[] = "        if (\$keyword !== '') {";
            $lines[] = "            \$like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], \$keyword) . '%';";
            $lines[] = "            \$query->where(function (\$q) use (\$like) {";
            foreach ($keywords as $index => $column) {
                $lines[] = "                \$q->" . ($index === 0 ? 'where' : 'whereOr') . "('" . $column . "', 'like', \$like);";
            }
            $lines[] = "            });";
            $lines[] = "        }";
        }

        foreach ($this->filterFields() as $field) {
            $name = $field['name'];
            if ($field['search'] === 'equal') {
                $lines[] = "        \$value = trim((string) (\$params['" . $name . "'] ?? ''));";
                $lines[] = "        if (\$value !== '') {";
                $lines[] = "            \$query->where('t." . $name . "', '=', \$value);";
                $lines[] = "        }";
            } elseif ($field['search'] === 'range') {
                $lines[] = "        \$this->applyRange(\$query, 't." . $name . "', " . ($field['is_int_time'] ? 'true' : 'false') . ',';
                $lines[] = "            trim((string) (\$params['" . $name . "_start'] ?? '')),";
                $lines[] = "            trim((string) (\$params['" . $name . "_end'] ?? '')));";
            }
        }
        foreach ($this->joinFilterFields() as $field) {
            $param  = $field['as'];
            $column = $field['alias'] . '.' . $field['name'];
            if ($field['search'] === 'equal') {
                $lines[] = "        \$value = trim((string) (\$params['" . $param . "'] ?? ''));";
                $lines[] = "        if (\$value !== '') {";
                $lines[] = "            \$query->where('" . $column . "', '=', \$value);";
                $lines[] = "        }";
            } else {
                $lines[] = "        \$this->applyRange(\$query, '" . $column . "', " . ($field['is_int_time'] ? 'true' : 'false') . ',';
                $lines[] = "            trim((string) (\$params['" . $param . "_start'] ?? '')),";
                $lines[] = "            trim((string) (\$params['" . $param . "_end'] ?? '')));";
            }
        }
        foreach (explode("\n", rtrim($subjectScope, "\n")) as $line) {
            if (trim($line) !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * 字符串列表转 PHP 数组字面量
     * @param array $items
     * @return string
     */
    protected function quoteList(array $items): string
    {
        return implode(', ', array_map(static fn($v) => "'" . str_replace("'", "\\'", (string) $v) . "'", $items));
    }

    // ------------------------------------------------------------------
    // 文件写入（快照 + 回滚）
    // ------------------------------------------------------------------

    /**
     * 检查目标文件是否可写，未加 --force 时存在则中止
     * @param Output $output
     * @return void
     */
    protected function assertWritable(Output $output): void
    {
        $exists = [];
        foreach ($this->targets() as $file) {
            if (is_file($file)) {
                $exists[] = $this->relative($file);
            }
        }
        if ($exists !== [] && !$this->force) {
            throw new \RuntimeException("以下文件已存在，如需覆盖请加 --force=1：\n    " . implode("\n    ", $exists));
        }
        if ($exists !== []) {
            $output->writeln('<comment>  --force=1，将覆盖 ' . count($exists) . ' 个已存在文件</comment>');
        }
    }

    /**
     * 全部目标文件路径
     * @return array<string>
     */
    protected function targets(): array
    {
        $appDir  = root_path('app') . $this->targetApp . DIRECTORY_SEPARATOR;
        $viewDir = $appDir . 'view' . DIRECTORY_SEPARATOR . $this->controllerLower . DIRECTORY_SEPARATOR;
        $jsDir   = $this->jsDir();

        if ($this->apiOnly) {
            // 接口管理：仅输出 API 控制器与验证器；模型不存在时补生成（已有模型绝不覆盖）
            $files = [];
            if (!is_file($this->modelFile())) {
                $files[] = $this->modelFile();
            }
            $files[] = $this->apiControllerDir() . $this->controller . '.php';
            $files[] = $this->apiValidateDir() . $this->controller . 'Validate.php';
            return $files;
        }

        $files = [
            $appDir . 'controller' . DIRECTORY_SEPARATOR . $this->controller . '.php',
            $appDir . 'model' . DIRECTORY_SEPARATOR . $this->modelClass() . '.php',
            $appDir . 'validate' . DIRECTORY_SEPARATOR . $this->validateClass() . '.php',
            $viewDir . 'index.html',
            $viewDir . 'add.html',
            $jsDir . $this->controllerLower . '.js',
        ];
        if ($this->withUpdate) {
            $files[] = $viewDir . 'edit.html';
        }
        if ($this->withImport) {
            $files[] = $viewDir . 'import.html';
        }
        if ($this->withApi) {
            $files[] = $this->apiControllerDir() . $this->controller . '.php';
            $files[] = $this->apiValidateDir() . $this->controller . 'Validate.php';
        }
        return $files;
    }

    /**
     * 生成全部文件
     * @return void
     */
    protected function writeAll(): void
    {
        $appDir  = root_path('app') . $this->targetApp . DIRECTORY_SEPARATOR;
        $viewDir = $appDir . 'view' . DIRECTORY_SEPARATOR . $this->controllerLower . DIRECTORY_SEPARATOR;
        $jsDir   = $this->jsDir();

        if ($this->apiOnly) {
            // 已有模型不覆盖，仅补缺失模型，避免接口升级回写业务模型
            if (!is_file($this->modelFile())) {
                $this->writeFile($this->modelFile(), $this->modelCode());
            }
            $this->writeFile($this->apiControllerDir() . $this->controller . '.php', $this->apiControllerCode());
            $this->writeFile($this->apiValidateDir() . $this->controller . 'Validate.php', $this->apiValidateCode());
            return;
        }

        $this->writeFile($appDir . 'controller' . DIRECTORY_SEPARATOR . $this->controller . '.php', $this->controllerCode());
        $this->writeFile($appDir . 'model' . DIRECTORY_SEPARATOR . $this->modelClass() . '.php', $this->modelCode());
        $this->writeFile($appDir . 'validate' . DIRECTORY_SEPARATOR . $this->validateClass() . '.php', $this->validateCode());
        $this->writeFile($viewDir . 'index.html', $this->indexViewCode());
        $this->writeFile($viewDir . 'add.html', $this->formViewCode('add'));
        if ($this->withUpdate) {
            $this->writeFile($viewDir . 'edit.html', $this->formViewCode('edit'));
        }
        $this->writeFile($jsDir . $this->controllerLower . '.js', $this->jsCode());

        if ($this->withImport) {
            $this->writeFile($viewDir . 'import.html', $this->importViewCode());
        }
        if ($this->withApi) {
            $this->writeFile($this->apiControllerDir() . $this->controller . '.php', $this->apiControllerCode());
            $this->writeFile($this->apiValidateDir() . $this->controller . 'Validate.php', $this->apiValidateCode());
        }
    }

    /**
     * 模型文件路径
     * @return string
     */
    protected function modelFile(): string
    {
        return root_path('app') . $this->targetApp . DIRECTORY_SEPARATOR . 'model' . DIRECTORY_SEPARATOR . $this->modelClass() . '.php';
    }

    /**
     * API 控制器输出目录：默认版本写顶层，其余版本写 controller/{版本}/
     * @return string
     */
    protected function apiControllerDir(): string
    {
        $dir = root_path('app') . 'api' . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR;
        return $this->apiVersion === ApiRoutes::defaultVersion()
            ? $dir
            : $dir . $this->apiVersion . DIRECTORY_SEPARATOR;
    }

    /**
     * API 验证器输出目录（与控制器版本目录保持一致，避免同名类冲突）
     * @return string
     */
    protected function apiValidateDir(): string
    {
        $dir = root_path('app') . 'api' . DIRECTORY_SEPARATOR . 'validate' . DIRECTORY_SEPARATOR;
        return $this->apiVersion === ApiRoutes::defaultVersion()
            ? $dir
            : $dir . $this->apiVersion . DIRECTORY_SEPARATOR;
    }

    /**
     * API 控制器命名空间
     * @return string
     */
    protected function apiControllerNamespace(): string
    {
        return 'app\\api\\controller'
            . ($this->apiVersion === ApiRoutes::defaultVersion() ? '' : '\\' . $this->apiVersion);
    }

    /**
     * API 验证器命名空间
     * @return string
     */
    protected function apiValidateNamespace(): string
    {
        return 'app\\api\\validate'
            . ($this->apiVersion === ApiRoutes::defaultVersion() ? '' : '\\' . $this->apiVersion);
    }

    /**
     * 页面脚本输出目录：public/static/js/{app}/
     * 与 view/public/page.html 的 js_base（/static/js）+ page_script（{app}/{controller}）保持一致
     * @return string
     */
    protected function jsDir(): string
    {
        return root_path() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR
            . 'js' . DIRECTORY_SEPARATOR . $this->targetApp . DIRECTORY_SEPARATOR;
    }

    /**
     * 写单个文件（先记录快照，便于失败回滚）
     * @param string $path
     * @param string $content
     * @return void
     */
    protected function writeFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('目录创建失败：' . $dir);
        }
        $this->snapshot[$path] = is_file($path) ? (string) file_get_contents($path) : null;
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException('文件写入失败：' . $path);
        }
        $this->written[] = $path;
    }

    /**
     * 失败回滚（新文件删除，覆盖文件还原）
     * @return void
     */
    protected function rollback(): void
    {
        foreach (array_reverse($this->snapshot, true) as $path => $origin) {
            if ($origin === null) {
                if (is_file($path)) {
                    @unlink($path);
                }
            } else {
                @file_put_contents($path, $origin);
            }
        }
        $this->snapshot = [];
        $this->written  = [];
    }

    // ------------------------------------------------------------------
    // 代码模板
    // ------------------------------------------------------------------

    /**
     * 生成控制器代码
     * @return string
     */
    protected function controllerCode(): string
    {
        $form    = $this->formFields();
        $subject = $this->subjectInject();

        $intTime  = [];
        $exportCols = [];
        foreach ($this->fields as $field) {
            if ($field['is_int_time']) {
                $intTime[] = $field['name'];
            }
            if ($field['list'] && !$field['is_system']) {
                $exportCols[] = "'" . $field['name'] . "' => '" . $this->escape($field['comment']) . "'";
            }
        }
        $systemCols = [];
        foreach (['create_time', 'update_time'] as $name) {
            if (isset($this->fields[$name])) {
                $systemCols[] = "'" . $name . "' => '" . ($name === 'create_time' ? '创建时间' : '更新时间') . "'";
            }
        }
        $exportCols = array_merge($exportCols, $systemCols);
        // 联查字段导出列（只读输出）
        if ($this->hasJoins()) {
            $joinCols = [];
            foreach ($this->joinFields() as $field) {
                $joinCols[] = "'" . $field['as'] . "' => '" . $this->escape($field['title']) . "'";
            }
            $exportCols = array_merge(array_slice($exportCols, 0, count($exportCols) - count($systemCols)), $joinCols, $systemCols);
        }
        if ($exportCols === []) {
            $exportCols = ["'" . $this->pk . "' => 'ID'"];
        }

        $map = [
            '__CTRL_NS__'        => 'app\\' . $this->targetApp . '\\controller',
            '__MODEL_NS__'       => 'app\\' . $this->targetApp . '\\model\\' . $this->modelClass(),
            '__MODEL__'          => $this->modelClass() . 'Model',
            '__VALIDATE_NS__'    => 'app\\' . $this->targetApp . '\\validate\\' . $this->validateClass(),
            '__VALIDATE__'       => $this->validateClass(),
            '__CONTROLLER__'     => $this->controller,
            '__TABLE__'          => $this->table,
            '__APP__'            => $this->targetApp,
            '__MODULE__'         => $this->module,
            '__TITLE__'          => $this->title,
            '__TIME__'           => date('Y-m-d H:i:s'),
            '__VIEW__'           => $this->controllerLower,
            '__PK__'             => $this->pk,
            '__SEARCH_FIELDS__'  => $this->quoteList($this->searchFields()),
            '__SORT_FIELDS__'    => $this->quoteList($this->sortFields()),
            '__FORM_FIELDS__'    => $this->quoteList(array_column($form, 'name')),
            '__FILTER_FIELDS__'  => $this->quoteList($this->filterParamNames()),
            '__INT_TIME_FIELDS__' => $this->quoteList($intTime),
            '__EXPORT_COLUMNS__' => implode(', ', $exportCols),
            '__SELECT_FIELD_CONST__' => $this->joinConstCode(),
            '__SORT_RETURN__'    => $this->sortParamReturn(),
            '__BUILD_QUERY_BODY__' => $this->buildQueryBody(),
            '__RANGE_METHOD__'   => $this->hasJoins() && $this->needsRangeMethod() ? $this->rangeMethodCode() : '',
            '__SORT_DEFAULT__'   => $this->orderDefault(),
            '__INDEX_QUERY__'    => $this->indexQueryCode(),
            '__TREE_USE__'       => $this->tree ? "use app\\common\\library\\Tree;\n" : '',
            '__TREE_CONST__'     => $this->tree
                ? "\n    /** 上级字段（树状数据） */\n    protected const TREE_PID = '" . $this->treePid . "';\n\n    /** 名称字段（上级下拉显示） */\n    protected const TREE_TITLE = '" . $this->treeTitleField() . "';\n"
                : '',
            '__TREE_PAGE_ADD__'  => $this->tree ? ", 'parents' => \$this->parentOptions(0)" : '',
            '__TREE_PAGE_EDIT__' => $this->tree ? ", 'parents' => \$this->parentOptions(\$id)" : '',
            '__TREE_GUARD_EDIT__' => $this->tree ? $this->treeGuardEditCode() : '',
            '__TREE_GUARD_DELETE__' => $this->tree ? $this->treeGuardDeleteCode() : '',
            '__TREE_METHODS__'   => $this->tree ? $this->treeMethodsCode() : '',
            '__STATUS_METHOD__'  => isset($this->fields['status']) ? $this->statusMethodCode() : '',
            '__EXPORT_METHOD__'  => $this->withExport ? $this->exportMethodCode($intTime) : '',
            '__IMPORT_METHOD__'  => $this->withImport ? $this->importMethodCode() : '',
            '__INLINE_METHOD__'  => $this->withInline ? $this->inlineMethodCode() : '',
            '__FORMAT_BLOCK__'   => $this->formatBlock(),
            '__IMPORT_FIELDS__'  => $this->quoteList(array_merge([$this->pk], $this->importFields())),
            '__SUBJECT_USE__'         => $subject['use'],
            '__SUBJECT_CONST__'       => $subject['const'],
            '__SUBJECT_SCOPE__'       => $subject['scope'],
            '__SUBJECT_FILL_ADD__'    => $subject['fill_add'],
            '__SUBJECT_FILL_EDIT__'   => $subject['fill_edit'],
            '__SUBJECT_GUARD_EDIT__'  => $subject['guard_edit'],
            '__SUBJECT_GUARD_DEL__'   => $subject['guard_del'],
            '__TRASH_USE__'           => $this->withRemove ? "use app\\common\\service\\TrashService;\n" : '',
            '__SUBJECT_METHODS__'     => $subject['methods'],
        ];
        // 修改/删除功能按选项生成：关闭时不输出对应方法与权限节点
        $map['__EDIT_METHOD__']   = $this->withUpdate ? strtr($this->editMethodTemplate(), $map) : '';
        $map['__DELETE_METHOD__'] = $this->withRemove ? strtr($this->deleteMethodTemplate(), $map) : '';

        return strtr($this->controllerTemplate(), $map);
    }

    /**
     * 列表查询代码（树状数据不分页，一次返回全部用于前端组装树）
     * @return string
     */
    protected function indexQueryCode(): string
    {
        $field = $this->hasJoins() ? '->field(self::SELECT_FIELDS)' : '';
        if ($this->tree) {
            return "        \$params = \$this->only(self::FILTER_FIELDS);\n"
                . "        \$list   = \$this->buildQuery(\$params)" . $field . "->order(\$this->sortParam())->select()->toArray();\n\n"
                . "        return \$this->table(\$list, count(\$list));";
        }

        return "        [\$page, \$limit] = \$this->pageParam();\n"
            . "        \$params = \$this->only(self::FILTER_FIELDS);\n"
            . "        \$count  = \$this->buildQuery(\$params)->count();\n"
            . "        \$list   = \$this->buildQuery(\$params)" . $field . "->order(\$this->sortParam())->page(\$page, \$limit)->select()->toArray();\n\n"
            . "        return \$this->table(\$list, \$count);";
    }

    /**
     * 编辑时树状校验（上级不能是自己或自己的子级）
     * @return string
     */
    protected function treeGuardEditCode(): string
    {
        $model = $this->modelClass() . 'Model';

        return "        \$pid = (int) (\$data[self::TREE_PID] ?? 0);\n"
            . "        if (\$pid === \$id) {\n            return \$this->error('上级不能选择自己');\n        }\n"
            . "        if (\$pid > 0) {\n"
            . "            \$rows = " . $model . "::field('" . $this->pk . ",' . self::TREE_PID)->select()->toArray();\n"
            . "            if (in_array(\$pid, Tree::childrenIds(\$rows, \$id, '" . $this->pk . "', self::TREE_PID), true)) {\n"
            . "                return \$this->error('上级不能选择自己的子级');\n            }\n        }\n";
    }

    /**
     * 删除时树状校验（存在子级时禁止删除）
     * @return string
     */
    protected function treeGuardDeleteCode(): string
    {
        $model = $this->modelClass() . 'Model';

        return "        // 树状数据：存在子级时禁止删除，避免产生孤儿节点\n"
            . "        \$children = " . $model . "::whereIn(self::TREE_PID, \$ids)->column('" . $this->pk . "');\n"
            . "        if (\$children !== []) {\n            return \$this->error('所选数据包含子级，请先删除子级');\n        }\n";
    }

    /**
     * 树状数据处理方法（上级下拉 / 树转层级列表）
     * @return string
     */
    protected function treeMethodsCode(): string
    {
        $tpl = <<<'PHP'

    /**
     * 上级下拉选项（树形层级；编辑时排除自身与子级）
     * @param int $excludeId
     * @return array
     */
    protected function parentOptions(int $excludeId = 0): array
    {
        $rows = __MODEL__::order('__SORT_DEFAULT__')->field('__PK__,' . self::TREE_PID . ',__TREE_TITLE__')->select()->toArray();
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId, '__PK__', self::TREE_PID);
            $rows   = array_values(array_filter($rows, static fn(array $row): bool => !in_array((int) $row['__PK__'], $remove, true)));
        }
        $tree = Tree::list2tree($rows, '__PK__', self::TREE_PID);
        $list = [['id' => 0, 'name' => '顶级', 'level' => 0]];

        return array_merge($list, $this->flattenTree($tree, 0));
    }

    /**
     * 树转层级列表（上级下拉带缩进）
     * @param array $nodes
     * @param int   $level
     * @return array
     */
    protected function flattenTree(array $nodes, int $level): array
    {
        $list = [];
        foreach ($nodes as $node) {
            $list[] = ['id' => (int) $node['__PK__'], 'name' => str_repeat('　', $level) . (string) ($node['__TREE_TITLE__'] ?? '')];
            if (!empty($node['children'])) {
                $list = array_merge($list, $this->flattenTree($node['children'], $level + 1));
            }
        }

        return $list;
    }
PHP;

        return strtr($tpl, [
            '__MODEL__'        => $this->modelClass() . 'Model',
            '__PK__'           => $this->pk,
            '__TREE_TITLE__'   => $this->treeTitleField(),
            '__SORT_DEFAULT__' => $this->defaultOrder(),
        ]) . "\n";
    }

    /**
     * 主体绑定注入片段（目标应用绑定主体表且业务表包含 subject_id 列时启用）
     * 启用后生成的 CRUD 自动按主体过滤列表、填充保存值与校验记录归属（超管不受限）
     * @return array<string,string>
     */
    protected function subjectInject(): array
    {
        if ($this->subjectInject !== []) {
            return $this->subjectInject;
        }
        $profile = AppProfile::get($this->targetApp);
        $enabled = !empty($profile['subject']['enabled']) && isset($this->fields['subject_id']);
        if (!$enabled) {
            return $this->subjectInject = [
                'use'          => '',
                'const'        => '',
                'scope'        => "        return \$query;\n",
                'fill_add'     => '',
                'fill_edit'    => '',
                'guard_edit'   => '',
                'guard_del'    => '',
                'guard_import' => '',
                'fill_import'  => '',
                'guard_inline' => '',
                'scope_status' => '',
                'scope_join'   => '',
                'methods'      => '',
            ];
        }

        $methods = <<<'PHP'

    /**
     * 当前管理员主体 ID（0 表示平台级/未绑定）
     * @return int
     */
    protected function subjectId(): int
    {
        return SubjectService::currentId('__APP__');
    }

    /**
     * 是否不受主体限制（超管可跨主体管理）
     * @return bool
     */
    protected function subjectFree(): bool
    {
        return (int) ($this->admin['is_super'] ?? 0) === 1;
    }

    /**
     * 列表查询追加主体过滤
     * @param BaseQuery $query
     * @return BaseQuery
     */
    protected function applySubjectScope(BaseQuery $query): BaseQuery
    {
        if (!$this->subjectFree()) {
            $query->where(self::SUBJECT_FIELD, $this->subjectId());
        }
        return $query;
    }

    /**
     * 保存时填充主体 ID（普通管理员强制本主体，超管保留提交值）
     * @param array      $data
     * @param array|null $row
     * @return array
     */
    protected function fillSubject(array $data, ?array $row = null): array
    {
        if ($this->subjectFree()) {
            if (!array_key_exists(self::SUBJECT_FIELD, $data)) {
                $data[self::SUBJECT_FIELD] = $row !== null ? (int) ($row[self::SUBJECT_FIELD] ?? 0) : 0;
            }
            return $data;
        }
        $data[self::SUBJECT_FIELD] = $this->subjectId();
        return $data;
    }

    /**
     * 校验记录归属当前主体（超管跳过）
     * @param mixed $row
     * @return void
     */
    protected function assertSubjectRow($row): void
    {
        if ($this->subjectFree()) {
            return;
        }
        if ((int) ($row[self::SUBJECT_FIELD] ?? 0) !== $this->subjectId()) {
            throw new ApiException(403, '无权操作其他主体的数据');
        }
    }
PHP;

        return $this->subjectInject = [
            'use'          => "use app\\common\\exception\\ApiException;\nuse app\\common\\service\\SubjectService;\n",
            'const'        => "\n    /** 主体绑定：数据按管理员所属主体隔离（超管不受限） */\n    protected const SUBJECT_FIELD = 'subject_id';\n\n",
            'scope'        => "        return \$this->applySubjectScope(\$query);\n",
            'fill_add'     => "        \$data = \$this->fillSubject(\$data);\n",
            'fill_edit'    => "        \$data = \$this->fillSubject(\$data, \$row->toArray());\n",
            'guard_edit'   => "        \$this->assertSubjectRow(\$row);\n",
            'guard_del'    => "            \$this->assertSubjectRow(\$row);\n",
            'guard_import' => "                if (!\$isNew) {\n                    \$this->assertSubjectRow(\$model);\n                }\n",
            'fill_import'  => "                \$data = \$this->fillSubject(\$data);\n",
            'guard_inline' => "        \$this->assertSubjectRow(\$row);\n",
            'scope_status' => "        \$this->applySubjectScope(\$query);\n",
            'scope_join'   => "        if (!\$this->subjectFree()) {\n            \$query->where('t.subject_id', \$this->subjectId());\n        }\n",
            'methods'      => str_replace('__APP__', $this->targetApp, $methods) . "\n",
        ];
    }

    /**
     * 注释单引号转义
     * @param string $text
     * @return string
     */
    protected function escape(string $text): string
    {
        return str_replace(["'", "\\"], ["\\'", '\\\\'], $text);
    }

    /**
     * 控制器主体模板
     * @return string
     */
    protected function controllerTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | FreeAdmin CRUD 生成代码（php think freeadmin:build）
// | 数据表：__TABLE__    主键：__PK__
// | 生成时间：__TIME__
// | 说明：本文件为可直接运行的完整代码，可按业务需要修改
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace __CTRL_NS__;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\excel\Excel;
__TRASH_USE__use __MODEL_NS__ as __MODEL__;
use __VALIDATE_NS__;
__TREE_USE__use think\App;
use think\db\BaseQuery;
use think\Response;
__SUBJECT_USE__
/**
 * __TITLE__控制器
 */
class __CONTROLLER__ extends BaseAdminController
{
    /** @var __MODEL__ */
    protected __MODEL__ $model;

    /** 关键字模糊匹配字段白名单 */
    protected const SEARCH_FIELDS = [__SEARCH_FIELDS__];

    /** 允许排序的字段白名单 */
    protected const SORT_FIELDS = [__SORT_FIELDS__];

    /** 表单可提交字段白名单 */
    protected const FORM_FIELDS = [__FORM_FIELDS__];

    /** 列表搜索参数白名单 */
    protected const FILTER_FIELDS = [__FILTER_FIELDS__];

    /** int 型时间字段（表单字符串转时间戳入库） */
    protected const INT_TIME_FIELDS = [__INT_TIME_FIELDS__];

    /** 导出列定义 [字段 => 标题] */
    protected const EXPORT_COLUMNS = [__EXPORT_COLUMNS__];
__SELECT_FIELD_CONST__
    /** 允许导入的字段（含主键，主键存在则更新） */
    protected const IMPORT_FIELDS = [__IMPORT_FIELDS__];
__TREE_CONST____SUBJECT_CONST__
    /**
     * 构造函数
     * @param App  $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new __MODEL__();
    }

    /**
     * 列表页 / 表格数据
     * @return Response
     */
    #[AuthNode(title: '__TITLE__列表', module: '__MODULE__', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('__VIEW__/index', ['page_title' => '__TITLE__']);
        }
__INDEX_QUERY__
    }

    /**
     * 新增
     * @return Response
     */
    #[AuthNode(title: '新增__TITLE__', module: '__MODULE__')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('__VIEW__/add', ['page_title' => '新增__TITLE__'__TREE_PAGE_ADD__]);
        }
        $data = $this->filterForm($this->only(self::FORM_FIELDS));
__SUBJECT_FILL_ADD__        $this->validate(__VALIDATE__::class, $data, 'add');

        $model = new __MODEL__();
        if (!$model->save($data)) {
            return $this->error('新增失败，请检查提交数据');
        }

        return $this->success(['__PK__' => (int) $model->getData('__PK__')], '新增成功');
    }
__EDIT_METHOD____DELETE_METHOD____STATUS_METHOD____EXPORT_METHOD____IMPORT_METHOD____INLINE_METHOD__
    /**
     * 构造列表查询（非联查交给模型 scopeSearch；联查时主表别名 t，条件统一限定别名）
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
__BUILD_QUERY_BODY__    }

    /**
     * 排序参数（字段白名单，非法值使用默认排序）
     * @return string
     */
    protected function sortParam(): string
    {
        $field = trim((string) $this->request->param('field', ''));
        $dir   = strtolower((string) $this->request->param('order', '')) === 'asc' ? 'asc' : 'desc';
        if ($field !== '' && in_array($field, self::SORT_FIELDS, true)) {
            return __SORT_RETURN__;
        }

        return '__SORT_DEFAULT__';
    }

    /**
     * 表单数据整理：时间字段转时间戳，空值按默认值处理
     * @param array $data
     * @return array
     */
    protected function filterForm(array $data): array
    {
        foreach (self::INT_TIME_FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = trim((string) $data[$field]);
            if ($value === '') {
                $data[$field] = 0;
                continue;
            }
            $time = strtotime($value);
            if ($time === false) {
                $data[$field] = 0;
            } else {
                $data[$field] = $time;
            }
        }

        return $data;
    }
__SUBJECT_METHODS____RANGE_METHOD____TREE_METHODS__}

PHP;
    }

    /**
     * 编辑方法（--update=1 时生成，关闭时不输出方法与权限节点）
     * @return string
     */
    protected function editMethodTemplate(): string
    {
        return <<<'PHP'

    /**
     * 编辑
     * @return Response
     */
    #[AuthNode(title: '编辑__TITLE__', module: '__MODULE__')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('__PK__', 0);
        $row = __MODEL__::find($id);
        if ($row === null) {
            return $this->error('数据不存在');
        }
__SUBJECT_GUARD_EDIT__        if (!$this->request->isPost()) {
            return $this->page('__VIEW__/edit', ['page_title' => '编辑__TITLE__', 'row' => $row->toArray()__TREE_PAGE_EDIT__]);
        }

        $data = $this->filterForm($this->only(self::FORM_FIELDS));
__SUBJECT_FILL_EDIT__        $this->validate(__VALIDATE__::class, array_merge($data, ['__PK__' => $id]), 'edit');
__TREE_GUARD_EDIT__
        $row->save($data);

        return $this->success(['__PK__' => $id], '保存成功');
    }

PHP;
    }

    /**
     * 删除方法（--remove=1 时生成，关闭时不输出方法与权限节点）
     * @return string
     */
    protected function deleteMethodTemplate(): string
    {
        return <<<'PHP'

    /**
     * 删除（支持单个 id 与批量 ids，软删除同步写回收站）
     * @return Response
     */
    #[AuthNode(title: '删除__TITLE__', module: '__MODULE__')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的数据');
        }
__TREE_GUARD_DELETE__        $rows  = __MODEL__::whereIn('__PK__', $ids)->select();
        $count = 0;
        foreach ($rows as $row) {
__SUBJECT_GUARD_DEL__            TrashService::delete('__TABLE__', $row, $row['__PK__'], '__APP__');
            $count++;
        }

        return $this->success(['count' => $count], '已删除 ' . $count . ' 条数据');
    }

PHP;
    }

    /**
     * 状态切换方法
     * @return string
     */
    protected function statusMethodCode(): string
    {
        $timeUpdate = isset($this->fields['update_time']) ? ", 'update_time' => time()" : '';

        $tpl = <<<'PHP'

    /**
     * 修改状态（支持批量）
     * @return Response
     */
    #[AuthNode(title: '修改__TITLE__状态', module: '__MODULE__')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', -1);
        if ($ids === [] || !in_array($status, [0, 1], true)) {
            return $this->error('参数错误');
        }
        $query   = __MODEL__::whereIn('__PK__', $ids);
__SUBJECT_WHERE__        $updated = $query->update(['status' => $status__TIME_UPDATE__]);

        return $this->success(['count' => $updated], '状态已更新');
    }

PHP;
        return strtr($tpl, [
            '__TITLE__'      => $this->title,
            '__MODULE__'     => $this->module,
            '__MODEL__'      => $this->modelClass() . 'Model',
            '__PK__'         => $this->pk,
            '__TIME_UPDATE__' => $timeUpdate,
            '__SUBJECT_WHERE__' => $this->subjectInject()['scope_status'],
        ]);
    }

    /**
     * 导出方法
     * @param array $intTime
     * @return string
     */
    protected function exportMethodCode(array $intTime): string
    {
        $tpl = <<<'PHP'

    /**
     * 导出 CSV（UTF-8 BOM，Excel 打开不乱码）
     * @return Response
     */
    #[AuthNode(title: '导出__TITLE__', module: '__MODULE__')]
    public function export(): Response
    {
        $params = $this->only(self::FILTER_FIELDS);
        $rows   = $this->buildQuery($params)__FIELD__->limit(Excel::MAX_EXPORT)->order('__SORT_DEFAULT__')->select()->toArray();
__FORMAT_BLOCK__
        return Excel::export($rows, self::EXPORT_COLUMNS, '__TITLE__数据');
    }

PHP;
        return strtr($tpl, [
            '__TITLE__'       => $this->title,
            '__MODULE__'      => $this->module,
            '__FIELD__'       => $this->hasJoins() ? '->field(self::SELECT_FIELDS)' : '',
            '__SORT_DEFAULT__' => $this->orderDefault(),
            '__FORMAT_BLOCK__' => $this->formatBlock(),
        ]);
    }

    /**
     * 导出前的值格式化（整段 foreach 语句）
     * @return string
     */
    protected function formatBlock(): string
    {
        $lines = $this->formatLines();
        if ($lines === []) {
            return '';
        }

        return "        foreach (\$rows as &\$row) {\n" . implode("\n", $lines) . "\n        }\n        unset(\$row);";
    }

    /**
     * 单行格式化语句（12 空格缩进，导出与 API 输出共用）
     * @return array<string>
     */
    protected function formatLines(): array
    {
        $lines = [];
        foreach ($this->fields as $field) {
            $lines = array_merge($lines, $this->formatFieldLines($field['name'], $field));
        }
        foreach ($this->joinFields() as $field) {
            $lines = array_merge($lines, $this->formatFieldLines($field['as'], $field));
        }

        return $lines;
    }

    /**
     * 单字段格式化语句（导出与 API 输出共用）
     * @param string $name  输出字段名（联查字段为 {别名}_{字段}）
     * @param array  $field 字段定义
     * @return array<string>
     */
    protected function formatFieldLines(string $name, array $field): array
    {
        $lines = [];
        if ($field['component'] === 'checkbox' && $field['options'] !== []) {
            $map = [];
            foreach ($field['options'] as $opt) {
                $map[] = "'" . $opt['value'] . "' => '" . $this->escape($opt['label']) . "'";
            }
            $lines[] = "            \$row['" . $name . "'] = implode(',', array_map(static fn (\$v) => [" . implode(', ', $map) . "][\$v] ?? \$v, array_filter(explode(',', (string) \$row['" . $name . "']), static fn (\$v) => \$v !== '')));";
        } elseif ($field['is_int_time']) {
            $lines[] = "            \$row['" . $name . "'] = empty(\$row['" . $name . "']) ? '' : date('Y-m-d H:i:s', (int) \$row['" . $name . "']);";
        } elseif ($field['options'] !== []) {
            $map = [];
            foreach ($field['options'] as $opt) {
                $map[] = "'" . $opt['value'] . "' => '" . $this->escape($opt['label']) . "'";
            }
            $lines[] = "            \$row['" . $name . "'] = [" . implode(', ', $map) . "][\$row['" . $name . "']] ?? \$row['" . $name . "'];";
        }

        return $lines;
    }

    /**
     * 导入方法（CSV / XLSX 导入，仅 --import=1 时生成）
     * @return string
     */
    protected function importMethodCode(): string
    {
        $tpl = <<<'PHP'

    /**
     * 导入 CSV / XLSX（首行为字段名，含主键则更新，否则新增）
     * @return Response
     */
    #[AuthNode(title: '导入__TITLE__', module: '__MODULE__')]
    public function import(): Response
    {
        if (!$this->request->isPost()) {
            // 模板下载：输出英文表头 CSV，另存为 xlsx 后同样可用
            if ((int) $this->request->param('template', 0) === 1) {
                return Excel::export([], array_combine(self::IMPORT_FIELDS, self::IMPORT_FIELDS), '__TITLE__导入模板');
            }
            return $this->page('__VIEW__/import', ['page_title' => '导入__TITLE__']);
        }
        try {
            $rows = Excel::import($this->request->file('file'), self::IMPORT_FIELDS);
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        $success = 0;
        $fail    = 0;
        $errors  = [];
        foreach ($rows as $index => $row) {
            $pkVal = (string) ($row['__PK__'] ?? '');
            $model = $pkVal === '' ? null : __MODEL__::find($pkVal);
            $isNew = $model === null;
            if ($isNew) {
                $model = new __MODEL__();
            }
            $data = $this->filterForm(array_intersect_key($row, array_flip(self::IMPORT_FIELDS)));
            unset($data['__PK__']);
            if ($data === []) {
                continue;
            }

            try {
__SUBJECT_GUARD_IMPORT____SUBJECT_FILL_IMPORT__                $this->validate(
                    __VALIDATE__::class,
                    $isNew ? $data : array_merge($data, ['__PK__' => $pkVal]),
                    $isNew ? 'add' : 'edit'
                );
                if (!$model->save($data)) {
                    throw new \RuntimeException('写入失败');
                }
                $success++;
            } catch (\Throwable $e) {
                $fail++;
                $errors[] = '第 ' . ($index + 2) . ' 行：' . $e->getMessage();
            }
        }

        return $this->success(
            ['success' => $success, 'fail' => $fail, 'errors' => array_slice($errors, 0, 20)],
            '导入完成：成功 ' . $success . ' 条，失败 ' . $fail . ' 条'
        );
    }

PHP;
        return strtr($tpl, [
            '__TITLE__'    => $this->title,
            '__MODULE__'   => $this->module,
            '__MODEL__'    => $this->modelClass() . 'Model',
            '__VALIDATE__' => $this->validateClass(),
            '__VIEW__'     => $this->controllerLower,
            '__PK__'       => $this->pk,
            '__SUBJECT_GUARD_IMPORT__' => $this->subjectInject()['guard_import'],
            '__SUBJECT_FILL_IMPORT__'  => $this->subjectInject()['fill_import'],
        ]);
    }

    /**
     * 行内编辑方法（仅 --inline=1 时生成）
     * @return string
     */
    protected function inlineMethodCode(): string
    {
        $tpl = <<<'PHP'

    /**
     * 行内编辑（字段白名单 + 模型类型转换）
     * @return Response
     */
    #[AuthNode(title: '行内编辑__TITLE__', module: '__MODULE__')]
    public function inline(): Response
    {
        $id    = (int) $this->request->param('__PK__', 0);
        $field = trim((string) $this->request->param('field', ''));
        $value = $this->request->param('value', '');

        if (!in_array($field, self::FORM_FIELDS, true)) {
            return $this->error('该字段不允许行内编辑');
        }
        $row = __MODEL__::find($id);
        if ($row === null) {
            return $this->error('数据不存在');
        }
__SUBJECT_GUARD_INLINE__
        $row->save($this->filterForm([$field => is_array($value) ? $value : trim((string) $value)]));

        return $this->success([$field => $row[$field] ?? null], '已保存');
    }

PHP;
        return strtr($tpl, [
            '__TITLE__'    => $this->title,
            '__MODULE__'   => $this->module,
            '__MODEL__'    => $this->modelClass() . 'Model',
            '__PK__'       => $this->pk,
            '__SUBJECT_GUARD_INLINE__' => $this->subjectInject()['guard_inline'],
        ]);
    }

    /**
     * 生成模型代码
     * @return string
     */
    protected function modelCode(): string
    {
        $type   = [];
        $hidden = [];
        foreach ($this->fields as $field) {
            $name = $field['name'];
            // 直接复用字段分析结果：tinyint/布尔也映射为 integer，避免开关字段以字符串返回
            $cast = in_array($field['cast'], ['integer', 'float', 'json'], true) ? $field['cast'] : '';
            if ($cast !== '' && !$field['is_system']) {
                $type[] = "'" . $name . "' => '" . $cast . "'";
            }
            if ($this->isSensitive($name)) {
                $hidden[] = "'" . $name . "'";
            }
        }

        // 关键字模糊匹配条件
        $keywordLines = [];
        foreach ($this->searchFields() as $index => $name) {
            $keywordLines[] = '                $q->' . ($index === 0 ? 'where' : 'whereOr') . "('" . $name . "', 'like', \$like);";
        }

        // 精确 / 区间条件
        $conditions = [];
        $withRange  = false;
        foreach ($this->filterFields() as $field) {
            $name = $field['name'];
            if ($field['search'] === 'equal') {
                $conditions[] = "        \$value = trim((string) (\$params['" . $name . "'] ?? ''));";
                $conditions[] = "        if (\$value !== '') {";
                $conditions[] = "            \$query->where('" . $name . "', '=', \$value);";
                $conditions[] = '        }';
            } elseif ($field['search'] === 'range') {
                $withRange = true;
                $conditions[] = '        $this->applyRange($query, \'' . $name . "', " . ($field['is_int_time'] ? 'true' : 'false') . ',';
                $conditions[] = "            trim((string) (\$params['" . $name . "_start'] ?? '')),";
                $conditions[] = "            trim((string) (\$params['" . $name . "_end'] ?? '')));";
            }
        }

        // 属性定义区
        $properties = '';
        if ($this->softDelete) {
            $properties .= "    use SoftDelete;\n\n";
            $properties .= "    /** 软删除时间字段 */\n    protected \$deleteTime = 'delete_time';\n\n    /** 未删除标记（NULL） */\n    protected \$defaultSoftDelete = null;\n\n";
        }
        $properties .= "    /** 数据表名（不含前缀） */\n    protected \$name = '" . $this->tableShort . "';\n\n";
        $properties .= "    /** 主键 */\n    protected \$pk = '" . $this->pk . "';\n\n";
        // 自动时间戳按表内真实字段类型生成：int 时间戳表用 int，datetime 表用 datetime；
        // 表内没有 create_time/update_time 时关闭自动写入，避免写入不存在的字段
        $hasCreate = isset($this->fields['create_time']);
        $hasUpdate = isset($this->fields['update_time']);
        if ($hasCreate || $hasUpdate) {
            $intTime = true;
            foreach (['create_time', 'update_time'] as $timeField) {
                if (isset($this->fields[$timeField])
                    && !in_array($this->fields[$timeField]['db_type'], ['int', 'bigint', 'mediumint', 'smallint'], true)) {
                    $intTime = false;
                }
            }
            $properties .= "    /** 自动写入时间戳（与字段类型一致） */\n    protected \$autoWriteTimestamp = '" . ($intTime ? 'int' : 'datetime') . "';\n\n";
            if (!$hasCreate) {
                $properties .= "    /** 表内无 create_time 字段 */\n    protected \$createTime = false;\n\n";
            }
            if (!$hasUpdate) {
                $properties .= "    /** 表内无 update_time 字段 */\n    protected \$updateTime = false;\n\n";
            }
        } else {
            $properties .= "    /** 表内无时间戳字段 */\n    protected \$autoWriteTimestamp = false;\n\n";
        }
        if ($type !== []) {
            $properties .= "    /** 字段类型映射（数据库字段 =>  PHP 类型） */\n    protected \$type = [\n        " . implode(",\n        ", $type) . ",\n    ];\n\n";
        }
        if ($hidden !== []) {
            $properties .= "    /** 输出时隐藏的敏感字段 */\n    protected \$hidden = [" . implode(', ', $hidden) . "];\n\n";
        }
        if (isset($this->fields['status'])) {
            $properties .= "    /** 追加输出字段 */\n    protected \$append = ['status_text'];\n\n";
        }

        // 状态文本访问器（注释含枚举时覆写基类默认实现）
        $statusAttr = '';
        if (isset($this->fields['status']) && $this->fields['status']['options'] !== []) {
            $map = [];
            foreach ($this->fields['status']['options'] as $opt) {
                $map[] = "'" . $opt['value'] . "' => '" . $this->escape($opt['label']) . "'";
            }
            $statusAttr = "\n    /**\n     * 状态文本（映射关系来自字段注释）\n     * @param mixed \$value\n     * @param array \$data\n     * @return string\n     */\n    public function getStatusTextAttr(mixed \$value, array \$data): string\n    {\n        \$map = [" . implode(', ', $map) . "];\n\n        return \$map[(string) (\$data['status'] ?? '')] ?? (string) (\$data['status'] ?? '');\n    }\n";
        }

        return strtr($this->modelTemplate(), [
            '__APP__'        => $this->targetApp,
            '__MODEL__'      => $this->modelClass(),
            '__TABLE__'      => $this->table,
            '__TABLE_SHORT__' => $this->tableShort,
            '__PK__'         => $this->pk,
            '__TITLE__'      => $this->title,
            '__TIME__'       => date('Y-m-d H:i:s'),
            '__SOFT_USE__'   => $this->softDelete ? "use think\\model\\concern\\SoftDelete;\n" : '',
            '__PROPERTIES__' => $properties,
            '__KEYWORD_BLOCK__' => $keywordLines === []
                ? "        // 本表未配置可模糊搜索的字段，关键字条件忽略"
                : implode("\n", [
                    "        if (\$keyword !== '') {",
                    "            \$query->where(function (\$q) use (\$like) {",
                    implode("\n", $keywordLines),
                    "            });",
                    "        }",
                ]),
            '__CONDITION_BLOCK__' => $conditions === [] ? '' : implode("\n", $conditions) . "\n",
            '__RANGE_METHOD__'    => $withRange ? $this->rangeMethodCode() : '',
            '__STATUS_METHOD__'   => $statusAttr,
        ]);
    }

    /**
     * 模型主体模板
     * @return string
     */
    protected function modelTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | FreeAdmin CRUD 生成代码（php think freeadmin:build）
// | 数据表：__TABLE__    生成时间：__TIME__
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__APP__\model;

use app\common\base\BaseModel;
__SOFT_USE__
/**
 * __TITLE__模型
 * 约定：搜索条件统一收敛到 scopeSearch，控制器只负责传参，禁止拼接 SQL
 */
class __MODEL__ extends BaseModel
{
__PROPERTIES__
    /**
     * 列表常用搜索条件
     * @param \think\db\BaseQuery $query  查询对象（由控制器 db() 传入）
     * @param array               $params 已白名单过滤的参数
     * @return \think\db\BaseQuery
     */
    public function scopeSearch($query, array $params = [])
    {
        $keyword = trim((string) ($params['keyword'] ?? ''));
        $like    = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
__KEYWORD_BLOCK__
__CONDITION_BLOCK__
        return $query;
    }
__RANGE_METHOD____STATUS_METHOD__}

PHP;
    }

    /**
     * 时间区间条件辅助方法
     * @return string
     */
    protected function rangeMethodCode(): string
    {
        return <<<'PHP'

    /**
     * 时间区间条件（自动兼容 int 时间戳字段与 datetime 字段）
     * @param mixed  $query
     * @param string $field 字段名
     * @param bool   $isInt 是否为 int 时间戳字段
     * @param string $start 开始时间
     * @param string $end   结束时间
     * @return void
     */
    protected function applyRange($query, string $field, bool $isInt, string $start, string $end): void
    {
        if ($start === '' && $end === '') {
            return;
        }
        if ($isInt) {
            if ($start !== '') {
                $query->where($field, '>=', strtotime($start) ?: 0);
            }
            if ($end !== '') {
                $query->where($field, '<=', strtotime(strlen($end) <= 10 ? $end . ' 23:59:59' : $end) ?: time());
            }
            return;
        }
        if ($start !== '') {
            $query->where($field, '>=', strlen($start) <= 10 ? $start . ' 00:00:00' : $start);
        }
        if ($end !== '') {
            $query->where($field, '<=', strlen($end) <= 10 ? $end . ' 23:59:59' : $end);
        }
    }
PHP;
    }

    /**
     * 生成后台验证器代码
     * @return string
     */
    protected function validateCode(): string
    {
        return $this->buildValidate('app\\' . $this->targetApp . '\\validate', $this->validateClass(), true);
    }

    /**
     * 组装验证器（后台与 API 共用）
     * @param string $namespace
     * @param string $class
     * @param bool   $unique 是否启用唯一性校验（提示语为字段注释，不向前端暴露表名）
     * @return string
     */
    protected function buildValidate(string $namespace, string $class, bool $unique = true): string
    {
        $rules    = [];
        $messages = [];
        $titles   = [];
        $scene    = [];
        $uniqueFields = [];
        $needJson = false;

        foreach ($this->formFields() as $field) {
            $name  = $field['name'];
            $title = $this->escape($field['comment']);
            $list  = [];
            foreach ($field['rules'] as $rule) {
                if ($rule === 'UNIQUE') {
                    if ($unique) {
                        $uniqueFields[] = $name;
                    }
                    continue;
                }
                if ($rule === 'jsonCheck') {
                    $needJson = true;
                }
                $list[] = $rule;
            }
            if ($list === []) {
                continue;
            }
            $rules[]    = "        '" . $name . "' => '" . $this->escape(implode('|', $list)) . "',";
            $titles[]   = "        '" . $name . "' => '" . $title . "',";
            $scene[]    = $name;
            foreach ($list as $rule) {
                $key = explode(':', $rule, 2)[0];
                $messages[] = "        '" . $name . "." . $key . "' => '" . $this->escape($this->ruleMessage($key, $title, $field)) . "',";
            }
        }

        $appendAdd  = '';
        $appendEdit = '';
        if ($uniqueFields !== []) {
            $lines = [];
            foreach ($uniqueFields as $name) {
                $lines[] = "            ->append('" . $name . "', 'unique:" . $this->tableShort . "')";
                $messages[] = "        '" . $name . ".unique' => '" . $this->escape($this->fields[$name]['comment']) . "已存在，请更换',";
            }
            $appendAdd  = "\n" . implode("\n", $lines);
            $appendEdit = "\n" . implode("\n", $lines);
        }

        $onlyList = $this->quoteList($scene);
        $json     = $needJson ? $this->jsonCheckMethodCode() : '';

        return strtr($this->validateTemplate(), [
            '__NAMESPACE__'  => $namespace,
            '__CLASS__'      => $class,
            '__TABLE__'      => $this->table,
            '__TITLE__'      => $this->title,
            '__TIME__'       => date('Y-m-d H:i:s'),
            '__RULES__'      => implode("\n", $rules),
            '__MESSAGES__'   => implode("\n", $messages),
            '__FIELDS__'     => implode("\n", $titles),
            '__ONLY__'       => $onlyList,
            '__APPEND_ADD__'  => $appendAdd,
            '__APPEND_EDIT__' => $appendEdit,
            '__JSON_METHOD__' => $json,
        ]);
    }

    /**
     * 验证器主体模板
     * @return string
     */
    protected function validateTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | FreeAdmin CRUD 生成代码（php think freeadmin:build）
// | 数据表：__TABLE__    生成时间：__TIME__
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace __NAMESPACE__;

use think\Validate;

/**
 * __TITLE__验证器
 * 规则来源：字段类型 + 是否可空 + 字段注释（枚举/邮箱/手机）
 */
class __CLASS__ extends Validate
{
    /** 验证规则 */
    protected $rule = [
__RULES__
    ];

    /** 错误提示 */
    protected $message = [
__MESSAGES__
    ];

    /** 字段中文名 */
    protected $field = [
__FIELDS__
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only([__ONLY__])__APPEND_ADD__;
    }

    /**
     * 编辑场景（待验证数据含主键，unique 自动排除自身）
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only([__ONLY__])__APPEND_EDIT__;
    }
__JSON_METHOD__}

PHP;
    }

    /**
     * JSON 校验方法（think-validate 无 json 规则，自行实现）
     * @return string
     */
    protected function jsonCheckMethodCode(): string
    {
        return <<<'PHP'

    /**
     * JSON 格式校验（空值跳过，由 require 规则负责）
     * @param mixed  $value
     * @param mixed  $rule
     * @param array  $data
     * @return bool
     */
    public function jsonCheck(mixed $value, mixed $rule = '', array $data = []): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return true;
        }
        json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE;
    }
PHP;
    }

    /**
     * 规则对应的中文提示
     * @param string $key
     * @param string $title
     * @param array  $field
     * @return string
     */
    protected function ruleMessage(string $key, string $title, array $field): string
    {
        $choose = in_array($field['component'], ['select', 'switch', 'radio', 'checkbox', 'image', 'images', 'file', 'datetime', 'date'], true);

        return match ($key) {
            'require'   => ($choose ? '请选择' : '请输入') . $title,
            'integer'   => $title . '必须为整数',
            'float'     => $title . '必须为数字',
            'egt'       => $title . '不能小于 0',
            'max'       => $title . '长度不能超过 ' . (int) ($field['length'] ?: 255) . ' 个字符',
            'in'        => $title . '取值不合法',
            'date'      => $title . '不是有效的日期时间',
            'email'     => $title . '格式不正确',
            'mobile'    => $title . '格式不正确，请输入 11 位手机号',
            'jsonCheck' => $title . '必须是合法的 JSON 字符串',
            'unique'    => $title . '已存在，请更换',
            default     => $title . '填写不正确',
        };
    }

    /**
     * 生成列表页视图
     * @return string
     */
    protected function indexViewCode(): string
    {
        return strtr($this->indexViewTemplate(), [
            '__APP__'         => $this->targetApp,
            '__CTRL__'        => $this->controllerLower,
            '__TITLE__'       => $this->title,
            '__SEARCH_ITEMS__' => $this->searchItemsCode(),
            '__TOOLBAR_ITEMS__' => $this->toolbarCode(),
        ]);
    }

    /**
     * 列表页模板
     * @return string
     */
    protected function indexViewTemplate(): string
    {
        return <<<'HTML'
<!--
    __TITLE__列表页（由 php think freeadmin:build 生成）
    说明：本片段由应用内 view/public/page.html 外壳渲染，页面脚本为 public/static/js/__APP__/__CTRL__.js
-->
<div class="fa-block">
    <form class="layui-form fa-search-form" id="search-form" lay-filter="search-form">
        <div class="layui-form-item">
            <div class="layui-inline">
                <label class="layui-form-label">关键字</label>
                <div class="layui-input-inline" style="width:160px">
                    <input type="text" name="keyword" class="layui-input" placeholder="请输入关键字" autocomplete="off">
                </div>
            </div>
__SEARCH_ITEMS__
            <div class="layui-inline">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>

    <div class="fa-toolbar" id="toolbar">
__TOOLBAR_ITEMS__
    </div>

    <table class="layui-hide" id="table" lay-filter="table"></table>
</div>

HTML;
    }

    /**
     * 搜索表单项（按字段搜索方式生成）
     * @return string
     */
    protected function searchItemsCode(): string
    {
        $items = [];
        foreach ($this->filterFields() as $field) {
            $items[] = $this->searchItemCode($field['name'], $field);
        }
        foreach ($this->joinFilterFields() as $field) {
            $items[] = $this->searchItemCode($field['as'], ['comment' => $field['title']] + $field);
        }
        return $items === [] ? '' : implode("\n", $items) . "\n";
    }

    /**
     * 单个搜索表单项（按字段搜索方式生成）
     * @param string $name  提交参数名（联查字段为 {别名}_{字段}）
     * @param array  $field 字段定义
     * @return string
     */
    protected function searchItemCode(string $name, array $field): string
    {
        $title = $this->escape($field['comment']);
        if ($field['search'] === 'range') {
            return strtr($this->searchRangeItem(), [
                '__NAME__'  => $name,
                '__LABEL__' => $title,
            ]);
        }
        // 精确匹配：下拉 / 文本
        $isText = in_array($field['component'], ['text', 'textarea', 'number'], true)
            && $field['options'] === [] && $field['dict'] === '';
        if ($isText) {
            return strtr($this->searchTextItem(), ['__NAME__' => $name, '__LABEL__' => $title]);
        }

        $options = ['<option value="">全部</option>'];
        if ($field['options'] !== []) {
            foreach ($field['options'] as $opt) {
                $options[] = '<option value="' . $this->escape($opt['value']) . '">' . $this->escape($opt['label']) . '</option>';
            }
        } elseif ($field['component'] === 'switch') {
            $options[] = '<option value="1">启用</option>';
            $options[] = '<option value="0">禁用</option>';
        }
        return $this->searchSelectItem($name, $title, $field['dict'], $options);
    }

    /**
     * 搜索项：文本
     * @return string
     */
    protected function searchTextItem(): string
    {
        return <<<'HTML'
            <div class="layui-inline">
                <label class="layui-form-label">__LABEL__</label>
                <div class="layui-input-inline" style="width:140px">
                    <input type="text" name="__NAME__" class="layui-input" placeholder="请输入__LABEL__" autocomplete="off">
                </div>
            </div>
HTML;
    }

    /**
     * 搜索项：下拉（选项由 PHP 侧拼接，避免模板嵌套）
     * @param string $name
     * @param string $label
     * @param string $dict
     * @param array<string> $options
     * @return string
     */
    protected function searchSelectItem(string $name, string $label, string $dict, array $options): string
    {
        $attr  = $dict !== '' ? ' data-dict="' . $dict . '"' : '';
        $items = implode("\n                    ", $options);

        return '            <div class="layui-inline">' . "\n"
            . '                <label class="layui-form-label">' . $label . '</label>' . "\n"
            . '                <div class="layui-input-inline" style="width:140px">' . "\n"
            . '                    <select name="' . $name . '"' . $attr . ' allow-clear>' . "\n"
            . '                    ' . $items . "\n"
            . '                    </select>' . "\n"
            . '                </div>' . "\n"
            . '            </div>';
    }

    /**
     * 搜索项：时间区间
     * @return string
     */
    protected function searchRangeItem(): string
    {
        return <<<'HTML'
            <div class="layui-inline">
                <label class="layui-form-label">__LABEL__</label>
                <div class="layui-input-inline" style="width:130px">
                    <input type="text" name="__NAME___start" id="__NAME___start" class="layui-input" placeholder="开始时间" autocomplete="off" readonly data-laydate="date">
                </div>
                <div class="layui-form-mid">-</div>
                <div class="layui-input-inline" style="width:130px">
                    <input type="text" name="__NAME___end" id="__NAME___end" class="layui-input" placeholder="结束时间" autocomplete="off" readonly data-laydate="date">
                </div>
            </div>
HTML;
    }

    /**
     * 工具栏按钮（data-auth 控制显隐）
     * @return string
     */
    protected function toolbarCode(): string
    {
        $base  = $this->targetApp . '/' . $this->controllerLower;
        $lines = [];
        $lines[] = '        <button type="button" class="layui-btn layui-btn-sm" data-auth="' . $base . '/add" data-fa-op="add">'
            . '<i class="layui-icon layui-icon-add-1"></i> 新增' . $this->escape($this->title) . '</button>';
        if ($this->withBatch && $this->withRemove) {
            $lines[] = '        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" data-auth="' . $base . '/delete" data-fa-op="batchDelete">'
                . '<i class="layui-icon layui-icon-delete"></i> 批量删除</button>';
        }
        if (isset($this->fields['status']) && $this->withBatch) {
            $lines[] = '        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" data-auth="' . $base . '/status" data-fa-op="batchStatus">'
                . '<i class="layui-icon layui-icon-ok-circle"></i> 批量启用/禁用</button>';
        }
        if ($this->withExport) {
            $lines[] = '        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" data-auth="' . $base . '/export" data-fa-op="export">'
                . '<i class="layui-icon layui-icon-download-circle"></i> 导出</button>';
        }
        if ($this->withImport) {
            $lines[] = '        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" data-auth="' . $base . '/import" data-fa-op="import">'
                . '<i class="layui-icon layui-icon-upload-drag"></i> 导入</button>';
        }
        return implode("\n", $lines);
    }

    /**
     * 生成表单视图
     * @param string $mode add|edit
     * @return string
     */
    protected function formViewCode(string $mode): string
    {
        $isEdit = $mode === 'edit';

        return strtr($this->formViewTemplate(), [
            '__APP__'       => $this->targetApp,
            '__CTRL__'      => $this->controllerLower,
            '__TITLE__'     => $this->title,
            '__MODE__'      => $mode,
            '__ITEMS__'     => $this->formItemsCode($mode),
            '__PK_INPUT__'  => $isEdit
                ? "        <input type=\"hidden\" name=\"" . $this->pk . "\" value=\"{\$row." . $this->pk . "}\">"
                : '',
        ]);
    }

    /**
     * 表单页模板
     * @return string
     */
    protected function formViewTemplate(): string
    {
        return <<<'HTML'
<!--
    __TITLE__表单页（__MODE__）
    由 php think freeadmin:build 生成，脚本：public/static/js/__APP__/__CTRL__.js
-->
<div class="fa-block">
    <form class="layui-form" id="fa-form" lay-filter="fa-form">
__ITEMS__
        <input type="hidden" name="__token__" value="{$csrf_token}">
__PK_INPUT__
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-submit"><i class="layui-icon layui-icon-ok"></i> 保存</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>
</div>

HTML;
    }

    /**
     * 生成表单项集合
     * @param string $mode add|edit
     * @return string
     */
    protected function formItemsCode(string $mode): string
    {
        $isEdit = $mode === 'edit';
        $items  = [];
        foreach ($this->formFields() as $field) {
            $items[] = $this->formItem($field, $isEdit);
        }
        if ($items === []) {
            return '        <div class="layui-form-item"><div class="layui-input-block">本表无可编辑字段</div></div>';
        }
        if ($this->withTab) {
            $tab = $this->tabWrap($items);
            if ($tab !== '') {
                return $tab;
            }
        }
        return implode("\n", $items);
    }

    /**
     * 单个表单字段控件
     * @param array $field
     * @param bool  $isEdit
     * @return string
     */
    protected function formItem(array $field, bool $isEdit): string
    {
        $name     = $field['name'];
        $label    = $this->escape($field['comment']);
        $required = in_array('require', $field['rules'], true);
        $star     = $required ? ' <span class="fa-required">*</span>' : '';
        $value    = $isEdit ? $this->rowExpr($name) : '';
        $attr     = $this->ruleAttr($field);
        $hint     = $field['is_int_time'] ? '（保存时自动转时间戳）' : '';

        $body = match ($field['component']) {
            'textarea' => '                <textarea name="' . $name . '" class="layui-textarea" rows="5" placeholder="请输入' . $label . '"' . $attr . '>' . $value . '</textarea>',
            'editor' => '                <textarea name="' . $name . '" id="editor-' . $name . '" class="layui-textarea fa-markdown-input" rows="10" data-markdown="1" placeholder="支持 Markdown：标题 / 加粗 / 列表 / 代码 / 链接"' . $attr . '>' . $value . '</textarea>',
            'json' => '                <textarea name="' . $name . '" class="layui-textarea" rows="4" data-json="1" placeholder="请输入 JSON 字符串"' . $attr . '>' . $value . '</textarea>',
            'number' => '                <input type="number" name="' . $name . '" class="layui-input" placeholder="请输入' . $label . '"' . ($field['scale'] > 0 ? ' step="0.01"' : ' step="1"') . $this->valueAttr($isEdit, $name) . $attr . ' autocomplete="off">',
            'switch' => '                <input type="hidden" name="' . $name . '" value="0">' . "\n" . $this->switchHtml($field, $isEdit),
            'select' => $this->selectHtml($field, $isEdit),
            'radio' => $this->radioHtml($field, $isEdit),
            'checkbox' => $this->checkboxHtml($field, $isEdit),
            'datetime' => $this->dateHtml($name, $label, 'datetime', $isEdit, $attr),
            'date' => $this->dateHtml($name, $label, 'date', $isEdit, $attr),
            'time' => $this->dateHtml($name, $label, 'time', $isEdit, $attr),
            'image' => $this->uploadHtml('image', $name, $label, $isEdit),
            'images' => $this->uploadHtml('images', $name, $label, $isEdit),
            'file' => $this->uploadHtml('file', $name, $label, $isEdit),
            default => '                <input type="text" name="' . $name . '" class="layui-input" placeholder="请输入' . $label . '"' . $this->valueAttr($isEdit, $name) . $attr . ' autocomplete="off">',
        };

        // 树状数据：上级字段渲染为层级下拉（数据由控制器 parentOptions 提供）
        if ($this->tree && $name === $this->treePid) {
            $body = $this->treeParentHtml($name, $isEdit, $attr);
        }

        return '        <div class="layui-form-item">' . "\n"
            . '            <label class="layui-form-label">' . $label . $star . ($hint !== '' ? '<i class="fa-hint">' . $hint . '</i>' : '') . '</label>' . "\n"
            . '            <div class="layui-input-block">' . "\n"
            . $body . "\n"
            . '            </div>' . "\n"
            . '        </div>';
    }

    /**
     * 树状数据上级下拉控件
     * @param string $name
     * @param bool   $isEdit
     * @param string $attr
     * @return string
     */
    protected function treeParentHtml(string $name, bool $isEdit, string $attr): string
    {
        $selected = $isEdit
            ? ' {if condition="isset($row[\'' . $name . '\']) && (int) $row[\'' . $name . '\'] === (int) $vo[\'id\']"}selected{/if}'
            : '';

        return '                <select name="' . $name . '"' . $attr . ' lay-search>' . "\n"
            . '                    {volist name="parents" id="vo"}' . "\n"
            . '                    <option value="{$vo.id}"' . $selected . '>{$vo.name|htmlentities}</option>' . "\n"
            . '                    {/volist}' . "\n"
            . '                </select>';
    }

    /**
     * 编辑回显表达式（模板内统一使用 |htmlentities 过滤器转义）
     * @param string $name
     * @return string
     */
    protected function rowExpr(string $name): string
    {
        // 统一 HTML 转义，避免字段内容含引号/标签时破坏表单或造成 XSS
        return '{$row.' . $name . '|htmlentities}';
    }

    /**
     * 编辑回显 value 属性
     * @param bool   $isEdit
     * @param string $name
     * @return string
     */
    protected function valueAttr(bool $isEdit, string $name): string
    {
        return $isEdit ? ' value="' . $this->rowExpr($name) . '"' : '';
    }

    /**
     * 前端同步校验属性
     * @param array $field
     * @return string
     */
    protected function ruleAttr(array $field): string
    {
        $verify = [];
        $isDatePicker = in_array($field['component'], ['date', 'datetime', 'time'], true);
        foreach ($field['rules'] as $rule) {
            $key = explode(':', $rule, 2)[0];
            $js  = match ($key) {
                'require' => 'required',
                'email'   => 'email',
                'mobile'  => 'phone',
                'integer' => $isDatePicker ? '' : 'integer',
                'float'   => 'number',
                // 日期控件由 laydate 保证格式，datetime 带时间部分不能套用 layui 的 date 规则
                'date'    => $isDatePicker ? '' : 'date',
                default   => '',
            };
            if ($js !== '' && !in_array($js, $verify, true)) {
                $verify[] = $js;
            }
        }
        if ($field['component'] === 'json' && !in_array('json', $verify, true)) {
            $verify[] = 'json';
        }
        $attr = $verify === [] ? '' : ' lay-verify="' . implode(' ', $verify) . '"';
        if ($field['length'] > 0 && in_array($field['component'], ['text', 'textarea'], true)) {
            $attr .= ' maxlength="' . $field['length'] . '"';
        }
        return $attr;
    }

    /**
     * switch 控件（配合隐藏域，未勾选时也能提交 0）
     * @param array $field
     * @param bool  $isEdit
     * @return string
     */
    protected function switchHtml(array $field, bool $isEdit): string
    {
        $name = $field['name'];
        if ($isEdit) {
            $condition = 'isset($row[\'' . $name . '\']) && $row[\'' . $name . '\'] == 1';
        } else {
            $condition = (int) ($field['default'] ?? 0) === 1 ? '1 == 1' : '0 == 1';
        }

        return '                <input type="checkbox" name="' . $name . '" value="1" lay-skin="switch" lay-text="启用|禁用"'
            . ' {if condition="' . $condition . '"}checked{/if}>';
    }

    /**
     * select 控件
     * @param array $field
     * @param bool  $isEdit
     * @return string
     */
    protected function selectHtml(array $field, bool $isEdit): string
    {
        $name = $field['name'];
        $attr = $this->ruleAttr($field);

        if ($field['dict'] !== '') {
            return '                <select name="' . $name . '" data-dict="' . $field['dict'] . '"' . $attr . '></select>';
        }

        $options = ['                    <option value="">请选择</option>'];
        foreach ($field['options'] as $opt) {
            $value = $this->escape($opt['value']);
            $attr2 = '';
            if ($isEdit) {
                $attr2 = ' {if condition="isset($row[\'' . $name . '\']) && $row[\'' . $name . '\'] == ' . $value . '"}selected{/if}';
            } elseif ((string) ($field['default'] ?? '') === $value) {
                $attr2 = ' selected';
            }
            $options[] = '                    <option value="' . $value . '"' . $attr2 . '>' . $this->escape($opt['label']) . '</option>';
        }

        return '                <select name="' . $name . '"' . $attr . '>' . "\n" . implode("\n", $options) . "\n                </select>";
    }

    /**
     * radio 控件（选项来自字段配置或注释）
     * @param array $field
     * @param bool  $isEdit
     * @return string
     */
    protected function radioHtml(array $field, bool $isEdit): string
    {
        $name  = $field['name'];
        $attr  = $this->ruleAttr($field);
        $items = [];
        foreach ($field['options'] as $index => $opt) {
            $value = $this->escape($opt['value']);
            $label = $this->escape($opt['label']);
            $check = '';
            if ($isEdit) {
                $check = ' {if condition="isset($row[\'' . $name . '\']) && (string) $row[\'' . $name . '\'] === \'' . $value . '\'"}checked{/if}';
            } elseif ((string) ($field['default'] ?? '') === (string) $opt['value']) {
                $check = ' checked';
            }
            $items[] = '<input type="radio" name="' . $name . '" value="' . $value . '" title="' . $label . '"'
                . ($index === 0 ? $attr : '') . $check . '>';
        }

        return '                <div class="fa-radio-group">' . implode('', $items) . '</div>';
    }

    /**
     * checkbox 多选控件（存逗号分隔字符串，提交前由页面脚本合并）
     * @param array $field
     * @param bool  $isEdit
     * @return string
     */
    protected function checkboxHtml(array $field, bool $isEdit): string
    {
        $name  = $field['name'];
        $attr  = $this->ruleAttr($field);
        $items = [];
        $defaults = array_filter(
            explode(',', (string) ($field['default'] ?? '')),
            static fn(string $value): bool => $value !== ''
        );
        foreach ($field['options'] as $index => $opt) {
            $value = $this->escape($opt['value']);
            $label = $this->escape($opt['label']);
            $check = '';
            if ($isEdit) {
                $check = ' {if condition="in_array(\'' . $value . '\', explode(\',\', (string) ($row[\'' . $name . '\'] ?? \'\')), true)"}checked{/if}';
            } elseif (in_array((string) $opt['value'], $defaults, true)) {
                $check = ' checked';
            }
            $items[] = '<input type="checkbox" name="' . $name . '" value="' . $value . '" title="' . $label . '" lay-skin="primary"'
                . ($index === 0 ? $attr : '') . $check . '>';
        }

        return '                <div class="fa-checkbox-group">' . implode('', $items) . '</div>';
    }

    /**
     * 日期时间控件
     * @param string $name
     * @param string $label
     * @param string $type
     * @param bool   $isEdit
     * @param string $attr
     * @return string
     */
    protected function dateHtml(string $name, string $label, string $type, bool $isEdit, string $attr): string
    {
        // int 时间戳字段编辑时转为可读时间，空值不输出 value 属性
        $value = '';
        if ($isEdit) {
            if ($this->fields[$name]['is_int_time']) {
                $format = $type === 'date' ? 'Y-m-d' : ($type === 'time' ? 'H:i:s' : 'Y-m-d H:i:s');
                $value = ' {if condition="!empty($row[\'' . $name . '\'])"}value="{$row.' . $name . '|date=\'' . $format . '\'}"{/if}';
            } else {
                $value = $this->valueAttr(true, $name);
            }
        }

        return '                <input type="text" name="' . $name . '" id="date-' . $name . '" class="layui-input"'
            . ' placeholder="请选择' . $label . '" readonly autocomplete="off"'
            . ' data-laydate="' . ($this->fields[$name]['is_int_time'] ? 'datetime' : $type) . '"'
            . $value . $attr . '>';
    }

    /**
     * 上传控件（单图/多图/文件）
     * @param string $kind
     * @param string $name
     * @param string $label
     * @param bool   $isEdit
     * @return string
     */
    protected function uploadHtml(string $kind, string $name, string $label, bool $isEdit): string
    {
        return '                <input type="hidden" name="' . $name . '" id="val-' . $name . '"' . $this->valueAttr($isEdit, $name) . '>' . "\n"
            . '                <div class="fa-upload fa-upload-' . $kind . '" id="upload-' . $name . '"'
            . ' data-upload="' . $kind . '" data-target="val-' . $name . '" data-app="' . $this->targetApp . '"'
            . ' data-module="' . $name . '" data-text="' . $label . '"></div>';
    }

    /**
     * 表单 Tab 分组
     * @param array<string> $items
     * @return string
     */
    protected function tabWrap(array $items): string
    {
        $basic = [];
        $extra = [];
        foreach ($this->formFields() as $index => $field) {
            if (!isset($items[$index])) {
                continue;
            }
            if (in_array($field['component'], ['textarea', 'editor', 'json', 'images'], true)) {
                $extra[] = $items[$index];
            } else {
                $basic[] = $items[$index];
            }
        }
        if ($basic === [] || $extra === []) {
            return '';
        }

        return '        <div class="layui-tab layui-tab-brief" lay-filter="fa-tab">' . "\n"
            . '            <ul class="layui-tab-title">' . "\n"
            . '                <li class="layui-this">基本信息</li>' . "\n"
            . '                <li>详细信息</li>' . "\n"
            . '            </ul>' . "\n"
            . '            <div class="layui-tab-content">' . "\n"
            . '                <div class="layui-tab-item layui-this">' . "\n" . implode("\n", $basic) . "\n                </div>" . "\n"
            . '                <div class="layui-tab-item">' . "\n" . implode("\n", $extra) . "\n                </div>" . "\n"
            . '            </div>' . "\n"
            . '        </div>';
    }

    /**
     * 生成导入页视图
     * @return string
     */
    protected function importViewCode(): string
    {
        return strtr($this->importViewTemplate(), [
            '__APP__'    => $this->targetApp,
            '__CTRL__'   => $this->controllerLower,
            '__TITLE__'  => $this->title,
            '__PK__'     => $this->pk,
            '__FIELDS__' => implode(', ', $this->importFields()),
            '__TPL__'    => '/' . $this->targetApp . '/' . $this->controllerLower . '/import?template=1',
        ]);
    }

    /**
     * 导入页模板
     * @return string
     */
    protected function importViewTemplate(): string
    {
        return <<<'HTML'
<!--
    __TITLE__导入页（php think freeadmin:build 生成，仅 --import=1 时输出）
-->
<div class="fa-block">
    <div class="fa-import-tip">
        <p>1. 支持 CSV / TXT / XLSX 文件，首行必须为字段名（英文），CSV 编码 UTF-8 或 GBK。</p>
        <p>2. 可导入字段：__FIELDS__。</p>
        <p>3. 文件包含主键列（__PK__）时执行更新，否则执行新增；单次最多 5000 行。</p>
        <p>4. 不确定格式时，先 <a class="layui-btn layui-btn-xs layui-btn-primary" href="__TPL__">下载导入模板</a>，填好数据后另存为 xlsx 或 CSV 上传。</p>
    </div>
    <div class="layui-upload-drag" id="fa-import-file">
        <i class="layui-icon layui-icon-upload-drag"></i>
        <p>点击选择文件，或将文件拖拽到此处</p>
    </div>
    <div class="fa-import-result" id="fa-import-result"></div>
</div>

HTML;
    }

    /**
     * 生成页面脚本（public/static/js/{app}/{controller}.js）
     * @return string
     */
    protected function jsCode(): string
    {
        return strtr($this->jsTemplate(), [
            '__APP__'     => $this->targetApp,
            '__CTRL__'    => $this->controllerLower,
            '__TITLE__'   => $this->jsEscape($this->title),
            '__PK__'      => $this->pk,
            '__PAGE__'    => $this->tree ? 'false' : 'true',
            '__TREE_OPTION__' => $this->tree
                ? "        tree: {customName: {pid: '" . $this->jsEscape($this->treePid) . "'}},\n        titleField: '" . $this->jsEscape($this->treeJsTitleField()) . "',\n"
                : '',
            '__COLS__'    => $this->jsColsCode(),
            '__OPTIONS__' => $this->jsTableOptionsCode(),
            '__BEFORE__'  => $this->jsBeforeCode(),
        ]);
    }

    /**
     * 表单提交前钩子（多选字段数组合并为逗号分隔字符串）
     * @return string
     */
    protected function jsBeforeCode(): string
    {
        $names = [];
        foreach ($this->formFields() as $field) {
            if ($field['component'] === 'checkbox') {
                $names[] = $field['name'];
            }
        }
        if ($names === []) {
            return '';
        }

        return "            before: function (field) {\n"
            . "                ['" . implode("', '", $names) . "'].forEach(function (name) {\n"
            . "                    if (Array.isArray(field[name])) {\n"
            . "                        field[name] = field[name].join(',');\n"
            . "                    } else if (field[name] === undefined || field[name] === null) {\n"
            . "                        field[name] = '';\n"
            . "                    }\n"
            . "                });\n"
            . "                return true;\n"
            . "            },";
    }

    /**
     * 页面脚本主体模板（AMD 模块，由 view/public/page.html 经 RequireJs 加载）
     * @return string
     */
    protected function jsTemplate(): string
    {
        return <<<'JS'
/**
 * __TITLE__页面脚本
 * 由 php think freeadmin:build 生成，位置：public/static/js/__APP__/__CTRL__.js
 * 列表页 / 新增页 / 编辑页 / 导入页共用本文件，按 FA_CONFIG.page_action 分派
 */
define(['FA'], function (FA) {
    'use strict';

    var CFG    = window.FA_CONFIG || {};
    var BASE   = '/' + (CFG.app_name || '__APP__') + '/__CTRL__';
    var PK     = '__PK__';
    var TITLE  = '__TITLE__';
    var action = CFG.page_action || 'index';

    /* ---------- 新增 / 编辑表单单 ---------- */
    if (action === 'add' || action === 'edit') {
        FA.form.submit({
            elem: '#fa-form',
            url: BASE + '/' + action,
__BEFORE__
            onSuccess: function () {
                FA.modal.success();
            }
        });
        return;
    }

    /* ---------- CSV / XLSX 导入页 ---------- */
    if (action === 'import') {
        FA.upload.import({
            elem: '#fa-import-file',
            result: '#fa-import-result',
            url: BASE + '/import',
            exts: 'csv|txt|xlsx',
            onSuccess: function () {
                FA.table.reload();
            }
        });
        return;
    }

    /* ---------- 列表表 ---------- */
    var cols = [
__COLS__
    ];

    FA.table.render({
        elem: '#table',
        url: BASE + '/index',
        pk: PK,
        title: TITLE,
        cols: [cols],
        searchForm: '#search-form',
        toolbar: '#toolbar',
        page: __PAGE__,
        limit: 20,
__TREE_OPTION____OPTIONS__
    });
});

JS;
    }

    /**
     * 表格列定义（每个字段一个对象字面量）
     * @return string
     */
    protected function jsColsCode(): string
    {
        $sortable = $this->sortFields();
        $base     = $this->targetApp . '/' . $this->controllerLower;
        $lines    = [];

        if ($this->withBatch) {
            $lines[] = "        {type: 'checkbox', fixed: 'left'}";
        }

        foreach ($this->listFields() as $field) {
            $name  = $field['name'];
            $title = $this->jsEscape($field['comment']);
            $atts  = ["field: '" . $name . "'", "title: '" . $title . "'"];

            if ($name === $this->pk) {
                $atts[] = 'width: 90';
            } elseif ($field['is_system']) {
                $atts[] = 'width: 170';
                $atts[] = 'time: true';
            } elseif ($field['component'] === 'image') {
                $atts[] = 'width: 100';
                $atts[] = 'image: true';
            } elseif ($field['component'] === 'images') {
                $atts[] = 'width: 150';
                $atts[] = 'images: true';
            } elseif ($field['component'] === 'file') {
                $atts[] = 'width: 150';
                $atts[] = 'file: true';
            } elseif ($field['component'] === 'switch') {
                $atts[] = 'width: 100';
                if ($name === 'status') {
                    $atts[] = 'switch: true';
                    $atts[] = "auth: '" . $base . "/status'";
                } else {
                    $atts[] = "options: {1: '启用', 0: '禁用'}, tag: true";
                }
            } elseif (in_array($field['component'], ['select', 'radio'], true)) {
                $atts[] = 'width: 120';
                if ($field['dict'] !== '') {
                    $atts[] = "dict: '" . $this->jsEscape($field['dict']) . "', tag: true";
                } elseif ($field['options'] !== []) {
                    $pairs = [];
                    foreach ($field['options'] as $opt) {
                        $pairs[] = "'" . $this->jsEscape($opt['value']) . "': '" . $this->jsEscape($opt['label']) . "'";
                    }
                    $atts[] = 'options: {' . implode(', ', $pairs) . '}, tag: true';
                }
            } elseif ($field['component'] === 'checkbox') {
                $atts[] = 'minWidth: 160';
                if ($field['options'] !== []) {
                    $map = [];
                    foreach ($field['options'] as $opt) {
                        $map[(string) $opt['value']] = $opt['label'];
                    }
                    $mapJs = (string) json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
                    $atts[] = "templet: function (d) { var map = " . $mapJs . "; var values = String(d." . $name . " == null ? '' : d." . $name . ").split(','); var out = []; values.forEach(function (v) { if (v !== '' && map[v] !== undefined) { out.push('<span class=\"layui-badge layui-bg-blue\">' + map[v] + '</span>'); } }); return out.join(' ') || '<span class=\"layui-word-aux\">-</span>'; }";
                }
            } elseif (in_array($field['component'], ['datetime', 'date', 'time'], true)) {
                $atts[] = 'width: ' . ($field['component'] === 'time' ? 100 : 170);
                if ($field['is_int_time']) {
                    $atts[] = 'time: true';
                }
            } elseif ($field['component'] === 'number') {
                $atts[] = 'width: 110';
            } elseif (in_array($field['component'], ['textarea', 'editor', 'json'], true)) {
                $atts[] = 'minWidth: 220';
                $atts[] = 'cut: true';
            } else {
                $atts[] = 'minWidth: 140';
            }

            if (in_array($name, $sortable, true)) {
                $atts[] = 'sort: true';
            }
            $lines[] = '        {' . implode(', ', $atts) . '}';
        }

        $lines = array_merge($lines, $this->joinColsCode());
        if ($lines === []) {
            $lines[] = "        {field: '" . $this->pk . "', title: 'ID', width: 90}";
        }

        return implode(",\n", $lines);
    }

    /**
     * 联查字段表格列（只读展示，统一可排序）
     * @return array<string>
     */
    protected function joinColsCode(): array
    {
        $lines = [];
        foreach ($this->joinFields() as $field) {
            $name  = $field['as'];
            $atts  = ["field: '" . $name . "'", "title: '" . $this->jsEscape($field['title']) . "'"];
            $component = $field['component'];

            if ($component === 'image') {
                $atts[] = 'width: 100';
                $atts[] = 'image: true';
            } elseif ($component === 'images') {
                $atts[] = 'width: 150';
                $atts[] = 'images: true';
            } elseif ($component === 'file') {
                $atts[] = 'width: 150';
                $atts[] = 'file: true';
            } elseif ($component === 'switch') {
                $atts[] = 'width: 100';
                $atts[] = "options: {1: '启用', 0: '禁用'}, tag: true";
            } elseif (in_array($component, ['select', 'radio'], true)) {
                $atts[] = 'width: 120';
                if ($field['dict'] !== '') {
                    $atts[] = "dict: '" . $this->jsEscape($field['dict']) . "', tag: true";
                } elseif ($field['options'] !== []) {
                    $pairs = [];
                    foreach ($field['options'] as $opt) {
                        $pairs[] = "'" . $this->jsEscape($opt['value']) . "': '" . $this->jsEscape($opt['label']) . "'";
                    }
                    $atts[] = 'options: {' . implode(', ', $pairs) . '}, tag: true';
                }
            } elseif ($component === 'checkbox') {
                $atts[] = 'minWidth: 160';
                if ($field['options'] !== []) {
                    $map = [];
                    foreach ($field['options'] as $opt) {
                        $map[(string) $opt['value']] = $opt['label'];
                    }
                    $mapJs = (string) json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
                    $atts[] = "templet: function (d) { var map = " . $mapJs . "; var values = String(d." . $name . " == null ? '' : d." . $name . ").split(','); var out = []; values.forEach(function (v) { if (v !== '' && map[v] !== undefined) { out.push('<span class=\"layui-badge layui-bg-blue\">' + map[v] + '</span>'); } }); return out.join(' ') || '<span class=\"layui-word-aux\">-</span>'; }";
                }
            } elseif (in_array($component, ['datetime', 'date', 'time'], true)) {
                $atts[] = 'width: ' . ($component === 'time' ? 100 : 170);
                if ($field['is_int_time']) {
                    $atts[] = 'time: true';
                }
            } elseif ($component === 'number') {
                $atts[] = 'width: 110';
            } elseif (in_array($component, ['textarea', 'editor', 'json'], true)) {
                $atts[] = 'minWidth: 220';
                $atts[] = 'cut: true';
            } else {
                $atts[] = 'minWidth: 140';
            }

            $atts[] = 'sort: true';
            $lines[] = '        {' . implode(', ', $atts) . '}';
        }

        return $lines;
    }

    /**
     * FA.table.render 的可选配置行
     * @return string
     */
    protected function jsTableOptionsCode(): string
    {
        $operate = [];
        if ($this->withUpdate) {
            $operate[] = 'edit';
        }
        if ($this->withRemove) {
            $operate[] = 'delete';
        }
        $batch = [];
        if ($this->withBatch) {
            if ($this->withRemove) {
                $batch[] = 'delete';
            }
            if (isset($this->fields['status'])) {
                $batch[] = 'status';
            }
        }

        $lines = [];
        $lines[] = '        operate: ' . $this->jsArrayList($operate);
        $lines[] = '        batch: ' . $this->jsArrayList($batch);
        $lines[] = "        addUrl: BASE + '/add'";
        if ($this->withUpdate) {
            $lines[] = "        editUrl: BASE + '/edit'";
        }
        if ($this->withRemove) {
            $lines[] = "        deleteUrl: BASE + '/delete'";
        }
        if (isset($this->fields['status'])) {
            $lines[] = "        statusUrl: BASE + '/status'";
        }
        if ($this->withExport) {
            $lines[] = "        exportUrl: BASE + '/export'";
        }
        if ($this->withImport) {
            $lines[] = "        importUrl: BASE + '/import'";
        }
        if ($this->withInline) {
            $lines[] = "        inlineUrl: BASE + '/inline'";
        }

        return implode(",\n", $lines);
    }

    /**
     * JS 字符串数组字面量（空数组输出 []）
     * @param array<string> $items
     * @return string
     */
    protected function jsArrayList(array $items): string
    {
        return '[' . implode(', ', array_map(static fn (string $item): string => "'" . $item . "'", $items)) . ']';
    }

    /**
     * JS 单引号字符串转义
     * @param string $text
     * @return string
     */
    protected function jsEscape(string $text): string
    {
        return str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", '', ' '], $text);
    }

    /**
     * 本次生成的 API 动作清单（按 list/detail/save/update/remove 固定顺序）
     * @return array<string>
     */
    protected function apiActionNames(): array
    {
        $names = [];
        foreach (['list', 'detail', 'save', 'update', 'remove'] as $action) {
            if ($this->apiActions[$action]) {
                $names[] = $action;
            }
        }
        return $names;
    }

    /**
     * 生成 API 控制器代码
     * @return string
     */
    protected function apiControllerCode(): string
    {
        $visible = [$this->pk];
        foreach ($this->listFields() as $field) {
            $visible[] = $field['name'];
        }
        foreach ($this->joinFields() as $field) {
            $visible[] = $field['as'];
        }

        $map = [
            '__TABLE__'         => $this->table,
            '__PK__'            => $this->pk,
            '__TIME__'          => date('Y-m-d H:i:s'),
            '__ROUTE__'         => $this->controllerLower,
            '__API_NS__'        => $this->apiControllerNamespace(),
            '__API_VALIDATE_NS__' => $this->apiValidateNamespace(),
            '__API_PREFIX__'    => ApiRoutes::prefix($this->apiVersion),
            '__API_VERSION__'   => $this->apiVersion,
            '__MODEL_NS__'      => 'app\\' . $this->targetApp . '\\model\\' . $this->modelClass(),
            '__MODEL__'         => $this->modelClass() . 'Model',
            '__VALIDATE__'      => $this->controller . 'Validate',
            '__CONTROLLER__'    => $this->controller,
            '__TITLE__'         => $this->escape($this->title),
            '__MODULE__'        => $this->escape($this->module),
            '__FILTER_FIELDS__' => $this->quoteList($this->filterParamNames()),
            '__FORM_FIELDS__'   => $this->quoteList(array_column($this->formFields(), 'name')),
            '__SORT_FIELDS__'   => $this->quoteList($this->sortFields()),
            '__VISIBLE_FIELDS__' => $this->quoteList(array_values(array_unique($visible))),
            '__INT_TIME_FIELDS__' => $this->quoteList(array_keys(array_filter($this->fields, fn($f) => $f['is_int_time']))),
            '__SELECT_FIELD_CONST__' => $this->joinConstCode(),
            '__LIST_FIELD__'    => $this->hasJoins() ? '->field(self::SELECT_FIELDS)' : '',
            '__DETAIL_QUERY__'  => $this->hasJoins()
                ? "\$this->buildQuery([])->field(self::SELECT_FIELDS)->where('t." . $this->pk . "', \$id)->find()"
                : $this->modelClass() . 'Model::find($id)',
            '__BUILD_QUERY_BODY__' => $this->buildQueryBody(false),
            '__SORT_RETURN__'   => $this->sortParamReturn(),
            '__RANGE_METHOD__'  => $this->hasJoins() && $this->needsRangeMethod() ? $this->rangeMethodCode() : '',
            '__SORT_DEFAULT__'  => $this->orderDefault(),
            '__PARAM_LIST__'    => $this->jsEscape($this->apiListParam()),
            '__PARAM_SAVE__'    => $this->jsEscape($this->apiSaveParam()),
            '__FORMAT_LINES__'  => $this->formatLines() === []
                ? ''
                : "        foreach (\$out as &\$row) {\n" . implode("\n", $this->formatLines()) . "\n        }\n        unset(\$row);",
        ];

        // 各动作方法块内含占位符，先单独渲染（list/detail 也可取消勾选）
        $map['__LIST_METHOD__']        = $this->apiActions['list'] ? strtr($this->apiListMethodTemplate(), $map) : '';
        $map['__DETAIL_METHOD__']      = $this->apiActions['detail'] ? strtr($this->apiDetailMethodTemplate(), $map) : '';
        $map['__SAVE_METHOD__']        = $this->apiActions['save'] ? strtr($this->apiSaveMethodTemplate(), $map) : '';
        $map['__UPDATE_METHOD__']      = $this->apiActions['update'] ? strtr($this->apiUpdateMethodTemplate(), $map) : '';
        $map['__REMOVE_METHOD__']      = $this->apiActions['remove'] ? strtr($this->apiRemoveMethodTemplate(), $map) : '';
        $map['__ID_PARAM_METHOD__']    = $this->apiActions['remove'] ? strtr($this->apiIdParamMethodTemplate(), $map) : '';
        $map['__FILTER_FORM_METHOD__'] = ($this->apiActions['save'] || $this->apiActions['update'])
            ? strtr($this->apiFilterFormMethodTemplate(), $map)
            : '';

        return strtr($this->apiControllerTemplate(), $map);
    }

    /**
     * API 控制器主体模板
     * @return string
     */
    protected function apiControllerTemplate(): string
    {
        return <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | FreeAdmin CRUD 生成的 API 接口（php think freeadmin:build --api=1 / --api-only=1）
// | 数据表：__TABLE__    主键：__PK__    生成时间：__TIME__
// | 访问路径：__API_PREFIX__/__ROUTE__/{action}（Token 鉴权 + 签名由中间件处理）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace __API_NS__;

use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use __API_VALIDATE_NS__\__VALIDATE__;
use __MODEL_NS__ as __MODEL__;
use think\App;
use think\db\BaseQuery;
use think\Response;

/**
 * __TITLE__接口
 * 复用业务应用的模型与验证器，不读后台 Session，不做后台布局渲染
 */
class __CONTROLLER__ extends BaseApiController
{
    /** @var __MODEL__ */
    protected __MODEL__ $model;

    /** 列表查询参数白名单 */
    protected const FILTER_FIELDS = [__FILTER_FIELDS__];

    /** 可写字段白名单 */
    protected const FORM_FIELDS = [__FORM_FIELDS__];

    /** 可排序字段白名单 */
    protected const SORT_FIELDS = [__SORT_FIELDS__];

    /** 输出字段白名单（防止敏感列外泄） */
    protected const VISIBLE_FIELDS = [__VISIBLE_FIELDS__];

    /** int 型时间字段 */
    protected const INT_TIME_FIELDS = [__INT_TIME_FIELDS__];
__SELECT_FIELD_CONST__
    /**
     * 构造函数
     * @param App  $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new __MODEL__();
    }

__LIST_METHOD____DETAIL_METHOD____SAVE_METHOD____UPDATE_METHOD____REMOVE_METHOD__    /**
     * 构造查询（非联查交给模型 scopeSearch；联查时主表别名 t，条件统一限定别名）
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
__BUILD_QUERY_BODY__    }

    /**
     * 排序参数
     * @return string
     */
    protected function sortParam(): string
    {
        $field = trim((string) $this->request->param('field', ''));
        $dir   = strtolower((string) $this->request->param('order', '')) === 'asc' ? 'asc' : 'desc';
        if ($field !== '' && in_array($field, self::SORT_FIELDS, true)) {
            return __SORT_RETURN__;
        }

        return '__SORT_DEFAULT__';
    }
__RANGE_METHOD__
__ID_PARAM_METHOD__    /**
     * 输出整理：字段白名单 + 时间格式化 + 枚举转文本
     * @param array $rows
     * @return array
     */
    protected function formatRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $item = [];
            foreach (self::VISIBLE_FIELDS as $field) {
                $item[$field] = $row[$field] ?? null;
            }
            $out[] = $item;
        }
__FORMAT_LINES__

        return $out;
    }

__FILTER_FORM_METHOD__}

PHP;
    }

    /**
     * API 列表方法模板（--api-actions 含 list 时输出）
     * @return string
     */
    protected function apiListMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 列表
     * @return Response
     */
    #[ApiDoc(title: '__TITLE__列表', group: '__MODULE__', method: 'GET', param: '__PARAM_LIST__', return: 'list,count,page,limit')]
    #[AuthNode(title: 'API-__TITLE__列表', module: '__MODULE__', app: 'api')]
    public function list(): Response
    {
        $this->needNode();
        [$page, $limit] = $this->pageParam();
        $params = $this->only(self::FILTER_FIELDS);
        $count  = $this->buildQuery($params)->count();
        $rows   = $this->buildQuery($params)__LIST_FIELD__->order($this->sortParam())->page($page, $limit)->select()->toArray();

        return $this->apiTable($this->formatRows($rows), $count);
    }

PHP;
    }

    /**
     * API 详情方法模板（--api-actions 含 detail 时输出）
     * @return string
     */
    protected function apiDetailMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 详情
     * @return Response
     */
    #[ApiDoc(title: '__TITLE__详情', group: '__MODULE__', method: 'GET', param: '__PK__:int:否:主键', return: '单条记录')]
    #[AuthNode(title: 'API-__TITLE__详情', module: '__MODULE__', app: 'api')]
    public function detail(): Response
    {
        $this->needNode();
        $id  = (int) $this->request->param('__PK__', 0);
        $row = __DETAIL_QUERY__;
        if ($row === null) {
            return $this->apiError('数据不存在', 404);
        }

        return $this->apiSuccess($this->formatRows([$row->toArray()])[0]);
    }

PHP;
    }

    /**
     * API 新增方法模板（--api-actions 含 save 时输出）
     * @return string
     */
    protected function apiSaveMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 新增
     * @return Response
     */
    #[ApiDoc(title: '新增__TITLE__', group: '__MODULE__', param: '__PARAM_SAVE__', return: '__PK__')]
    #[AuthNode(title: 'API-新增__TITLE__', module: '__MODULE__', app: 'api')]
    public function save(): Response
    {
        $this->needNode();
        $data = $this->filterForm($this->only(self::FORM_FIELDS));
        $this->validate(__VALIDATE__::class, $data, 'add');

        $model = new __MODEL__();
        if (!$model->save($data)) {
            return $this->apiError('新增失败，请检查提交数据');
        }

        return $this->apiSuccess(['__PK__' => (int) $model->getData('__PK__')], '新增成功');
    }

PHP;
    }

    /**
     * API 修改方法模板（--api-actions 含 update 时输出）
     * @return string
     */
    protected function apiUpdateMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 修改
     * @return Response
     */
    #[ApiDoc(title: '修改__TITLE__', group: '__MODULE__', param: '__PK__:int:否:主键|__PARAM_SAVE__', return: '__PK__')]
    #[AuthNode(title: 'API-修改__TITLE__', module: '__MODULE__', app: 'api')]
    public function update(): Response
    {
        $this->needNode();
        $id  = (int) $this->request->param('__PK__', 0);
        $row = __MODEL__::find($id);
        if ($row === null) {
            return $this->apiError('数据不存在', 404);
        }

        $data = $this->filterForm($this->only(self::FORM_FIELDS));
        $this->validate(__VALIDATE__::class, array_merge($data, ['__PK__' => $id]), 'edit');

        $row->save($data);

        return $this->apiSuccess(['__PK__' => $id], '保存成功');
    }

PHP;
    }

    /**
     * API 删除方法模板（--api-actions 含 remove 时输出）
     * @return string
     */
    protected function apiRemoveMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 删除（支持单条与批量，软删除表进入回收站）
     * @return Response
     */
    #[ApiDoc(title: '删除__TITLE__', group: '__MODULE__', param: '__PK__:int:是:单条主键|ids:string:是:批量主键逗号分隔', return: 'count')]
    #[AuthNode(title: 'API-删除__TITLE__', module: '__MODULE__', app: 'api')]
    public function remove(): Response
    {
        $this->needNode();
        $ids = $this->idParam();
        if ($ids === []) {
            return $this->apiError('请选择要删除的数据');
        }

        $rows  = __MODEL__::whereIn('__PK__', $ids)->select();
        $count = 0;
        foreach ($rows as $row) {
            $row->delete();
            $count++;
        }

        return $this->apiSuccess(['count' => $count], '已删除 ' . $count . ' 条数据');
    }

PHP;
    }

    /**
     * API 主键参数辅助方法模板（仅生成删除方法时输出）
     * @return string
     */
    protected function apiIdParamMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 主键参数（id 或 ids，最多 100 条）
     * @return array<int>
     */
    protected function idParam(): array
    {
        $raw = $this->request->param('ids', '');
        if (is_array($raw)) {
            $list = $raw;
        } else {
            $list = $raw === null || trim((string) $raw) === '' ? [$this->request->param('__PK__', '')] : explode(',', (string) $raw);
        }

        $ids = [];
        foreach ((array) $list as $value) {
            $id = (int) trim((string) $value);
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
            if (count($ids) >= 100) {
                break;
            }
        }

        return $ids;
    }

PHP;
    }

    /**
     * API 写入数据整理方法模板（生成新增或修改时输出）
     * @return string
     */
    protected function apiFilterFormMethodTemplate(): string
    {
        return <<<'PHP'
    /**
     * 写入数据整理：int 时间字段转时间戳
     * @param array $data
     * @return array
     */
    protected function filterForm(array $data): array
    {
        // 多选字段兼容数组提交（客户端传 ["a","b"] 时按逗号分隔入库）
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = implode(',', array_map('strval', $value));
            }
        }
        foreach (self::INT_TIME_FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value          = trim((string) $data[$field]);
            $time           = $value === '' ? false : strtotime($value);
            $data[$field]   = $time === false ? 0 : $time;
        }

        return $data;
    }
PHP;
    }

    /**
     * 列表接口参数说明（供 #[ApiDoc] 使用）
     * @return string
     */
    protected function apiListParam(): string
    {
        $items = ['page:int:否:页码', 'limit:int:否:每页数量', 'keyword:string:否:关键字'];
        foreach ($this->filterFields() as $field) {
            $type  = in_array($field['db_type'], ['int', 'bigint', 'mediumint', 'smallint', 'tinyint', 'decimal', 'float', 'double'], true)
                ? 'int'
                : 'string';
            $title = $field['comment'];
            if ($field['search'] === 'range') {
                $items[] = $field['name'] . '_start:string:否:' . $title . '起始';
                $items[] = $field['name'] . '_end:string:否:' . $title . '截止';
                continue;
            }
            $items[] = $field['name'] . ':' . $type . ':否:' . $title;
        }
        foreach ($this->joinFilterFields() as $field) {
            $type  = in_array($field['db_type'], ['int', 'bigint', 'mediumint', 'smallint', 'tinyint', 'decimal', 'float', 'double'], true)
                ? 'int'
                : 'string';
            $title = $field['title'];
            if ($field['search'] === 'range') {
                $items[] = $field['as'] . '_start:string:否:' . $title . '起始';
                $items[] = $field['as'] . '_end:string:否:' . $title . '截止';
                continue;
            }
            $items[] = $field['as'] . ':' . $type . ':否:' . $title;
        }

        return implode('|', $items);
    }

    /**
     * 写入接口参数说明（供 #[ApiDoc] 使用）
     * @return string
     */
    protected function apiSaveParam(): string
    {
        $items = [];
        foreach ($this->formFields() as $field) {
            $type = match (true) {
                in_array($field['db_type'], ['int', 'bigint', 'mediumint', 'smallint', 'tinyint', 'year'], true) => 'int',
                in_array($field['db_type'], ['decimal', 'float', 'double'], true) => 'float',
                default => 'string',
            };
            $need     = in_array('require', $field['rules'], true) ? '是' : '否';
            $items[]  = $field['name'] . ':' . $type . ':' . $need . ':' . $field['comment'];
        }

        return $items === [] ? '无可写字段' : implode('|', $items);
    }

    /**
     * 生成 API 验证器（唯一性校验与后台一致，击中唯一键时返回友好提示而非数据库异常）
     * @return string
     */
    protected function apiValidateCode(): string
    {
        return $this->buildValidate($this->apiValidateNamespace(), $this->controller . 'Validate', true);
    }
}
