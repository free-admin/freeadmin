<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统升级服务（主版本，product=freeadmin）
// | 流程：检查更新 → 下载 → sha256/签名校验 → 备份 → 替换 → 迁移 → 失败回滚
// | 契约：freeadmin_service/docs/update-manifest.md
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\cloud\Endpoint;
use app\common\model\Menu;

/**
 * 系统升级服务
 * 1) 云服务地址内置在 Endpoint（混淆存储），本服务不读取任何地址配置项；
 * 2) 站点标识 / 密钥 / HMAC 验签密钥存 fa_config（密钥加密入库）；
 * 3) 升级备份位于 runtime/backup/update_*，回滚按备份清单逐文件恢复；
 * 4) 发布包内出现 .env、runtime、vendor 等受保护路径一律拒绝。
 */
class UpgradeService
{
    /** 发布包内禁止覆盖的路径（相对项目根，小写比较） */
    protected const PROTECTED = ['.env', '.env.example', '.user.ini', 'runtime', 'public/storage', 'vendor', '.git'];

    /** fa_config 配置键 */
    protected const KEY_SITE_ID         = 'upgrade_site_id';
    protected const KEY_SITE_SECRET     = 'upgrade_site_secret';
    protected const KEY_HMAC_SECRET     = 'upgrade_hmac_secret';
    protected const KEY_CHANNEL         = 'upgrade_channel';
    protected const KEY_IGNORED_VERSION = 'upgrade_ignored_version';

    // ------------------------------------------------------------------
    // 配置
    // ------------------------------------------------------------------

    /**
     * 升级配置（数据库优先，密钥解密）
     * @return array{enable:bool,product:string,channel:string,site_id:string,site_secret:string,hmac_secret:string,public_key:string,endpoint:string}
     */
    public static function settings(): array
    {
        $cfg = (array) config('freeadmin.upgrade', []);
        $channel = (string) (fa_config(self::KEY_CHANNEL, '') ?: ($cfg['channel'] ?? 'stable'));

        return [
            'enable'      => (bool) ($cfg['enable'] ?? true),
            'product'     => (string) ($cfg['product'] ?? 'freeadmin'),
            'channel'     => in_array($channel, ['stable', 'beta'], true) ? $channel : 'stable',
            'site_id'     => trim((string) fa_config(self::KEY_SITE_ID, '')),
            'site_secret' => ConfigService::getSecret(self::KEY_SITE_SECRET),
            'hmac_secret' => ConfigService::getSecret(self::KEY_HMAC_SECRET, Endpoint::hmacSecret()),
            'public_key'  => trim((string) (fa_config('upgrade_ed25519_public_key', '') ?: ($cfg['ed25519_public_key'] ?? ''))),
            'endpoint'    => Endpoint::url(),
        ];
    }

    /**
     * 保存站点绑定（密钥加密入库；留空的密钥项保持原值）
     * @param array $data site_id / site_secret / hmac_secret / channel
     * @return array
     */
    public static function saveSettings(array $data): array
    {
        $siteId  = trim((string) ($data['site_id'] ?? ''));
        $secret  = trim((string) ($data['site_secret'] ?? ''));
        $hmac    = trim((string) ($data['hmac_secret'] ?? ''));
        $channel = (string) ($data['channel'] ?? 'stable');

        if ($siteId !== '' && !preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $siteId)) {
            throw new ApiException(1, '站点标识格式不正确（字母/数字/下划线/短横线，4-64 位）');
        }
        if ($secret !== '' && !preg_match('/^[A-Za-z0-9=_\-\.\/\+]{16,128}$/', $secret)) {
            throw new ApiException(1, '站点密钥格式不正确（至少 16 位）');
        }

        ConfigService::set(self::KEY_CHANNEL, in_array($channel, ['stable', 'beta'], true) ? $channel : 'stable');
        if ($siteId !== '') {
            ConfigService::set(self::KEY_SITE_ID, $siteId);
        }
        if ($secret !== '') {
            ConfigService::set(self::KEY_SITE_SECRET, $secret, true);
        }
        if ($hmac !== '') {
            ConfigService::set(self::KEY_HMAC_SECRET, $hmac, true);
        }

