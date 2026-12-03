<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件安装器
// | 生命周期：install / enable / disable / upgrade / uninstall
// | 契约：plugin-spec §5；任何阶段失败回滚到操作前状态
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\AuthNode;
use app\common\model\Plugin;
use app\common\model\PluginLicense;
use app\common\model\PluginMigration;
use app\common\model\PluginVersion;
use app\common\model\RoleNode;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;
use ZipArchive;

/**
 * 插件安装器
 * 安全要求：
 * 1) 解压防 zip-slip，扩展名白名单，包/单文件大小限制；
 * 2) 只写 plugins/{code}/ 与插件体系表；
 * 3) 安装包 sha256 由调用方（市场服务）校验后传入。
 */
class PluginInstaller
{
    /**
     * 安装插件包
     * @param string $zipFile 本地 zip 路径
     * @param string $source  market/upload
     * @return array 插件行数据
     */
    public static function installZip(string $zipFile, string $source = 'market'): array
    {
        [$manifest, $tmpDir] = self::prepare($zipFile);
        $code = (string) $manifest['code'];

        try {
            if (Plugin::where('code', '=', $code)->find() !== null) {
                throw new ApiException(1, '插件 ' . $code . ' 已安装，请在本地插件页执行升级');
            }
            self::checkDependencies($manifest);
            self::checkConflicts($manifest);

            // 落盘到 plugins/{code}
            $target = PluginRuntime::directory($code);
            if (is_dir($target)) {
                throw new ApiException(1, '插件目录已存在但未注册：' . $code . '，请先清理 plugins/' . $code);
            }
            self::moveDir($tmpDir, $target);

            Db::startTrans();
            try {
                $row = Plugin::create(self::rowData($manifest, $source, $zipFile));
                PluginVersion::create([
                    'plugin_code'    => $code,
                    'version'       => (string) $manifest['version'],
                    'changelog'     => self::json($manifest['changelog'] ?? []),
                    'package_sha256' => hash_file('sha256', $zipFile) ?: '',
                    'package_size'  => (int) filesize($zipFile),
                    'source'        => $source,
                    'installed_at'  => time(),
                ]);

                self::runDatabase($manifest, $code, 1);
                self::registerMenus($manifest, $code);
                self::registerNodes($manifest, $code);

                Db::commit();
            } catch (\Throwable $e) {
                Db::rollback();
                self::cleanupFailure($code);
                throw $e;
            }

            PluginRuntime::clearCache();
            PluginRuntime::dispatch('plugin.installed', ['code' => $code, 'version' => (string) $manifest['version']]);

            return $row->toArray();
        } catch (\Throwable $e) {
            self::removeDir($tmpDir);
            throw $e;
        }
    }

