<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 生成应用服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\AdminRole;
use app\common\model\AuthNode;
use app\common\model\Menu;
use app\common\model\Role;
use app\common\model\RoleNode;
use think\facade\Cache;
use think\facade\Db;

/**
 * 生成应用服务
 * 1) 扫描 app 目录，区分系统内置应用与代码生成器创建的业务应用
 * 2) 生成标记：应用根目录 .freeadmin-app.json（兼容旧版 Index.php 生成注释）
 * 3) 删除应用：清理代码、静态脚本、API 生成文件、权限节点、菜单、角色，
 *    以及创建应用时生成的应用专属表（权限/菜单/主体关联，DROP TABLE）；
 *    业务数据表与上传文件一律保留
 */
class GeneratedAppService
{
    /** 生成标记文件名 */
    public const MARKER = '.freeadmin-app.json';

    /** 系统内置应用（禁止删除，仅包含实际存在的应用目录） */
    public const BUILTIN = ['admin', 'api', 'install', 'common'];

    /** 内置应用默认名称 */
    protected const BUILTIN_TITLES = [
        'admin'   => '后台管理',
        'api'     => 'API 接口',
        'install' => '安装向导',
        'common'  => '公共层',
    ];

    /** 生成应用类型：admin=后台应用（含菜单/登录/角色） front=前台应用（含登录，无后台菜单） */
    public const TYPES = ['admin', 'front'];

    /** 类型文案 */
    public const TYPE_TITLES = [
        'system' => '系统内置',
        'admin'  => '后台应用',
        'front'  => '前台应用',
        'manual' => '手工应用',
    ];

    /**
     * 全部应用列表（含内置应用）
     * @return array<int,array>
     */
    public static function all(): array
    {
        $list = [];
        foreach ((array) glob(root_path('app') . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename((string) $dir);
            if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1 || is_link((string) $dir)) {
                continue;
            }
            $list[] = self::info($name);
        }
        // 内置应用在前，其余按名称排序
        usort($list, function (array $a, array $b): int {
            if ($a['builtin'] !== $b['builtin']) {
                return $b['builtin'] <=> $a['builtin'];
            }
            return $a['name'] <=> $b['name'];
        });
        return $list;
    }

    /**
     * 参与后台菜单/权限/角色体系的应用（总后台 + 生成后台应用 + 手工应用）
     * 排除：api/install/common（无后台菜单与角色）与前台应用（无菜单与角色）
     * @return array<int,array{name:string,title:string,type:string}>
     */
    public static function adminApps(): array
    {
        $options = [['name' => 'admin', 'title' => '总后台（admin）', 'type' => 'admin']];
        foreach (self::all() as $app) {
            if ($app['name'] === 'admin' || !in_array($app['type'], ['admin', 'manual'], true)) {
                continue;
            }
            $options[] = [
                'name'  => (string) $app['name'],
                'title' => $app['title'] . '（' . $app['name'] . '）',
                'type'  => (string) $app['type'],
            ];
        }
        return $options;
    }

    /**
     * 会产生操作日志的应用（总后台 + 生成应用 + 手工应用）
     * 排除 api/install/common（接口/安装应用不经过后台操作日志中间件）
     * @return array<int,array{name:string,title:string,type:string}>
     */
    public static function logApps(): array
    {
        $options = [['name' => 'admin', 'title' => '总后台（admin）', 'type' => 'admin']];
        foreach (self::all() as $app) {
            if ($app['name'] === 'admin' || !in_array($app['type'], ['admin', 'front', 'manual'], true)) {
                continue;
            }
            $options[] = [
                'name'  => (string) $app['name'],
                'title' => $app['title'] . '（' . $app['name'] . '）',
                'type'  => (string) $app['type'],
            ];
        }
        return $options;
    }