        return self::settings();
    }

    /**
     * 已忽略的更新版本（出现更高版本时会再次提醒）
     * @return string
     */
    public static function ignoredVersion(): string
    {
        $version = trim((string) fa_config(self::KEY_IGNORED_VERSION, ''));
        return preg_match('/^\d+\.\d+\.\d+$/', $version) === 1 ? $version : '';
    }

    /**
     * 暂时忽略指定版本的更新提醒
     * @param string $version
     * @return string 已忽略的版本号
     */
    public static function ignore(string $version): string
    {
        $version = trim($version);
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw new ApiException(1, '版本号格式不正确');
        }
        if (version_compare($version, self::currentVersion(), '<=')) {
            throw new ApiException(1, '只能忽略高于当前版本 ' . self::currentVersion() . ' 的新版本');
        }

        ConfigService::set(self::KEY_IGNORED_VERSION, $version);
        return $version;
    }

    /**
     * 恢复更新提醒（清除已忽略版本）
     * @return void
     */
    public static function clearIgnore(): void
    {
        ConfigService::set(self::KEY_IGNORED_VERSION, '');
    }

    /**
     * 当前系统版本（优先读取根目录 VERSION 文件）
     * @return string
     */
    public static function currentVersion(): string
    {
        $file = root_path() . 'VERSION';
        if (is_file($file)) {
            $version = trim((string) @file_get_contents($file));
            if (preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                return $version;
            }
        }
        return (string) config('freeadmin.version', '1.0.0');
    }

    /**
     * 系统环境自检（升级前检测：运行环境 / 扩展 / 目录权限 / 磁盘 / 绑定）
     * @return array<int, array{name:string,ok:bool,detail:string}>
     */
    public static function diagnose(): array
    {
        $settings = self::settings();
        $items    = [];

        $items[] = [
            'name'   => 'PHP 版本',
            'ok'     => version_compare(PHP_VERSION, '8.2.0', '>='),
            'detail' => PHP_VERSION . '（要求 ≥ 8.2.0）',
        ];
        $items[] = [
            'name'   => 'zip 扩展',
            'ok'     => class_exists(\ZipArchive::class),
            'detail' => class_exists(\ZipArchive::class) ? '已启用，可解压安装包' : '未启用，无法解压安装包',
        ];
        $sodium  = function_exists('sodium_crypto_sign_verify_detached');
        $items[] = [
            'name'   => 'Ed25519 验签',
            'ok'     => $sodium,
            'detail' => $sodium ? 'sodium 已启用，使用 Ed25519 验签' : 'sodium 未启用，将降级 HMAC 验签',
        ];

        foreach (['根目录可写' => root_path(), 'runtime 可写' => runtime_path(), 'public 可写' => public_path()] as $name => $dir) {
            $writable = is_dir($dir) && is_writable($dir);
            $items[]  = [
                'name'   => $name,
                'ok'     => $writable,
                'detail' => $writable ? '可写' : '不可写：' . $dir,
            ];
        }

        $free   = @disk_free_space(root_path());
        $enough = $free === false || $free >= 300 * 1024 * 1024;
        $items[] = [
            'name'   => '磁盘空间',
            'ok'     => $enough,
            'detail' => $free === false ? '无法检测剩余空间' : BackupService::formatSize((int) $free) . ' 可用（建议 ≥ 300 MB）',
        ];

        $bound   = $settings['site_id'] !== '' && $settings['site_secret'] !== '';
        $items[] = [
            'name'   => '站点绑定',
            'ok'     => $bound,
            'detail' => $bound ? '已绑定站点 ' . $settings['site_id'] : '未绑定，检查更新前需填写站点标识与站点密钥',
        ];

        $current = self::currentVersion();
        $items[] = [
            'name'   => '当前版本',
            'ok'     => preg_match('/^\d+\.\d+\.\d+$/', $current) === 1,
            'detail' => $current,
        ];

        return $items;
    }

    /**
     * 确保升级模块的权限节点与菜单存在（旧库 / 导入库自愈）
     * @return void
     */
    public static function ensureRegistered(): void
    {
        try {
            NodeService::register('admin', 'Upgrade', 'index', '版本与升级', '云服务', 1);
            NodeService::register('admin', 'Upgrade', 'check', '检查更新', '云服务');
            NodeService::register('admin', 'Upgrade', 'save', '保存升级设置', '云服务');
            NodeService::register('admin', 'Upgrade', 'run', '执行升级', '云服务');
            NodeService::register('admin', 'Upgrade', 'rollback', '回滚升级', '云服务');
            NodeService::register('admin', 'Upgrade', 'ignore', '忽略升级版本', '云服务');
            NodeService::register('admin', 'Upgrade', 'unignore', '恢复升级提醒', '云服务');

            // 云服务主菜单（顶级），旧库首次访问升级页时自动创建
            $parent = Menu::where('app', 'admin')->where('pid', 0)->where('title', '云服务')->find();
            if (!$parent) {
                $parent = Menu::create([
                    'pid'       => 0,
                    'app'       => 'admin',
                    'type'      => 0,
                    'title'     => '云服务',
                    'icon'      => 'layui-icon-cloud',
                    'url'       => '',
                    'node_sign' => '',
                    'sort'      => 25,
                    'status'    => 1,
                    'target'    => 0,
                ]);
            }
            $pid = (int) ($parent['id'] ?? 0);

            // 已存在的升级菜单自愈：挂到云服务下，统一改名为「版本与升级」
            $menu = Menu::where('node_sign', 'admin/upgrade/index')->find();
            if ($menu) {
                if ((int) $menu['pid'] !== $pid || (string) $menu['title'] !== '版本与升级' || (int) $menu['sort'] !== 10) {
                    $menu->save(['pid' => $pid, 'title' => '版本与升级', 'sort' => 10]);
                }
                return;
            }

            Menu::create([
                'pid'       => $pid,
                'app'       => 'admin',
                'type'      => 1,
                'title'     => '版本与升级',
                'icon'      => 'layui-icon-upward',
                'url'       => 'admin/upgrade/index',
                'node_sign' => 'admin/upgrade/index',
                'sort'      => 10,
                'status'    => 1,
                'target'    => 0,
            ]);
        } catch (\Throwable $e) {
            // 自愈失败不影响正常使用
        }
    }

    // ------------------------------------------------------------------
    // 检查更新
    // ------------------------------------------------------------------

    /**
     * 检查更新（含是否有新版本标记；被忽略的版本不算可升级）
     * @param bool $respectIgnore 是否遵守「暂时忽略」设置（执行升级时传 false）
     * @return array
     */
    public static function check(bool $respectIgnore = true): array
    {
        $settings = self::settings();
        $manifest = self::manifest($settings);
        $current  = self::currentVersion();
        $latest   = (string) ($manifest['version'] ?? '');

        $hasUpdate = !empty($manifest['package']) && version_compare($latest, $current, '>');
        $forced    = !empty($manifest['forced']);
        $ignored   = self::ignoredVersion();
        // 仅当云端最新版本不高于被忽略版本时静默；出现更高版本重新提醒，强制更新不受忽略影响
        $isIgnored = $hasUpdate && $ignored !== '' && version_compare($latest, $ignored, '<=');

        $manifest['current_version'] = $current;
        $manifest['latest_version']  = $latest;
        $manifest['endpoint']        = $settings['endpoint'];
        $manifest['has_update']      = $hasUpdate && (!($isIgnored && $respectIgnore) || $forced);
        $manifest['ignored']         = $isIgnored;
        $manifest['ignored_version'] = $ignored;

        self::remember($manifest);

        return $manifest;
    }

    /**
     * 请求云端 manifest（HMAC 站点鉴权）
     * @param array $settings
     * @return array
     */
    protected static function manifest(array $settings): array
    {
        if ($settings['site_id'] === '' || $settings['site_secret'] === '') {
            throw new ApiException(1, '请先完成站点绑定：填写站点标识与站点密钥（云服务控制台登记后下发）');
        }

        $path  = '/api/v1/core/manifest';
        $query = http_build_query([
            'product' => $settings['product'],
            'version' => self::currentVersion(),
            'channel' => $settings['channel'],
            'php'     => PHP_VERSION,
        ]);
        $url = $settings['endpoint'] . $path . '?' . $query;

        [$status, $body] = self::httpGet($url, 30, self::authHeaders('GET', $path, '', $settings));
        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            throw new ApiException(1, '云服务响应异常（HTTP ' . $status . '）');
        }
        if ((int) ($payload['code'] ?? -1) !== 0) {
            throw new ApiException((int) ($payload['code'] ?? 1), (string) ($payload['msg'] ?? '检查更新失败'));
        }
        return (array) ($payload['data'] ?? []);
    }

    // ------------------------------------------------------------------
    // 升级主流程
    // ------------------------------------------------------------------

    /**
     * 执行升级（下载、校验、备份、替换、迁移；任一步失败自动回滚）
     * @return array{from:string,to:string,files:int,backup:string,steps:array<string>,time:string}
     */
    public static function upgrade(): array
    {
        $settings = self::settings();
        if (!$settings['enable']) {
            throw new ApiException(1, '系统升级未启用');
        }

        $manifest = self::check(false);
        if (empty($manifest['has_update'])) {
            throw new ApiException(1, '当前已是最新版本（' . $manifest['current_version'] . '）');
        }

        $version = (string) $manifest['version'];
        $package = (array) ($manifest['package'] ?? []);
        self::preflight($manifest);

        $steps = [];
        $zip   = self::download($package, $version, $settings);
        $steps[] = '安装包下载完成（' . BackupService::formatSize((int) filesize($zip)) . '）';

        // 完整性：sha256
        $expect = strtolower(trim((string) ($package['sha256'] ?? '')));
        $actual = (string) hash_file('sha256', $zip);
        if ($expect === '' || !hash_equals($expect, $actual)) {
            @unlink($zip);
            throw new ApiException(1, '安装包完整性校验失败（sha256 不一致）');
        }
        $steps[] = 'sha256 完整性校验通过';

        // 真实性：Ed25519 优先，降级 HMAC
        $mode = self::verifySignature($actual, $package, $settings);
        $steps[] = $mode === 'ed25519' ? 'Ed25519 签名校验通过' : 'HMAC 签名校验通过';

        // 解压 → 清单
        $dir   = self::extract($zip, $version);
        $files = self::collect($dir);
        if ($files === []) {
            self::removeTree($dir);
            @unlink($zip);
            throw new ApiException(1, '安装包内容为空');
        }
        $steps[] = '安装包解压完成：' . count($files) . ' 个文件';

        // 备份 → 替换
        [$backupDir] = self::backup($files, $version);
        $backupRel   = self::rel($backupDir);
        $steps[]     = '已备份原文件到 ' . $backupRel;

        try {
            self::replaceFiles($dir, $files);
            $steps[] = '程序文件已替换';

            $migration = self::runMigrations($dir, $manifest);
            if ($migration !== '') {
                $steps[] = '数据库迁移：' . $migration;
            }

            self::clearRuntime();
            $steps[] = '运行时缓存已清理';
        } catch (\Throwable $e) {
            self::restore($backupDir);
            $result = [
                'from'    => $manifest['current_version'],
                'to'      => $version,
                'files'   => count($files),
                'backup'  => $backupRel,
                'steps'   => $steps,
                'time'    => date('Y-m-d H:i:s'),
                'status'  => 'failed',
                'message' => $e->getMessage(),
            ];
            self::log($result);
            self::removeTree($dir);
            @unlink($zip);
            throw new ApiException(1, '升级失败，已自动回滚：' . $e->getMessage());
        }

        self::removeTree($dir);
        @unlink($zip);
        self::pruneBackups();
        self::forgetCheck();

        $result = [
            'from'   => (string) $manifest['current_version'],
            'to'     => $version,
            'files'  => count($files),
            'backup' => $backupRel,
            'steps'  => $steps,
            'time'   => date('Y-m-d H:i:s'),
            'status' => 'ok',
        ];
        self::log($result);

        return $result;
    }

    /**
     * 升级前预检
     * @param array $manifest
     * @return void
     */
    protected static function preflight(array $manifest): void
    {
        $minPhp = trim((string) ($manifest['min_php'] ?? ''));
        if ($minPhp !== '' && version_compare(PHP_VERSION, $minPhp, '<')) {
            throw new ApiException(1, '当前 PHP ' . PHP_VERSION . ' 低于最低要求 ' . $minPhp);
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new ApiException(1, '缺少 zip 扩展，无法解压安装包');
        }
        foreach ([root_path(), runtime_path()] as $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                throw new ApiException(1, '目录不可写：' . $dir);
            }
        }
    }

    // ------------------------------------------------------------------
    // 下载与校验
    // ------------------------------------------------------------------

    /**
     * 下载安装包到 runtime/update/download
     * @param array  $package
     * @param string $version
     * @param array  $settings
     * @return string 本地 zip 绝对路径
     */
    protected static function download(array $package, string $version, array $settings): string
    {
        $url = trim((string) ($package['url'] ?? ''));
        if ($url === '') {
            throw new ApiException(1, '发布清单缺少安装包地址');
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = $settings['endpoint'] . '/' . ltrim($url, '/');
        }

        $dir = runtime_path() . 'update' . DIRECTORY_SEPARATOR . 'download';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new ApiException(1, '无法创建下载目录：' . $dir);
        }
        $file = $dir . DIRECTORY_SEPARATOR . 'update_' . $version . '.zip';
        @unlink($file);

        $fp = @fopen($file, 'wb');
        if ($fp === false) {
            throw new ApiException(1, '无法写入下载文件：' . $file);
        }
        $cfg = (array) config('freeadmin.upgrade', []);
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => (int) ($cfg['connect_timeout'] ?? 10),
            CURLOPT_TIMEOUT        => (int) ($cfg['timeout'] ?? 120),
            CURLOPT_SSL_VERIFYPEER => Endpoint::verifySsl(),
            CURLOPT_SSL_VERIFYHOST => Endpoint::verifySsl() ? 2 : 0,
            CURLOPT_USERAGENT      => 'FreeAdmin-Upgrade/1.0',
        ]);
        $ok     = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if (!$ok || $status >= 400 || !is_file($file) || (int) filesize($file) === 0) {
            @unlink($file);
            throw new ApiException(1, '下载安装包失败：' . ($error !== '' ? $error : 'HTTP ' . $status));
        }
        return $file;
    }

    /**
     * 发布物验签（Ed25519 优先，降级 HMAC；签名对象为 sha256 小写 hex）
     * @param string $sha256  文件实际 sha256
     * @param array  $package manifest.package
     * @param array  $settings
     * @return string ed25519 / hmac
     */
    protected static function verifySignature(string $sha256, array $package, array $settings): string
    {
        $signature = trim((string) ($package['signature'] ?? ''));
        $hmac      = strtolower(trim((string) ($package['hmac'] ?? '')));

        if ($signature !== '' && $settings['public_key'] !== '' && function_exists('sodium_crypto_sign_verify_detached')) {
            $sig = base64_decode($signature, true);
            $pub = base64_decode($settings['public_key'], true);
            $ok  = is_string($sig) && is_string($pub)
                && strlen($pub) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && sodium_crypto_sign_verify_detached($sig, $sha256, $pub);
            if (!$ok) {
                throw new ApiException(1, '发布包 Ed25519 签名校验失败');
            }
            return 'ed25519';
        }

        if ($hmac !== '') {
            if ($settings['hmac_secret'] === '') {
                throw new ApiException(1, '未配置 HMAC 验签密钥，无法校验安装包真实性');
            }
            $expect = hash_hmac('sha256', $sha256, $settings['hmac_secret']);
            if (!hash_equals($expect, $hmac)) {
                throw new ApiException(1, '发布包签名校验失败（HMAC 不一致）');
            }
            return 'hmac';
        }

        throw new ApiException(1, '发布包缺少签名信息，已拒绝升级');
    }

    // ------------------------------------------------------------------
    // 解压 / 备份 / 替换 / 迁移
    // ------------------------------------------------------------------

    /**
     * 安全解压到 runtime/update/extract_*
     * @param string $zipPath
     * @param string $version
     * @return string 解压目录
     */
    protected static function extract(string $zipPath, string $version): string
    {
        $dir = runtime_path() . 'update' . DIRECTORY_SEPARATOR . 'extract_' . $version . '_' . date('YmdHis');
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new ApiException(1, '无法创建解压目录：' . $dir);
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            self::removeTree($dir);
            throw new ApiException(1, '安装包无法打开（zip 格式错误）');
        }

        $count = 0;
        $error = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $rel = ltrim($name, '/');
            if ($rel === '' || str_contains($rel, '..') || preg_match('#^[A-Za-z]:#', $rel)) {
                $error = '安装包含非法路径：' . $name;
                break;
            }
            if (self::isProtected($rel)) {
                $error = '安装包包含受保护路径：' . $name;
                break;
            }
            $content = $zip->getFromIndex($i);
            if ($content === false) {
                $error = '读取安装包条目失败：' . $name;
                break;
            }
            $target = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $parent = dirname($target);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                $error = '创建目录失败：' . $rel;
                break;
            }
            if (@file_put_contents($target, $content) === false) {
                $error = '写入文件失败：' . $rel;
                break;
            }
            $count++;
        }
        $zip->close();

        if ($error !== '') {
            self::removeTree($dir);
            throw new ApiException(1, $error);
        }
        if ($count === 0) {
            self::removeTree($dir);
            throw new ApiException(1, '安装包内容为空');
        }
        return $dir;
    }

    /**
     * 是否为受保护路径（不允许被发布包覆盖）
     * @param string $rel
     * @return bool
     */
    protected static function isProtected(string $rel): bool
    {
        $rel = strtolower(str_replace('\\', '/', $rel));
        foreach (self::PROTECTED as $path) {
            if ($rel === $path || str_starts_with($rel, $path . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * 递归收集解压目录内的文件清单（相对路径，/ 分隔）
     * @param string $dir
     * @return array<string>
     */
    protected static function collect(string $dir): array
    {
        $files = [];
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($items as $item) {
            if ($item->isFile()) {
                $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($dir) + 1));
            }
        }
        sort($files);
        return $files;
    }

    /**
     * 备份将被覆盖的原文件（记录原本是否存在）
     * @param array  $files
     * @param string $version
     * @return array{0:string}
     */
    protected static function backup(array $files, string $version): array
    {
        $dir = runtime_path() . 'backup' . DIRECTORY_SEPARATOR . 'update_' . date('Ymd_His') . '_v' . $version;
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new ApiException(1, '无法创建备份目录：' . $dir);
        }

        $root = root_path();
        $list = [];
        foreach ($files as $rel) {
            $src    = $root . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $exists = is_file($src);
            $list[] = ['path' => $rel, 'exists' => $exists ? 1 : 0];
            if ($exists) {
                $dst    = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $parent = dirname($dst);
                if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                    throw new ApiException(1, '创建备份目录失败：' . $rel);
                }
                if (!@copy($src, $dst)) {
                    throw new ApiException(1, '备份文件失败：' . $rel);
                }
            }
        }

        $manifest = [
            'version' => $version,
            'time'    => time(),
            'from'    => self::currentVersion(),
            'files'   => $list,
        ];
        if (@file_put_contents($dir . DIRECTORY_SEPARATOR . 'backup.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            throw new ApiException(1, '写入备份清单失败');
        }
        return [$dir];
    }

    /**
     * 覆盖写入项目根目录
     * @param string $dir
     * @param array  $files
     * @return void
     */
    protected static function replaceFiles(string $dir, array $files): void
    {
        $root = root_path();
        foreach ($files as $rel) {
            $src    = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $dst    = $root . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $parent = dirname($dst);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new ApiException(1, '创建目录失败：' . dirname($rel));
            }
            if (!@copy($src, $dst)) {
                throw new ApiException(1, '写入文件失败：' . $rel);
            }
        }
    }

    /**
     * 执行数据库迁移（发布包带 database/migrations 或 manifest 声明迁移时触发）
     * @param string $extractDir
     * @param array  $manifest
     * @return string 摘要（未执行返回空串）
     */
    protected static function runMigrations(string $extractDir, array $manifest): string
    {
        $declared = (array) ($manifest['migrations'] ?? []);
        $hasDir   = is_dir($extractDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations');
        if ($declared === [] && !$hasDir) {
            return '';
        }

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(root_path() . 'think') . ' migrate:run 2>&1';
        $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptor, $pipes, root_path());
        if (!is_resource($proc)) {
            throw new ApiException(1, '无法启动数据库迁移进程');
        }
        $out = trim((string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            throw new ApiException(1, '数据库迁移失败：' . mb_substr($out, -400));
        }
        return '完成';
    }

    /**
     * 清理运行时缓存（runtime/cache、runtime/temp）
     * @return void
     */
    protected static function clearRuntime(): void
    {
        foreach (['cache', 'temp'] as $sub) {
            $dir = runtime_path() . $sub;
            if (!is_dir($dir)) {
                continue;
            }
            foreach ((array) scandir($dir) as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . DIRECTORY_SEPARATOR . $item;
                is_dir($path) ? self::removeTree($path) : @unlink($path);
            }
        }
    }

    // ------------------------------------------------------------------
    // 备份与回滚
    // ------------------------------------------------------------------

    /**
     * 备份列表（按时间倒序）
     * @return array<int,array{dir:string,version:string,from:string,time:string,files:int}>
     */
    public static function backups(): array
    {
        $base = runtime_path() . 'backup';
        $list = [];
        foreach ((array) glob($base . DIRECTORY_SEPARATOR . 'update_*', GLOB_ONLYDIR) as $dir) {
            $file = $dir . DIRECTORY_SEPARATOR . 'backup.json';
            if (!is_file($file)) {
                continue;
            }
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $list[] = [
                'dir'     => basename((string) $dir),
                'version' => (string) ($data['version'] ?? ''),
                'from'    => (string) ($data['from'] ?? ''),
                'time'    => (int) ($data['time'] ?? 0) > 0 ? date('Y-m-d H:i:s', (int) $data['time']) : '',
                'files'   => count((array) ($data['files'] ?? [])),
            ];
        }
        usort($list, static fn(array $a, array $b): int => strcmp($b['dir'], $a['dir']));
        return array_slice($list, 0, 10);
    }

    /**
     * 回滚最近一次升级（按备份清单恢复）
     * @return array{dir:string,version:string,files:int}
     */
    public static function rollbackLatest(): array
    {
        $list = self::backups();
        if ($list === []) {
            throw new ApiException(1, '没有可用的升级备份');
        }
        $latest = $list[0];
        $dir    = runtime_path() . 'backup' . DIRECTORY_SEPARATOR . $latest['dir'];
        $count  = self::restore($dir);
        self::clearRuntime();
        self::forgetCheck();

        self::log([
            'status'  => 'rollback',
            'dir'     => $latest['dir'],
            'version' => $latest['version'],
            'files'   => $count,
            'time'    => date('Y-m-d H:i:s'),
        ]);

        return ['dir' => $latest['dir'], 'version' => $latest['version'], 'files' => $count];
    }

    /**
     * 从备份目录恢复文件
     * @param string $backupDir
     * @return int 恢复/删除的文件数
     */
    protected static function restore(string $backupDir): int
    {
        $file = $backupDir . DIRECTORY_SEPARATOR . 'backup.json';
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data)) {
            throw new ApiException(1, '备份清单缺失或损坏：' . $backupDir);
        }

        $root  = root_path();
        $count = 0;
        foreach ((array) ($data['files'] ?? []) as $item) {
            $rel = (string) ($item['path'] ?? '');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $dst = $root . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if ((int) ($item['exists'] ?? 0) === 1) {
                $src = $backupDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($src)) {
                    $parent = dirname($dst);
                    if (!is_dir($parent)) {
                        @mkdir($parent, 0755, true);
                    }
                    if (@copy($src, $dst)) {
                        $count++;
                    }
                }
            } elseif (is_file($dst)) {
                if (@unlink($dst)) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * 清理超量备份（保留 keep_backups 个）
     * @return void
     */
    protected static function pruneBackups(): void
    {
        $keep  = max(1, (int) config('freeadmin.upgrade.keep_backups', 5));
        $dirs  = glob(runtime_path() . 'backup' . DIRECTORY_SEPARATOR . 'update_*', GLOB_ONLYDIR);
        $dirs  = is_array($dirs) ? $dirs : [];
        usort($dirs, static fn(string $a, string $b): int => strcmp($b, $a));
        foreach (array_slice($dirs, $keep) as $dir) {
            self::removeTree($dir);
        }
    }

    // ------------------------------------------------------------------
    // 日志
    // ------------------------------------------------------------------

    /**
     * 最近一次检测结果（控制台展示，不请求云服务）
     * @return array|null
     */
    public static function lastCheck(): ?array
    {
        $file = runtime_path() . 'update' . DIRECTORY_SEPARATOR . 'last_check.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data)) {
            return null;
        }
        $latest = trim((string) ($data['latest_version'] ?? ''));
        if ($latest === '') {
            return null;
        }

        $checkedAt = (int) ($data['checked_at'] ?? 0);
        $forced    = !empty($data['forced']);
        $ignored   = self::ignoredVersion();
        $hasUpdate = !empty($data['has_package']) && version_compare($latest, self::currentVersion(), '>');
        $isIgnored = $hasUpdate && !$forced && $ignored !== '' && version_compare($latest, $ignored, '<=');

        return [
            'checked_at'     => $checkedAt,
            'checked_text'   => $checkedAt > 0 ? date('Y-m-d H:i', $checkedAt) : '',
            'latest_version' => $latest,
            'changelog'      => array_values(array_map('strval', (array) ($data['changelog'] ?? []))),
            'released_at'    => (string) ($data['released_at'] ?? ''),
            'forced'         => $forced,
            'has_update'     => $hasUpdate && !$isIgnored,
            'ignored'        => $isIgnored,
            'ignored_version' => $ignored,
        ];
    }

    /**
     * 记录最近一次检测结果（供控制台读取，避免每次进入后台请求云服务）
     * @param array $manifest
     * @return void
     */
    protected static function remember(array $manifest): void
    {
        $dir = runtime_path() . 'update';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'last_check.json', json_encode([
            'checked_at'     => time(),
            'latest_version' => (string) ($manifest['version'] ?? ''),
            'has_package'    => !empty($manifest['package']),
            'forced'         => !empty($manifest['forced']),
            'changelog'      => array_slice((array) ($manifest['changelog'] ?? []), 0, 50),
            'released_at'    => (string) ($manifest['released_at'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /**
     * 清除最近检测结果（升级或回滚后需重新检测）
     * @return void
     */
    protected static function forgetCheck(): void
    {
        @unlink(runtime_path() . 'update' . DIRECTORY_SEPARATOR . 'last_check.json');
    }

    /**
     * 最近一次升级日志
     * @return array|null
     */
    public static function lastLog(): ?array
    {
        $file = runtime_path() . 'update' . DIRECTORY_SEPARATOR . 'upgrade.log';
        if (!is_file($file)) {
            return null;
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || $lines === []) {
            return null;
        }
        $data = json_decode((string) end($lines), true);
        return is_array($data) ? $data : null;
    }

    /**
     * 追加升级日志（JSON 行）
     * @param array $entry
     * @return void
     */
    protected static function log(array $entry): void
    {
        $dir = runtime_path() . 'update';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $dir . DIRECTORY_SEPARATOR . 'upgrade.log',
            json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL,
            FILE_APPEND
        );
    }

    // ------------------------------------------------------------------
    // HTTP 与工具
    // ------------------------------------------------------------------

    /**
     * 站点鉴权头（HMAC-SHA256，待签串：METHOD
PATH
TS
NONCE
md5(BODY)）
     * @param string $method
     * @param string $path
     * @param string $body
     * @param array  $settings
     * @return array<string>
     */
    protected static function authHeaders(string $method, string $path, string $body, array $settings): array
    {
        $timestamp = time();
        $nonce     = bin2hex(random_bytes(16));
        $canonical = strtoupper($method) . "\n" . $path . "\n" . $timestamp . "\n" . $nonce . "\n"
            . ($body === '' ? '' : md5($body));
        $sign = hash_hmac('sha256', $canonical, $settings['site_secret']);

        return [
            'X-Site-Id: ' . $settings['site_id'],
            'X-Product: ' . $settings['product'],
            'X-Version: ' . self::currentVersion(),
            'X-Timestamp: ' . $timestamp,
            'X-Nonce: ' . $nonce,
            'X-Sign: ' . $sign,
        ];
    }

    /**
     * GET 请求
     * @param string $url
     * @param int    $timeout
     * @param array  $headers
     * @return array{0:int,1:string}
     */
    protected static function httpGet(string $url, int $timeout, array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => Endpoint::verifySsl(),
            CURLOPT_SSL_VERIFYHOST => Endpoint::verifySsl() ? 2 : 0,
            CURLOPT_USERAGENT      => 'FreeAdmin-Upgrade/1.0',
        ]);
        $body   = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new ApiException(1, '请求云服务失败：' . $error);
        }
        return [$status, (string) $body];
    }

    /**
     * 绝对路径 → 相对项目根路径（/ 分隔，用于页面展示）
     * @param string $path
     * @return string
     */
    protected static function rel(string $path): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', str_replace(root_path(), '', $path));
    }

    /**
     * 递归删除目录
     * @param string $dir
     * @return void
     */
    protected static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach ((array) scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? self::removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
