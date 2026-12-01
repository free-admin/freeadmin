<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 生成配置服务（代码生成 / 接口管理共用）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\api\support\ApiRoutes;
use app\common\model\DictType;
use think\facade\Db;

/**
 * 生成配置服务
 *
 * 「代码生成」与「接口管理」两套入口共用同一份配置能力：
 *   1) 业务表清单（含推导控制器名与已生成标记、已生成接口版本）
 *   2) 目标应用清单 / API 版本清单 / 数据字典
 *   3) 数据表字段分析（默认推断 + 上次保存的字段/树状/联查配置回填）
 *   4) 字段配置文件读写（runtime/build/{app}/{controller}.json）
 *   5) 联查表字段探测（主表关联字段猜测，供多表联查配置界面使用）
 */
class GenConfigService
{
    /** 系统自带表（不展示也不允许生成，清单与安装校验保持一致） */
    public const SYSTEM_TABLES = InstallService::SYSTEM_TABLES;

    /** 框架自带表（迁移记录等，同样不属于业务表） */
    public const FRAMEWORK_TABLES = ['migrations'];

    /** @var array<string,array<int,string>>|null API 控制器已生成版本（控制器名 => 版本） */
    protected static ?array $apiControllerMap = null;

    /** @var array<string,array<string,array<int,string>>> 已保存配置的表 => 控制器（按应用缓存） */
    protected static array $tableControllerMap = [];