    /**
     * 单个应用信息
     * @param string $name
     * @return array
     */
    public static function info(string $name): array
    {
        $name    = strtolower(trim($name));
        $appDir  = self::appPath($name);
        $meta    = self::readMarker($name);
        $builtin = self::isBuiltin($name);
        $created = trim((string) ($meta['created_at'] ?? ''));
        $generated = !$builtin && self::isGenerated($name);

        $title = trim((string) ($meta['title'] ?? ''));
        if ($title === '' && $builtin) {
            $title = self::BUILTIN_TITLES[$name] ?? $name;
        }
        if ($title === '') {
            $title = self::configTitle($name);
        }
        if ($title === '') {
            $title = $name;
        }

        // 应用类型：内置/后台/前台/手工（旧版生成应用无 type 标记时默认后台）
        if ($builtin) {
            $type = 'system';
        } elseif ($generated) {
            $metaType = strtolower(trim((string) ($meta['type'] ?? '')));
            $type     = in_array($metaType, self::TYPES, true) ? $metaType : 'admin';
        } else {
            $type = 'manual';
        }

        // 控制器数量与 CRUD 生成模块数量
        $controllers = 0;
        $modules     = 0;
        foreach (self::phpFiles($appDir . DIRECTORY_SEPARATOR . 'controller') as $file) {
            $controllers++;
            if (str_contains(self::head($file, 4096), 'FreeAdmin CRUD 生成代码')) {
                $modules++;
            }
        }

        $api = self::apiFiles($name);

        return [
            'name'        => $name,
            'title'       => $title,
            'builtin'     => $builtin ? 1 : 0,
            'generated'   => $generated ? 1 : 0,
            'deletable'   => $generated ? 1 : 0,
            'type'        => $type,
            'type_text'   => self::TYPE_TITLES[$type] ?? $type,
            'controllers' => $controllers,
            'modules'     => $modules,
            'api_files'   => count($api['controllers']) + count($api['validates']),
            'nodes'       => (int) AuthNode::where('app', '=', $name)->count(),
            'menus'       => self::menuCount($name),
            'roles'       => self::roleCount($name),
            'version'     => (string) ($meta['version'] ?? ''),
            'created_at'  => $created,
        ];
    }

    /**
     * 应用菜单数量（独立权限应用统计自己的菜单表）
     * @param string $name
     * @return int
     */
    protected static function menuCount(string $name): int
    {
        try {
            $table = MenuService::menuTable($name);
            if ($table !== (string) (new Menu())->getTable()) {
                return (int) Db::table($table)->count();
            }
        } catch (\Throwable $e) {
            return 0;
        }
        return (int) Menu::where('app', '=', $name)->count();
    }

    /**
     * 应用角色数量（独立权限应用统计自己的角色表）
     * @param string $name
     * @return int
     */
    protected static function roleCount(string $name): int
    {
        try {
            $profile = AppProfile::get($name);
            $table   = (string) ($profile['auth']['role_table'] ?? '');
            if (!empty($profile['independent']) && $table !== '' && SubjectService::tableExists($table)) {
                return (int) Db::table($table)->count();
            }
        } catch (\Throwable $e) {
            return 0;
        }
        return (int) Role::where('app', '=', $name)->count();
    }

    /**
     * 是否系统内置应用
     * @param string $name
     * @return bool
     */
    public static function isBuiltin(string $name): bool
    {
        return in_array(strtolower(trim($name)), self::BUILTIN, true);
    }

    /**
     * 是否由代码生成器创建
     * 优先读取生成标记；旧版应用通过默认控制器中的生成注释识别
     * @param string $name
     * @return bool
     */
    public static function isGenerated(string $name): bool
    {
        $name = strtolower(trim($name));
        if (self::isBuiltin($name)) {
            return false;
        }
        if (is_file(self::markerFile($name))) {
            return true;
        }
        $index = self::appPath($name) . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR . 'Index.php';
        if (!is_file($index)) {
            return false;
        }
        return str_contains(self::head($index, 4096), '由 php think freeadmin:app 生成');
    }