    /**
     * 升级插件包（备份 → 覆盖 → 迁移 → 更新记录）
     * @param string $zipFile
     * @param string $source
     * @return array
     */
    public static function upgradeZip(string $zipFile, string $source = 'market'): array
    {
        [$manifest, $tmpDir] = self::prepare($zipFile);
        $code = (string) $manifest['code'];
        $newVersion = (string) $manifest['version'];

        $row = Plugin::where('code', '=', $code)->find();
        if ($row === null) {
            self::removeDir($tmpDir);
            throw new ApiException(1, '插件 ' . $code . ' 未安装，请先安装');
        }
        if (version_compare($newVersion, (string) $row['version'], '<=')) {
            self::removeDir($tmpDir);
            throw new ApiException(1, '新版本 ' . $newVersion . ' 不高于当前版本 ' . $row['version']);
        }
        self::checkDependencies($manifest);
        self::checkConflicts($manifest);

        // 备份旧目录
        $backup = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'backup'
            . DIRECTORY_SEPARATOR . 'plugin_' . $code . '_' . date('YmdHis');
        self::copyDir(PluginRuntime::directory($code), $backup);

        try {
            $target = PluginRuntime::directory($code);
            self::removeDir($target);
            self::moveDir($tmpDir, $target);

            Db::startTrans();
            try {
                $batch = (int) PluginMigration::where('plugin_code', '=', $code)->max('batch') + 1;
                self::runDatabase($manifest, $code, $batch);

                self::removePluginMenus($code);
                self::removePluginNodes($code);
                self::registerMenus($manifest, $code);
                self::registerNodes($manifest, $code);

                $row->save(self::rowData($manifest, (string) $row['source'], $zipFile, false));
                $version = PluginVersion::where('plugin_code', '=', $code)
                    ->where('version', '=', $newVersion)->find();
                $versionData = [
                    'plugin_code'    => $code,
                    'version'       => $newVersion,
                    'changelog'     => self::json($manifest['changelog'] ?? []),
                    'package_sha256' => hash_file('sha256', $zipFile) ?: '',
                    'package_size'  => (int) filesize($zipFile),
                    'source'        => $source,
                    'installed_at'  => time(),
                ];
                if ($version === null) {
                    PluginVersion::create($versionData);
                } else {
                    $version->save($versionData);
                }

                Db::commit();
            } catch (\Throwable $e) {
                Db::rollback();
                self::removeDir(PluginRuntime::directory($code));
                self::moveDir($backup, PluginRuntime::directory($code));
                throw $e;
            }

            PluginRuntime::clearCache();
            PluginRuntime::dispatch('plugin.upgraded', ['code' => $code, 'version' => $newVersion]);

            return Plugin::where('code', '=', $code)->find()->toArray();
        } catch (\Throwable $e) {
            self::removeDir($tmpDir);
            throw $e;
        }
    }

    /**
     * 启用插件
     * @param string $code
     * @return void
     */
    public static function enable(string $code): void
    {
        $row = self::findOrFail($code);
        $manifest = [
            'code'         => $code,
            'requires'     => Plugin::parseJson($row['requires']),
            'dependencies' => Plugin::parseJson($row['dependencies']),
            'conflicts'    => Plugin::parseJson($row['conflicts']),
        ];
        self::checkDependencies($manifest);
        self::checkConflicts($manifest);

        $row->save(['status' => 1]);
        PluginRuntime::clearCache();
        PluginRuntime::dispatch('plugin.enabled', ['code' => $code]);
    }

    /**
     * 停用插件（数据与目录保留）
     * @param string $code
     * @return void
     */
    public static function disable(string $code): void
    {
        $row = self::findOrFail($code);
        $row->save(['status' => 0]);
        PluginRuntime::clearCache();
        PluginRuntime::dispatch('plugin.disabled', ['code' => $code]);
    }

    /**
     * 卸载插件
     * @param string $code
     * @param bool   $purgeData 是否执行 uninstall.sql 清理业务数据（false 保留数据）
     * @return void
     */
    public static function uninstall(string $code, bool $purgeData = false): void
    {
        $row = self::findOrFail($code);
        $row->save(['status' => 0]);

        // 1) 清理菜单与节点（含角色关联）
        self::removePluginMenus($code);
        self::removePluginNodes($code);

        // 2) 可选：执行插件自带的卸载 SQL
        if ($purgeData) {
            $sql = PluginRuntime::directory($code) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'uninstall.sql';
            if (is_file($sql)) {
                self::runSqlFile($sql);
            }
        }

        // 3) 删除注册与版本记录
        Plugin::where('code', '=', $code)->delete();
        PluginVersion::where('plugin_code', '=', $code)->delete();
        PluginMigration::where('plugin_code', '=', $code)->delete();
        PluginLicense::where('plugin_code', '=', $code)->delete();

        // 4) 删除插件目录
        self::removeDir(PluginRuntime::directory($code));

        PluginRuntime::clearCache();
        PluginRuntime::dispatch('plugin.uninstalled', ['code' => $code]);
    }