    /**
     * 当前连接的表前缀
     * @return string
     */
    public static function tablePrefix(): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        return $prefix === '' ? 'fa_' : $prefix;
    }

    /**
     * 下划线转大驼峰（与命令 Crud::studly 保持一致）
     * @param string $value
     * @return string
     */
    public static function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $value)));
    }

    /**
     * 大驼峰转下划线（小写，与命令 Crud::snake 保持一致：用于视图目录与页面脚本名）
     * @param string $value
     * @return string
     */
    public static function snake(string $value): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $value));
    }

    /**
     * 是否系统表 / 框架表（按去前缀短名判断）
     * @param string $short
     * @return bool
     */
    public static function isReserved(string $short): bool
    {
        return in_array($short, self::SYSTEM_TABLES, true) || in_array($short, self::FRAMEWORK_TABLES, true);
    }

    /**
     * 规范化表名：转小写并按需补前缀；非法返回空串
     * @param string $table
     * @return string
     */
    public static function normalizeTable(string $table): string
    {
        $table = strtolower(trim($table));
        if ($table === '' || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
            return '';
        }
        $prefix = self::tablePrefix();
        if ($prefix !== '' && !str_starts_with($table, $prefix)) {
            $table = $prefix . $table;
        }

        return preg_match('/^[a-z][a-z0-9_]*$/', $table) === 1 ? $table : '';
    }

    /**
     * 去表前缀短名
     * @param string $table
     * @return string
     */
    public static function shortName(string $table): string
    {
        $prefix = self::tablePrefix();
        return $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;
    }

    /**
     * 表是否存在
     * @param string $table 已规范化的表名
     * @return bool
     */
    public static function tableExists(string $table): bool
    {
        $table = self::normalizeTable($table);
        if ($table === '') {
            return false;
        }
        // 表名已通过正则白名单校验；本项目 Db::query 不支持 ? 占位符绑定，直接拼接
        return Db::query("SHOW TABLES LIKE '" . $table . "'") !== [];
    }

    /**
     * 业务表清单
     * @param string $app 生成控制器所属应用（用于判断后台控制器是否已生成）
     * @return array<int,array>
     */
    public static function tableList(string $app = 'admin'): array
    {
        $app    = preg_match('/^[a-z][a-z0-9_]*$/', $app) === 1 ? $app : 'admin';
        $prefix = self::tablePrefix();
        $apiMap = self::apiControllerVersions();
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
            // 系统表与框架表不展示：只能对业务表生成代码，避免误覆盖系统代码
            if (self::isReserved($short)) {
                continue;
            }
            $controller = self::studly($short);
            // 生成时允许自定义控制器名：合并已保存配置中的控制器名判断生成标记与接口版本
            $controllers = array_values(array_unique(array_merge([$controller], self::tableControllers($app)[$name] ?? [])));
            $versions    = [];
            $generated   = 0;
            foreach ($controllers as $ctrl) {
                foreach ($apiMap[$ctrl] ?? [] as $version) {
                    $versions[] = $version;
                }
                if (is_file(self::controllerFile($app, $ctrl))) {
                    $generated = 1;
                }
            }
            $versions = array_values(array_unique($versions));
            usort($versions, 'strnatcmp');
            $list[]     = [
                'table'        => $name,
                'short'        => $short,
                'comment'      => (string) ($row['Comment'] ?? ''),
                'rows'         => (int) ($row['Rows'] ?? 0),
                'controller'   => $controller,
                'generated'    => $generated,
                'api_generated' => $versions === [] ? 0 : 1,
                'api_versions' => $versions,
                // 自定义控制器名（与表名推导结果不同，供生成弹窗默认回填）
                'saved_controllers' => array_values(array_diff($controllers, [$controller])),
            ];
        }
        // 按表名排序
        usort($list, static fn(array $a, array $b): int => strcmp($a['short'], $b['short']));

        return $list;
    }

    /**
     * API 控制器已生成版本（控制器名 => 版本清单）
     * @return array<string,array<int,string>>
     */
    public static function apiControllerVersions(): array
    {
        if (self::$apiControllerMap !== null) {
            return self::$apiControllerMap;
        }
        $map = [];
        foreach (ApiRoutes::versionDirs() as $version => $dir) {
            foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
                $short = basename((string) $file, '.php');
                if ($short === '') {
                    continue;
                }
                $map[$short][] = $version;
            }
        }

        return self::$apiControllerMap = $map;
    }

    /**
     * 已保存字段配置的表 → 控制器映射（识别自定义控制器名生成的产物）
     * @param string $app
     * @return array<string,array<int,string>> 表名（含前缀）=> 控制器名清单
     */
    public static function tableControllers(string $app): array
    {
        $app = preg_match('/^[a-z][a-z0-9_]*$/', $app) === 1 ? $app : 'admin';
        if (isset(self::$tableControllerMap[$app])) {
            return self::$tableControllerMap[$app];
        }
        $map = [];
        $dir = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . $app;
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.json') as $file) {
            $data = json_decode((string) @file_get_contents((string) $file), true);
            $ctrl = basename((string) $file, '.json');
            if (!is_array($data) || preg_match('/^[A-Z][A-Za-z0-9]*$/', $ctrl) !== 1) {
                continue;
            }
            $table = self::normalizeTable((string) ($data['table'] ?? ''));
            if ($table !== '') {
                $map[$table][] = $ctrl;
            }
        }

        return self::$tableControllerMap[$app] = $map;
    }

    /**
     * 可生成的目标应用列表（扫描 app 目录，排除公共与安装应用）
     * @return array<int,array{name:string,title:string}>
     */
    public static function appList(): array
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
     * API 版本清单（供生成弹窗下拉选择）
     * @return array<int,array{version:string,prefix:string,default:int}>
     */
    public static function apiVersions(): array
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
     * 可用数据字典（启用状态的字典类型）
     * @return array<int,array{code:string,name:string}>
     */
    public static function dictList(): array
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
     * 规范化后台提交的字段配置 JSON（按字段名逐项覆盖默认推断）
     * @param string $json
     * @return array<int,array>
     * @throws \InvalidArgumentException
     */
    public static function normalizeFields(string $json): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }
        if (strlen($json) > 262144) {
            throw new \InvalidArgumentException('字段配置内容过大');
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('字段配置格式错误');
        }
        $list = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '' || preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                continue;
            }
            $list[] = [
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

        return $list;
    }

    /**
     * 校验并规范化联查配置 JSON，返回可保存/传参的原始结构
     * @param string $json
     * @param string $mainTable 主表（含前缀）
     * @return array{enabled:int,tables:array<int,array>}
     * @throws \InvalidArgumentException
     */
    public static function normalizeJoins(string $json, string $mainTable): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }
        if (strlen($json) > 262144) {
            throw new \InvalidArgumentException('联查配置内容过大');
        }

        return JoinConfigService::export(JoinConfigService::normalize($json, $mainTable));
    }

    /**
     * 数据表字段配置（默认推断 + 上次保存配置回填）
     * @param string $table      表名（可省略前缀）
     * @param string $app        生成应用（字段配置按应用 + 控制器隔离）
     * @param string $controller 控制器名（留空按表名推导）
     * @return array{table:string,pk:string,fields:array<int,array>,dicts:array,tree:int,tree_pid:string,joins:array}
     * @throws \InvalidArgumentException
     */
    public static function fields(string $table, string $app = 'admin', string $controller = ''): array
    {
        $table = self::normalizeTable($table);
        if ($table === '') {
            throw new \InvalidArgumentException('请选择合法的数据表');
        }
        $rows = TableSchemaService::columns($table);
        if ($rows === []) {
            throw new \InvalidArgumentException('数据表不存在：' . $table);
        }
        $pk     = TableSchemaService::primaryKey($rows);
        $fields = TableSchemaService::config(TableSchemaService::analyze($rows, $pk));

        $app        = preg_match('/^[a-z][a-z0-9_]*$/', $app) === 1 ? $app : 'admin';
        $controller = trim($controller);
        if ($controller === '' || preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            $controller = self::studly(self::shortName($table));
        }

        // 同一应用与控制器保存过的配置优先回填
        $saved = self::loadFieldConfig($app, $controller);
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

        return [
            'table'    => $table,
            'pk'       => $pk,
            'fields'   => $fields,
            'dicts'    => self::dictList(),
            'tree'     => $saved['tree'],
            'tree_pid' => $saved['tree_pid'],
            'joins'    => $saved['joins'],
        ];
    }

    /**
     * 联查表字段探测（字段清单 / 主键 / 主表关联字段猜测 / 默认输出字段）
     * @param string $table     联查表（可省略前缀）
     * @param string $mainTable 主表（可省略前缀）
     * @return array{table:string,short:string,comment:string,pk:string,fields:array<int,array>,default_fields:array<int,string>,guess_main_field:string}
     * @throws \InvalidArgumentException
     */
    public static function joinTable(string $table, string $mainTable): array
    {
        $table = self::normalizeTable($table);
        $main  = self::normalizeTable($mainTable);
        if ($table === '') {
            throw new \InvalidArgumentException('请选择合法的联查表');
        }
        if ($main === '') {
            throw new \InvalidArgumentException('请先选择主数据表');
        }
        if ($table === $main) {
            throw new \InvalidArgumentException('联查表不能与主表相同');
        }
        $rows = TableSchemaService::columns($table);
        if ($rows === []) {
            throw new \InvalidArgumentException('联查表不存在：' . $table);
        }
        $columnMap = [];
        foreach ($rows as $row) {
            $name = (string) ($row['Field'] ?? '');
            if ($name !== '') {
                $columnMap[$name] = $row;
            }
        }
        $mainColumns = [];
        foreach (TableSchemaService::columns($main) as $row) {
            $name = (string) ($row['Field'] ?? '');
            if ($name !== '') {
                $mainColumns[$name] = $row;
            }
        }

        $pk      = TableSchemaService::primaryKey($rows);
        $short   = self::shortName($table);
        $comment = '';
        $status  = Db::query("SHOW TABLE STATUS LIKE '" . $table . "'");
        if ($status !== []) {
            $comment = (string) ($status[0]['Comment'] ?? '');
        }

        return [
            'table'            => $table,
            'short'            => $short,
            'comment'          => $comment,
            'pk'               => $pk,
            'fields'           => JoinConfigService::tableFields($table),
            'default_fields'   => JoinConfigService::defaultFieldNames($columnMap, $pk),
            'guess_main_field' => JoinConfigService::guessMainField($short, $mainColumns),
        ];
    }

    /**
     * 读取已保存的字段配置（字段名 => 配置）、树状配置与联查配置
     * @param string $app
     * @param string $controller
     * @return array{fields:array<string,array>,tree:int,tree_pid:string,joins:array}
     */
    public static function loadFieldConfig(string $app, string $controller): array
    {
        $empty = ['fields' => [], 'tree' => 0, 'tree_pid' => '', 'joins' => []];
        $file  = self::fieldConfigFile($app, $controller);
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
            'joins'    => isset($data['joins']) && is_array($data['joins']) ? $data['joins'] : [],
        ];
    }

    /**
     * 保存字段配置（runtime 目录，不进入版本库）
     * @param string $app
     * @param string $controller
     * @param string $table
     * @param array  $fields
     * @param array  $build 树状配置（tree / tree_pid）与联查配置（joins）
     * @return void
     */
    public static function saveFieldConfig(string $app, string $controller, string $table, array $fields, array $build = []): void
    {
        $file = self::fieldConfigFile($app, $controller);
        if ($file === '') {
            return;
        }
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        // 未提交的配置项保留旧值（代码生成与接口管理分别维护字段/树状/联查配置）
        $current = [];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $current = $decoded;
            }
        }
        $tree = array_key_exists('tree', $build)
            ? ((int) $build['tree'] === 1 ? 1 : 0)
            : ((int) ($current['tree'] ?? 0) === 1 ? 1 : 0);
        $treePid = array_key_exists('tree_pid', $build)
            ? trim((string) $build['tree_pid'])
            : trim((string) ($current['tree_pid'] ?? ''));
        $joins = array_key_exists('joins', $build)
            ? (is_array($build['joins']) ? $build['joins'] : [])
            : (isset($current['joins']) && is_array($current['joins']) ? $current['joins'] : []);
        $data = [
            'table'      => $table,
            'app'        => $app,
            'controller' => $controller,
            'updated_at' => date('Y-m-d H:i:s'),
            'tree'       => $tree,
            'tree_pid'   => $treePid,
            'joins'      => $joins,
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
    public static function fieldConfigFile(string $app, string $controller): string
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $app) !== 1 || preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            return '';
        }

        return root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR
            . $app . DIRECTORY_SEPARATOR . $controller . '.json';
    }

    /**
     * 控制器文件路径（指定应用）
     * @param string $app
     * @param string $controller
     * @return string
     */
    public static function controllerFile(string $app, string $controller): string
    {
        return root_path('app') . $app . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . $controller . '.php';
    }

    /**
     * API 控制器与验证器的候选文件路径（默认版本顶层，其余版本子目录）
     * @param string $controller
     * @return array<int,string>
     */
    public static function apiFilePaths(string $controller): array
    {
        $controller = trim($controller);
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            return [];
        }
        $base    = root_path('app') . 'api' . DIRECTORY_SEPARATOR;
        $default = ApiRoutes::defaultVersion();
        $files   = [];
        foreach (array_keys(ApiRoutes::versions()) as $version) {
            $sub     = $version === $default ? '' : $version . DIRECTORY_SEPARATOR;
            $files[] = $base . 'controller' . DIRECTORY_SEPARATOR . $sub . $controller . '.php';
            $files[] = $base . 'validate' . DIRECTORY_SEPARATOR . $sub . $controller . 'Validate.php';
        }
        return $files;
    }

    /**
     * 是否存在已生成的接口文件
     * @param string $controller
     * @return bool
     */
    public static function hasApiFiles(string $controller): bool
    {
        foreach (self::apiFilePaths($controller) as $file) {
            if (is_file($file)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 删除后台 CRUD 生成文件（控制器/模型/验证器/视图/页面脚本）
     * @param string $app
     * @param string $controller
     * @return array<int,string> 已删除的相对路径
     * @throws \InvalidArgumentException
     */
    public static function deleteCrudFiles(string $app, string $controller): array
    {
        $app        = preg_match('/^[a-z][a-z0-9_]*$/', $app) === 1 ? $app : '';
        $controller = trim($controller);
        if ($app === '' || preg_match('/^[A-Z][A-Za-z0-9]*$/', $controller) !== 1) {
            throw new \InvalidArgumentException('删除参数不合法');
        }
        $appDir  = root_path('app') . $app . DIRECTORY_SEPARATOR;
        $snake   = self::snake($controller);
        $viewDir = $appDir . 'view' . DIRECTORY_SEPARATOR . $snake;
        $files   = [
            $appDir . 'controller' . DIRECTORY_SEPARATOR . $controller . '.php',
            $appDir . 'model' . DIRECTORY_SEPARATOR . $controller . '.php',
            $appDir . 'validate' . DIRECTORY_SEPARATOR . $controller . 'Validate.php',
            root_path() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR
                . 'js' . DIRECTORY_SEPARATOR . $app . DIRECTORY_SEPARATOR . $snake . '.js',
        ];
        foreach ((array) glob($viewDir . DIRECTORY_SEPARATOR . '*.html') as $file) {
            $files[] = (string) $file;
        }
        $deleted = self::unlinkFiles($files);
        if (is_dir($viewDir) && (array) glob($viewDir . DIRECTORY_SEPARATOR . '*') === []) {
            @rmdir($viewDir);
        }
        return $deleted;
    }

    /**
     * 删除 API 控制器与验证器（全部已登记版本）
     * @param string $controller
     * @return array<int,string> 已删除的相对路径
     */
    public static function deleteApiFiles(string $controller): array
    {
        return self::unlinkFiles(self::apiFilePaths($controller));
    }

    /**
     * 删除字段配置文件（runtime/build/{app}/{controller}.json）
     * @param string $app
     * @param string $controller
     * @return bool
     */
    public static function deleteFieldConfig(string $app, string $controller): bool
    {
        $file = self::fieldConfigFile($app, $controller);
        return $file !== '' && is_file($file) && @unlink($file);
    }

    /**
     * 删除文件并返回相对路径清单
     * @param array<int,string> $files
     * @return array<int,string>
     */
    protected static function unlinkFiles(array $files): array
    {
        $deleted = [];
        foreach ($files as $file) {
            if (!is_file($file) || !@unlink($file)) {
                continue;
            }
            $deleted[] = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', str_replace(root_path(), '', $file)), '/');
        }
        return $deleted;
    }
}