    /**
     * 写入生成标记（已存在时保留 created_at）
     * @param string $name
     * @param array  $meta
     * @return void
     */
    public static function writeMarker(string $name, array $meta = []): void
    {
        $name = strtolower(trim($name));
        $dir  = self::appPath($name);
        if (!is_dir($dir)) {
            throw new ApiException(1, '应用目录不存在：app/' . $name);
        }

        $data = array_merge(self::readMarker($name), $meta);
        $data['name']      = $name;
        $data['generator'] = (string) ($data['generator'] ?? 'freeadmin:app');
        $data['updated_at'] = date('Y-m-d H:i:s');
        if (empty($data['created_at'])) {
            $data['created_at'] = $data['updated_at'];
        }

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents(self::markerFile($name), $json . PHP_EOL) === false) {
            throw new ApiException(1, '生成标记写入失败：app/' . $name . '/' . self::MARKER);
        }
    }

    /**
     * 删除生成应用
     * 清理代码、静态脚本、API 生成文件、权限节点、菜单、角色，
     * 并删除创建应用时生成的权限/菜单/主体关联表；业务数据表保留
     * @param string $name
     * @return array 删除统计
     */
    public static function delete(string $name): array
    {
        $name = strtolower(trim($name));
        if ($name === '' || preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            throw new ApiException(1, '应用名不合法');
        }
        if (self::isBuiltin($name)) {
            throw new ApiException(1, '系统内置应用禁止删除：' . $name);
        }

        $appDir = self::appPath($name);
        if (!is_dir($appDir)) {
            throw new ApiException(1, '应用不存在：app/' . $name);
        }
        if (is_link($appDir)) {
            throw new ApiException(1, '应用目录为符号链接，禁止删除');
        }
        self::assertChildPath($appDir, root_path('app'));
        if (!self::isGenerated($name)) {
            throw new ApiException(1, '该应用不是由代码生成器创建，禁止在后台删除');
        }

        // 创建应用时生成的应用专属表（必须在应用目录移除前读取配置）
        $scaffoldTables = self::scaffoldTables($name);

        $api            = self::apiFiles($name);
        $apiControllers = array_values(array_unique(array_map(
            static fn(string $file): string => strtolower(basename($file, '.php')),
            $api['controllers']
        )));

        // 先把应用移出 app 目录（同盘重命名），保证删除过程中应用不可访问，失败可回滚
        $trash = root_path('app') . '.deleting.' . $name . '.' . time();
        if (!@rename($appDir, $trash)) {
            throw new ApiException(1, '应用目录无法移除，请检查 app 目录写入权限');
        }

        $stat = [
            'name'       => $name,
            'nodes'      => 0,
            'roles'      => 0,
            'menus'      => 0,
            'tables'     => 0,
            'files'      => 0,
            'api_files'  => 0,
            'static'     => 0,
            'incomplete' => 0,
        ];

        try {
            Db::transaction(function () use ($name, $apiControllers, &$stat): void {
                // 应用节点 + 该应用的 API 生成节点
                $nodeIds = AuthNode::where('app', '=', $name)->column('id');
                if ($apiControllers !== []) {
                    $apiIds  = AuthNode::where('app', '=', 'api')
                        ->whereIn('controller', $apiControllers)
                        ->column('id');
                    $nodeIds = array_merge($nodeIds, $apiIds);
                }
                $nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
                if ($nodeIds !== []) {
                    $stat['roles'] = (int) RoleNode::whereIn('node_id', $nodeIds)->delete();
                    $stat['nodes'] = (int) AuthNode::whereIn('id', $nodeIds)->delete();
                }

                // 应用菜单及其子菜单
                $menuIds = self::menuIds($name);
                if ($menuIds !== []) {
                    $stat['menus'] = (int) Menu::whereIn('id', $menuIds)->delete();
                }

                // 应用归属角色（含管理员绑定与权限关联，物理删除）
                $roleIds = Role::where('app', '=', $name)->column('id');
                if ($roleIds !== []) {
                    $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
                    $stat['roles'] += (int) AdminRole::whereIn('role_id', $roleIds)->delete();
                    $stat['roles'] += (int) RoleNode::whereIn('role_id', $roleIds)->delete();
                    Role::destroy($roleIds, true);
                }
            });
        } catch (\Throwable $e) {
            // 数据库删除失败，恢复应用目录
            @rename($trash, $appDir);
            throw new ApiException(1, '删除失败，已保留应用：' . $e->getMessage());
        }

        // 删除创建应用时生成的权限/菜单/主体关联表
        // （MySQL DDL 隐式提交，不能放进事务；单表失败不阻断应用删除）
        $stat['tables'] = self::dropScaffoldTables($scaffoldTables);

        // 应用目录
        $stat['files'] = self::removeDirectory($trash);
        if (is_dir($trash)) {
            $stat['incomplete'] = 1;
        }

        // API 控制器与验证器（仅删除生成器产物，删除前再次校验路径）
        foreach (array_merge($api['controllers'], $api['validates']) as $file) {
            if (!is_file($file) || is_link($file)) {
                continue;
            }
            try {
                self::assertChildPath($file, root_path('app') . 'api');
            } catch (ApiException $e) {
                continue;
            }
            if (@unlink($file)) {
                $stat['api_files']++;
            }
        }

        // 应用静态脚本目录
        $staticDir = root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . $name;
        if (is_dir($staticDir) && !is_link($staticDir)) {
            self::assertChildPath($staticDir, root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'js');
            self::removeDirectory($staticDir);
            if (!is_dir($staticDir)) {
                $stat['static'] = 1;
            }
        }

        // 代码生成保存的字段配置（runtime/build/{应用}）
        $buildDir = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . $name;
        if (is_dir($buildDir) && !is_link($buildDir)) {
            self::assertChildPath($buildDir, root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'build');
            self::removeDirectory($buildDir);
        }

        // 复查是否仍有未清理的生成物，提醒调用方人工处理
        foreach (array_merge($api['controllers'], $api['validates']) as $file) {
            if (is_file($file)) {
                $stat['incomplete'] = 1;
                break;
            }
        }
        if (is_dir($staticDir)) {
            $stat['incomplete'] = 1;
        }

        // 节点、角色、菜单均已变化，清空缓存
        NodeService::clearCache();
        Cache::clear();

        return $stat;
    }

    /**
     * 创建应用时由生成器创建的数据库表（凭应用配置判定）
     * 独立权限：管理员/部门/角色/管理员角色/角色节点/应用菜单
     * 继承+主体绑定：管理员主体映射表
     * @param string $name
     * @return array<int,string>
     */
    protected static function scaffoldTables(string $name): array
    {
        $profile = AppProfile::get($name);
        $auth    = (array) ($profile['auth'] ?? []);
        if (!empty($profile['independent'])) {
            $keys = ['admin_table', 'dept_table', 'role_table', 'admin_role_table', 'role_node_table', 'menu_table'];
        } elseif (!empty($profile['subject']['enabled'])) {
            $keys = ['admin_subject_table'];
        } else {
            $keys = [];
        }
        $tables = [];
        foreach ($keys as $key) {
            $table = trim((string) ($auth[$key] ?? ''));
            if ($table !== '') {
                $tables[] = $table;
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * 删除应用专属表
     * 安全防护：仅允许当前库前缀内、非系统表的合法表名，且表必须真实存在
     * @param array<int,string> $tables
     * @return int 实际删除的表数量
     */
    protected static function dropScaffoldTables(array $tables): int
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        $prefix = strtolower($prefix === '' ? 'fa_' : $prefix);
        $system = array_map(
            static fn(string $bare): string => $prefix . strtolower($bare),
            InstallService::SYSTEM_TABLES
        );
        $count = 0;
        foreach ($tables as $table) {
            $table = (string) $table;
            if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1
                || !str_starts_with(strtolower($table), $prefix)
                || in_array(strtolower($table), $system, true)) {
                continue;
            }
            try {
                if (!SubjectService::tableExists($table)) {
                    continue;
                }
                Db::execute('DROP TABLE IF EXISTS `' . $table . '`');
                $count++;
            } catch (\Throwable $e) {
                // 单表删除失败不阻断应用删除流程
            }
        }

        return $count;
    }

    /**
     * 应用的 API 生成文件
     * 仅识别带生成标记且引用 app\{应用}\model 命名空间的控制器，避免误删手写接口
     * @param string $name
     * @return array{controllers:array<string>,validates:array<string>}
     */
    protected static function apiFiles(string $name): array
    {
        $result = ['controllers' => [], 'validates' => []];
        $base   = root_path('app') . 'api' . DIRECTORY_SEPARATOR;
        $dir    = $base . 'controller';
        if (!is_dir($dir)) {
            return $result;
        }

        $modelNs = 'app\\' . $name . '\\model\\';
        foreach (self::phpFiles($dir) as $file) {
            $text = self::head($file, 8192);
            if (!str_contains($text, 'FreeAdmin CRUD 生成的 API 接口') || !str_contains($text, $modelNs)) {
                continue;
            }
            $result['controllers'][] = $file;

            $validate = $base . 'validate' . DIRECTORY_SEPARATOR . basename($file, '.php') . 'Validate.php';
            if (!is_file($validate)) {
                continue;
            }
            $vtext = self::head($validate, 4096);
            if (str_contains($vtext, 'FreeAdmin CRUD 生成代码') && str_contains($vtext, 'app\\api\\validate')) {
                $result['validates'][] = $validate;
            }
        }

        return $result;
    }

    /**
     * 应用关联菜单 ID（含子菜单）
     * 匹配规则：app 字段、node_sign 前缀、url 前缀
     * @param string $name
     * @return array<int>
     */
    protected static function menuIds(string $name): array
    {
        $ids = Menu::where(function ($query) use ($name): void {
            $query->where('app', '=', $name)
                ->whereOr('node_sign', 'like', $name . '/%')
                ->whereOr('url', 'like', $name . '/%');
        })->column('id');

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        // 递归补齐子菜单，避免只删父级留下孤儿菜单
        $all   = $ids;
        $queue = $ids;
        while ($queue !== []) {
            $children = array_values(array_unique(array_map('intval', Menu::whereIn('pid', $queue)->column('id'))));
            $new      = array_values(array_diff($children, $all));
            if ($new === []) {
                break;
            }
            $all   = array_merge($all, $new);
            $queue = $new;
        }

        return array_values(array_unique($all));
    }

    /**
     * 递归删除目录，返回删除的文件数
     * @param string $dir
     * @return int
     */
    protected static function removeDirectory(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        if (is_link($dir)) {
            return @unlink($dir) ? 1 : 0;
        }

        $count = 0;
        $items = scandir($dir);
        if ($items === false) {
            return $count;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $count += self::removeDirectory($path);
                continue;
            }
            if (@unlink($path)) {
                $count++;
            }
        }
        @rmdir($dir);

        return $count;
    }

    /**
     * 读取生成标记
     * @param string $name
     * @return array
     */
    protected static function readMarker(string $name): array
    {
        $file = self::markerFile($name);
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /**
     * 应用配置中的中文名称（读取 config/app.php 的 app_title）
     * @param string $name
     * @return string
     */
    protected static function configTitle(string $name): string
    {
        $file = self::appPath($name) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        if (!is_file($file)) {
            return '';
        }
        $text = (string) @file_get_contents($file);
        if (preg_match("/'app_title'\\s*=>\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $text, $match) !== 1) {
            return '';
        }
        return trim(stripcslashes($match[1]));
    }

    /**
     * 递归取目录下的 PHP 文件
     * @param string $dir
     * @return array<string>
     */
    protected static function phpFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            $files[] = (string) $file;
        }
        foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $sub) {
            if (is_link((string) $sub)) {
                continue;
            }
            $files = array_merge($files, self::phpFiles((string) $sub));
        }
        return $files;
    }

    /**
     * 读取文件头部（只用于特征识别，避免整文件加载）
     * @param string $file
     * @param int    $length
     * @return string
     */
    protected static function head(string $file, int $length): string
    {
        $fp = @fopen($file, 'rb');
        if ($fp === false) {
            return '';
        }
        $text = (string) fread($fp, $length);
        fclose($fp);
        return $text;
    }

    /**
     * 校验路径位于指定根目录内
     * @param string $path
     * @param string $root
     * @return void
     */
    protected static function assertChildPath(string $path, string $root): void
    {
        $realRoot = realpath($root);
        $realPath = realpath($path);
        if ($realRoot === false || $realPath === false) {
            throw new ApiException(1, '路径不存在：' . $path);
        }
        $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/');
        $realPath = str_replace('\\', '/', $realPath);
        if (!str_starts_with($realPath, $realRoot . '/')) {
            throw new ApiException(1, '非法路径：' . $path);
        }
    }

    /**
     * 应用目录
     * @param string $name
     * @return string
     */
    protected static function appPath(string $name): string
    {
        return root_path('app') . $name;
    }

    /**
     * 生成标记文件路径
     * @param string $name
     * @return string
     */
    protected static function markerFile(string $name): string
    {
        return self::appPath($name) . DIRECTORY_SEPARATOR . self::MARKER;
    }
}