    /**
     * 解析并校验插件包，解压到临时目录
     * @param string $zipFile
     * @return array{0:array,1:string} [manifest, 临时目录]
     */
    public static function prepare(string $zipFile): array
    {
        if (!is_file($zipFile)) {
            throw new ApiException(1, '插件包不存在');
        }
        $limit = (int) config('plugin.limits.package_size', 50 * 1024 * 1024);
        if (filesize($zipFile) > $limit) {
            throw new ApiException(1, '插件包超过大小限制（' . round($limit / 1048576) . 'MB）');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new ApiException(1, '服务器未启用 zip 扩展，无法安装插件');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new ApiException(1, '插件包无法打开，请确认为 zip 格式');
        }

        try {
            $manifest = self::readManifest($zip);
            self::assertManifest($manifest);
            self::checkCompatibility($manifest);

            $tmpDir = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'plugin_tmp'
                . DIRECTORY_SEPARATOR . $manifest['code'] . '_' . date('YmdHis') . '_' . mt_rand(1000, 9999);
            self::extract($zip, $tmpDir, (string) ($manifest['_prefix'] ?? ''));

            return [$manifest, $tmpDir];
        } finally {
            $zip->close();
        }
    }

    /**
     * 读取并解析 plugin.json
     * @param ZipArchive $zip
     * @return array
     */
    protected static function readManifest(ZipArchive $zip): array
    {
        $candidate = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (basename($name) !== 'plugin.json') {
                continue;
            }
            $depth = substr_count(trim($name, '/'), '/');
            if ($depth <= 1) {
                $candidate = $name;
                break;
            }
        }
        if ($candidate === '') {
            throw new ApiException(1, '插件包缺少 plugin.json');
        }
        $content = (string) $zip->getFromName($candidate);
        $manifest = json_decode($content, true);
        if (!is_array($manifest)) {
            throw new ApiException(1, 'plugin.json 不是合法 JSON');
        }
        // 记录包内前缀（支持 zip 内多一层目录）
        $manifest['_prefix'] = substr($candidate, 0, -strlen('plugin.json'));
        return $manifest;
    }

    /**
     * 清单字段校验
     * @param array $manifest
     * @return void
     */
    protected static function assertManifest(array $manifest): void
    {
        $code = (string) ($manifest['code'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $code)) {
            throw new ApiException(1, 'plugin.json code 不合法（小写字母开头，仅含小写字母/数字/下划线）');
        }
        foreach (['name', 'version', 'description', 'author', 'license', 'entry'] as $field) {
            if (empty($manifest[$field])) {
                throw new ApiException(1, 'plugin.json 缺少必填字段：' . $field);
            }
        }
        if (!preg_match('/^\d+\.\d+\.\d+([\-+][0-9A-Za-z.\-]+)?$/', (string) $manifest['version'])) {
            throw new ApiException(1, 'plugin.json version 需为语义化版本，如 1.2.0');
        }
        if (!in_array((string) $manifest['license'], ['free', 'commercial'], true)) {
            throw new ApiException(1, 'plugin.json license 仅支持 free / commercial');
        }
        if (!is_array($manifest['requires'] ?? null)) {
            throw new ApiException(1, 'plugin.json requires 必须为对象');
        }
    }

    /**
     * 兼容性检查（PHP 版本 + 插件版版本范围）
     * @param array $manifest
     * @return void
     */
    protected static function checkCompatibility(array $manifest): void
    {
        $requires = (array) ($manifest['requires'] ?? []);
        if (!empty($requires['php']) && !self::satisfies(PHP_VERSION, (string) $requires['php'])) {
            throw new ApiException(1, '插件要求 PHP ' . $requires['php'] . '，当前 ' . PHP_VERSION);
        }
        $version = (string) config('freeadmin.version', '1.0.0');
        if (!empty($requires['freeadmin_plugin']) && !self::satisfies($version, (string) $requires['freeadmin_plugin'])) {
            throw new ApiException(1, '插件要求插件版 ' . $requires['freeadmin_plugin'] . '，当前 ' . $version);
        }
    }

    /**
     * 依赖检查（依赖必须已安装且启用、版本满足）
     * @param array $manifest
     * @return void
     */
    protected static function checkDependencies(array $manifest): void
    {
        foreach ((array) ($manifest['dependencies'] ?? []) as $depCode => $constraint) {
            $dep = Plugin::where('code', '=', (string) $depCode)->find();
            if ($dep === null) {
                throw new ApiException(1, '缺少依赖插件：' . $depCode);
            }
            if ((int) $dep['status'] !== 1) {
                throw new ApiException(1, '依赖插件未启用：' . $depCode);
            }
            if (!self::satisfies((string) $dep['version'], (string) $constraint)) {
                throw new ApiException(1, '依赖插件 ' . $depCode . ' 版本不满足 ' . $constraint . '（当前 ' . $dep['version'] . '）');
            }
        }
    }

    /**
     * 冲突检查
     * @param array $manifest
     * @return void
     */
    protected static function checkConflicts(array $manifest): void
    {
        $code = (string) ($manifest['code'] ?? '');
        $conflicts = array_values(array_filter(array_map('strval', (array) ($manifest['conflicts'] ?? []))));
        if ($conflicts === []) {
            return;
        }
        $exists = Plugin::whereIn('code', $conflicts)->where('status', '=', 1)->column('code');
        $exists = array_values(array_diff($exists, [$code]));
        if ($exists !== []) {
            throw new ApiException(1, '与已启用插件冲突：' . implode('、', $exists));
        }
    }

    /**
     * 解压（防 zip-slip + 扩展名白名单 + 体积限制）
     * @param ZipArchive $zip
     * @param string     $target 目标目录
     * @param string     $prefix 包内一级目录前缀（如 "payment_alipay-1.0.0/"）
     * @return void
     */
    protected static function extract(ZipArchive $zip, string $target, string $prefix = ''): void
    {
        $limits   = (array) config('plugin.limits', []);
        $maxFile  = (int) ($limits['file_size'] ?? 10 * 1024 * 1024);
        $maxCount = (int) ($limits['file_count'] ?? 5000);
        $allow    = array_map('strtolower', (array) ($limits['extensions'] ?? []));

        if ($zip->numFiles > $maxCount) {
            throw new ApiException(1, '插件包文件数量超过限制（' . $maxCount . '）');
        }

        self::ensureDir($target);
        $base = rtrim(str_replace(['/', '\\'], '/', $target), '/') . '/';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $name = str_replace('\\', '/', (string) $stat['name']);
            $name = ltrim($name, '/');
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if (str_contains($name, '..') || preg_match('#^[A-Za-z]:#', $name)) {
                throw new ApiException(1, '插件包含非法路径：' . $name);
            }
            if ((int) $stat['size'] > $maxFile) {
                throw new ApiException(1, '插件包含超大文件：' . $name);
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext === '' || !in_array($ext, $allow, true)) {
                throw new ApiException(1, '插件包含不允许的文件类型：' . $name);
            }

            $dest      = $base . $name;
            $normalized = str_replace('\\', '/', $dest);
            if (!str_starts_with($normalized, $base)) {
                throw new ApiException(1, '插件包含非法路径：' . $name);
            }
            self::ensureDir(dirname($dest));

            $stream = $zip->getStream($stat['name']);
            if ($stream === false) {
                throw new ApiException(1, '读取插件文件失败：' . $name);
            }
            $out = fopen($dest, 'wb');
            if ($out === false) {
                fclose($stream);
                throw new ApiException(1, '写入插件文件失败：' . $name);
            }
            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);
        }

        // 多一层目录时提升内容
        if ($prefix !== '' && is_dir($target . DIRECTORY_SEPARATOR . rtrim($prefix, '/'))) {
            self::promote($target, rtrim($prefix, '/'));
        }
    }

    /**
     * 将 zip 内一级目录提升为根
     * @param string $dir    解压目录
     * @param string $prefix 包内前缀，如 "payment_alipay-1.0.0/"
     * @return void
     */
    protected static function promote(string $dir, string $prefix): void
    {
        $inner = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $prefix);
        if (!is_dir($inner)) {
            return;
        }
        foreach ((array) scandir($inner) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            @rename($inner . DIRECTORY_SEPARATOR . $item, $dir . DIRECTORY_SEPARATOR . $item);
        }
        self::removeDir($inner);
    }

    /**
     * 执行插件数据库脚本与迁移
     * @param array  $manifest
     * @param string $code
     * @param int    $batch
     * @return void
     */
    protected static function runDatabase(array $manifest, string $code, int $batch): void
    {
        $base = PluginRuntime::directory($code);
        $db   = (array) ($manifest['database'] ?? []);
        $install = (string) ($db['install'] ?? 'database/install.sql');
        $sqlFile = $base . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $install);
        if (is_file($sqlFile)) {
            self::runSqlFile($sqlFile);
        }

        $migrations = (string) ($db['migrations'] ?? 'database/migrations');
        $migDir = $base . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $migrations);
        if (!is_dir($migDir)) {
            return;
        }
        $files = glob($migDir . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $relative = $migrations . '/' . basename($file);
            if (PluginMigration::where('plugin_code', '=', $code)->where('migration', '=', $relative)->find() !== null) {
                continue;
            }
            self::runMigrationFile($file);
            PluginMigration::create([
                'plugin_code' => $code,
                'migration'   => $relative,
                'batch'       => $batch,
                'executed_at' => time(),
            ]);
        }
    }

    /**
     * 执行插件迁移文件
     * 支持两种形式：返回 callable 的文件、含 up() 方法的类文件（Phinx 风格）
     * @param string $file
     * @return void
     */
    protected static function runMigrationFile(string $file): void
    {
        $before = get_declared_classes();
        $result = require $file;
        if ($result instanceof \Closure) {
            $result();
            return;
        }
        if (is_object($result) && method_exists($result, 'up')) {
            $result->up();
            return;
        }
        $newClasses = array_diff(get_declared_classes(), $before);
        foreach ($newClasses as $class) {
            $ref = new \ReflectionClass($class);
            if (!$ref->isAbstract() && $ref->hasMethod('up')) {
                $instance = $ref->newInstanceWithoutConstructor();
                $instance->up();
            }
        }
    }

    /**
     * 执行 SQL 文件（按 ; 换行拆分）
     * @param string $file
     * @return void
     */
    protected static function runSqlFile(string $file): void
    {
        $sql = (string) file_get_contents($file);
        $sql = preg_replace('/^\s*(--|#).*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*[\r\n]+/', $sql) ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            Db::execute($statement);
        }
    }

    /**
     * 注册插件菜单（顶级目录 + 页面菜单）
     * @param array  $manifest
     * @param string $code
     * @return void
     */
    protected static function registerMenus(array $manifest, string $code): void
    {
        $now = time();
        $parentId = (int) Db::name('menu')->insertGetId([
            'pid'         => 0,
            'app'         => 'admin',
            'type'        => 0,
            'title'       => (string) $manifest['name'],
            'icon'        => 'layui-icon-app',
            'url'         => '',
            'node_sign'   => '',
            'sort'        => 80,
            'status'      => 1,
            'target'      => 0,
            'plugin_code' => $code,
            'create_time' => $now,
            'update_time' => $now,
        ]);

        $sort = 1;
        foreach ((array) ($manifest['menus'] ?? []) as $item) {
            if (!is_array($item) || empty($item['title'])) {
                continue;
            }
            $path  = (string) ($item['path'] ?? 'index');
            $page  = trim((string) preg_replace('#^.*/#', '', $path));
            $page  = $page !== '' ? $page : 'index';
            $sign  = 'admin/plugin_' . $code . '/' . $page;
            Db::name('menu')->insert([
                'pid'         => $parentId,
                'app'         => 'admin',
                'type'        => 1,
                'title'       => (string) $item['title'],
                'icon'        => (string) ($item['icon'] ?? ''),
                'url'         => 'admin/plugin/run?code=' . $code . '&page=' . $page,
                'node_sign'   => $sign,
                'sort'        => (int) ($item['sort'] ?? $sort),
                'status'      => 1,
                'target'      => 0,
                'plugin_code' => $code,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            $sort++;
        }
    }

    /**
     * 注册插件权限节点
     * @param array  $manifest
     * @param string $code
     * @return void
     */
    protected static function registerNodes(array $manifest, string $code): void
    {
        $nodes = [];
        foreach ((array) ($manifest['nodes'] ?? []) as $sign) {
            $sign = strtolower(trim((string) $sign));
            if ($sign !== '') {
                $nodes[$sign] = '';
            }
        }
        // 菜单页面自动附带节点
        foreach ((array) ($manifest['menus'] ?? []) as $item) {
            if (!is_array($item) || empty($item['title'])) {
                continue;
            }
            $page = trim((string) preg_replace('#^.*/#', '', (string) ($item['path'] ?? 'index')));
            $sign = 'admin/plugin_' . $code . '/' . ($page !== '' ? $page : 'index');
            $nodes[$sign] = (string) $item['title'];
        }

        foreach ($nodes as $sign => $title) {
            $parts = explode('/', $sign);
            if (count($parts) !== 3) {
                continue;
            }
            $exists = AuthNode::where('sign', '=', $sign)->find();
            if ($exists !== null) {
                continue;
            }
            AuthNode::create([
                'app'         => $parts[0],
                'controller'  => $parts[1],
                'action'      => $parts[2],
                'sign'        => $sign,
                'title'       => $title !== '' ? $title : $sign,
                'module'      => (string) $manifest['name'],
                'is_menu'     => $title !== '' ? 1 : 0,
                'status'      => 1,
                'plugin_code' => $code,
            ]);
        }
    }

    /**
     * 删除插件菜单
     * @param string $code
     * @return void
     */
    protected static function removePluginMenus(string $code): void
    {
        Db::name('menu')->where('plugin_code', '=', $code)->delete();
    }

    /**
     * 删除插件节点（含角色授权关联）
     * @param string $code
     * @return void
     */
    protected static function removePluginNodes(string $code): void
    {
        $ids = AuthNode::where('plugin_code', '=', $code)->column('id');
        if ($ids !== []) {
            RoleNode::whereIn('node_id', $ids)->delete();
            AuthNode::whereIn('id', $ids)->delete();
        }
    }

    /**
     * 安装失败清理（目录已在调用方清理）
     * @param string $code
     * @return void
     */
    protected static function cleanupFailure(string $code): void
    {
        self::removePluginMenus($code);
        self::removePluginNodes($code);
        PluginVersion::where('plugin_code', '=', $code)->delete();
        PluginMigration::where('plugin_code', '=', $code)->delete();
        Plugin::where('code', '=', $code)->delete();
        self::removeDir(PluginRuntime::directory($code));
        PluginRuntime::clearCache();
    }

    /**
     * 插件行数据
     * @param array  $manifest
     * @param string $source
     * @param string $zipFile
     * @param bool   $first 首次安装
     * @return array
     */
    protected static function rowData(array $manifest, string $source, string $zipFile, bool $first = true): array
    {
        $data = [
            'code'            => (string) $manifest['code'],
            'name'            => (string) $manifest['name'],
            'version'         => (string) $manifest['version'],
            'description'     => (string) ($manifest['description'] ?? ''),
            'author'          => self::json($manifest['author'] ?? []),
            'license'         => (string) ($manifest['license'] ?? 'free'),
            'price'           => self::json($manifest['price'] ?? []),
            'icon'            => (string) ($manifest['icon'] ?? ''),
            'entry'           => (string) ($manifest['entry'] ?? 'src/Plugin.php'),
            'requires'        => self::json($manifest['requires'] ?? []),
            'dependencies'    => self::json($manifest['dependencies'] ?? []),
            'conflicts'       => self::json($manifest['conflicts'] ?? []),
            'hooks'           => self::json($manifest['hooks'] ?? []),
            'menus'           => self::json($manifest['menus'] ?? []),
            'nodes'           => self::json($manifest['nodes'] ?? []),
            'settings'        => self::json($manifest['settings'] ?? []),
            'source'          => $source,
            'package_sha256'  => hash_file('sha256', $zipFile) ?: '',
        ];
        if ($first) {
            $data['settings_values'] = '{}';
            $data['installed_at']    = time();
            $data['status']          = 0;
        }
        return $data;
    }

    /**
     * 查找插件或抛错
     * @param string $code
     * @return Plugin
     */
    protected static function findOrFail(string $code): Plugin
    {
        $row = Plugin::where('code', '=', $code)->find();
        if ($row === null) {
            throw new ApiException(1, '插件不存在：' . $code);
        }
        return $row;
    }

    /**
     * 版本约束匹配（支持 >= <= > < = ^ ~ 与空格分隔组合）
     * @param string $version
     * @param string $constraint
     * @return bool
     */
    public static function satisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (preg_split('/\s+/', $constraint) ?: [] as $clause) {
            if ($clause === '') {
                continue;
            }
            if (str_starts_with($clause, '^')) {
                $min = substr($clause, 1);
                $major = (int) explode('.', $min)[0];
                if (!version_compare($version, $min, '>=') || !version_compare($version, ($major + 1) . '.0.0', '<')) {
                    return false;
                }
                continue;
            }
            if (str_starts_with($clause, '~')) {
                $min = substr($clause, 1);
                $parts = explode('.', $min);
                $next = ($parts[0] ?? 0) . '.' . ((int) ($parts[1] ?? 0) + 1) . '.0';
                if (!version_compare($version, $min, '>=') || !version_compare($version, $next, '<')) {
                    return false;
                }
                continue;
            }
            if (preg_match('/^(>=|<=|>|<|=)?\s*(.+)$/', $clause, $m)) {
                $op = $m[1] !== '' ? $m[1] : '=';
                if (!version_compare($version, trim($m[2]), $op)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * 递归复制目录
     * @param string $src
     * @param string $dst
     * @return void
     */
    protected static function copyDir(string $src, string $dst): void
    {
        if (!is_dir($src)) {
            return;
        }
        self::ensureDir($dst);
        foreach ((array) scandir($src) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $src . DIRECTORY_SEPARATOR . $item;
            $to   = $dst . DIRECTORY_SEPARATOR . $item;
            if (is_dir($from)) {
                self::copyDir($from, $to);
            } else {
                @copy($from, $to);
            }
        }
    }

    /**
     * 移动目录（跨盘回退为复制+删除）
     * @param string $src
     * @param string $dst
     * @return void
     */
    protected static function moveDir(string $src, string $dst): void
    {
        self::ensureDir(dirname($dst));
        if (@rename($src, $dst)) {
            return;
        }
        self::copyDir($src, $dst);
        self::removeDir($src);
    }

    /**
     * 递归删除目录
     * @param string $dir
     * @return void
     */
    public static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach ((array) scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * 确保目录存在
     * @param string $dir
     * @return void
     */
    protected static function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    /**
     * JSON 编码
     * @param mixed $value
     * @return string
     */
    protected static function json(mixed $value): string
    {
        return (string) json_encode($value ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
