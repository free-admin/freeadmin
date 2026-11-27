<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 安装服务：环境检测 / 配置写入 / 一键安装 / 安装状态识别
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use think\facade\Console;
use think\facade\Db;

/**
 * 系统安装服务
 * 命令行 freeadmin:install 与在线安装向导（app/install）共用同一套逻辑，避免两套实现。
 * 职责：
 * 1) 运行环境检测：PHP 版本、必需/建议扩展、目录可写、php.ini 关键项、MySQL 版本
 * 2) 数据库连通性检测，必要时自动建库
 * 3) .env 读写：仅更新提交的键，保留既有配置；缺失的安全密钥自动生成
 * 4) 执行数据表迁移 + 初始化数据 + 超级管理员 + 权限节点扫描
 * 5) 安装状态标记（runtime/install.lock），供 InstallCheck 中间件决定是否跳转安装页
 */
class InstallService
{
    /** PHP 最低版本 */
    public const MIN_PHP = '8.2.0';

    /** MySQL 最低版本（可用 config('freeadmin.install.min_mysql') 覆盖） */
    public const MIN_MYSQL = '8.0';

    /** 必需扩展（缺失则禁止安装） */
    public const REQUIRED_EXT = ['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'json', 'fileinfo', 'gd'];

    /** 建议扩展（缺失仅提示） */
    public const SUGGEST_EXT = [
        'curl'   => '接口在线调试、远程抓取依赖',
        'zip'    => '打包导出、上传压缩包依赖',
        'bcmath' => '高精度金额计算依赖',
    ];

    /** 全部系统表（不含前缀，用于安装结果校验） */
    public const SYSTEM_TABLES = [
        'admin', 'role', 'admin_role', 'auth_node', 'role_node', 'menu', 'admin_pref',
        'config_group', 'config', 'dict_type', 'dict_item', 'log', 'login_log',
        'trash', 'upload', 'api_token', 'api_log',
        'dept', 'region', 'message', 'sms_log', 'mail_log',
        'crontab', 'crontab_log', 'sensitive_word', 'backup',
    ];

    /** 初始化数据文件顺序（存在父子依赖，不可随意调整） */
    protected const SEED_ORDER = ['config_group', 'config', 'role', 'dict_type', 'region', 'menu'];

    /** 各表幂等判重字段 */
    protected const SEED_UNIQUE = [
        'config_group' => 'code',
        'config'       => 'code',
        'role'         => 'name',
        'dict_type'    => 'code',
        'region'       => 'code',
    ];

    /** 演示数据标识（with_demo=0 时跳过） */
    protected const DEMO_CODES = ['demo_switch', 'demo_select', 'demo_flag'];

    /** 检测分组 → config('freeadmin.install.check') 开关键 */
    protected const CHECK_GROUP = [
        'PHP 环境'  => 'php',
        'PHP 扩展'  => 'extension',
        '目录权限'  => 'directory',
        '运行参数'  => 'ini',
        '数据库'    => 'database',
    ];

    /** 未安装状态缓存时长（秒），避免数据库不可用时每次请求都重试连接 */
    protected const PROBE_TTL = 30;

    // ==================================================================
    // 安装入口地址
    // ==================================================================

    /**
     * 站点根前缀（兼容子目录部署）
     * 不直接使用 think\Request::root()：它依赖 SCRIPT_NAME/SCRIPT_FILENAME 推断，
     * 部分 Nginx/FastCGI 配置下会把安装路径本身（如 /install）误判为入口目录，
     * 导致向导接口变成 /install/install/dbtest 而 404。
     * @param \think\Request|null $request
     * @return string 根部署返回 ''，子目录部署返回形如 '/sub'
     */
    public static function sitePrefix($request = null): string
    {
        $request = $request ?: request();
        $path    = '/' . trim((string) config('freeadmin.install.url', '/install'), '/');

        // 优先用 REQUEST_URI 反推：当前请求就是安装入口（或子目录下的安装入口）时最可靠
        $uri = (string) parse_url((string) $request->server('REQUEST_URI', ''), PHP_URL_PATH);
        $uri = rtrim(str_replace('\\', '/', $uri), '/');
        if ($uri !== '') {
            if ($uri === $path) {
                return '';
            }
            if (str_ends_with($uri, $path)) {
                return substr($uri, 0, -strlen($path));
            }
        }

        // 回退 root()；若其已带上安装路径本身（异常推断）则去掉，避免叠加
        $root = rtrim(str_replace('\\', '/', (string) $request->root()), '/');
        if ($root === $path) {
            return '';
        }
        if ($root !== '' && str_ends_with($root, $path)) {
            return substr($root, 0, -strlen($path));
        }

        return $root;
    }

    /**
     * 安装向导入口地址（相对站点根，兼容子目录部署）
     * @param \think\Request|null $request
     * @return string 形如 '/install' 或 '/sub/install'
     */
    public static function installUrl($request = null): string
    {
        return self::sitePrefix($request) . '/' . trim((string) config('freeadmin.install.url', '/install'), '/');
    }

    // ==================================================================
    // 安装状态
    // ==================================================================

    /**
     * 安装状态文件目录
     * 必须固定为项目 runtime 根：多应用模式下 think-multi-app 会把 runtime_path()
     * 切换成 runtime/{应用名}/，若直接使用 runtime_path() 会导致
     * 中间件（未解析应用）与控制器（已解析应用）判定不一致。
     * @return string
     */
    protected static function stateDir(): string
    {
        return rtrim((string) app()->getRootPath(), '/\\') . DIRECTORY_SEPARATOR
            . trim((string) config('freeadmin.install.state_dir', 'runtime'), '/\\');
    }

    /**
     * 状态文件绝对路径
     * @param string $name
     * @return string
     */
    protected static function stateFile(string $name): string
    {
        return self::stateDir() . DIRECTORY_SEPARATOR . ltrim($name, '/\\');
    }

    /**
     * 安装锁文件路径
     * @return string
     */
    public static function lockFile(): string
    {
        return self::stateFile(basename((string) config('freeadmin.install.lock_file', 'install.lock')));
    }

    /**
     * 探测结果缓存文件（仅缓存“未安装”，用于挡住数据库不可用时的重复连接）
     * @return string
     */
    protected static function probeFile(): string
    {
        return self::stateFile('install.probe');
    }

    /**
     * 系统是否已安装
     * 判定顺序：安装锁文件 → 数据库探测（探测成功自动补写安装锁）
     * @return bool
     */
    public static function installed(): bool
    {
        if (is_file(self::lockFile())) {
            return true;
        }

        // 无 .env 时谈不上安装
        if (!is_file(self::envFile())) {
            return false;
        }

        $cached = self::readProbe();
        if ($cached !== null) {
            return false;
        }

        if (self::probe()) {
            self::markInstalled(['source' => 'probe']);
            return true;
        }

        self::writeProbe();
        return false;
    }

    /**
     * 安装状态明细（安装页与后台展示用）
     * @return array{installed:bool,locked:bool,installed_at:string,version:string,db:string,admin:string}
     */
    public static function installInfo(): array
    {
        $lock = self::readLock();

        return [
            'installed'    => self::installed(),
            'locked'       => is_file(self::lockFile()),
            'installed_at' => isset($lock['installed_at']) ? date('Y-m-d H:i:s', (int) $lock['installed_at']) : '',
            'version'      => (string) ($lock['version'] ?? config('freeadmin.version')),
            'db'           => (string) ($lock['db'] ?? ''),
            'admin'        => (string) ($lock['admin'] ?? ''),
        ];
    }

    /**
     * 写入安装锁
     * @param array $extra
     * @return void
     */
    public static function markInstalled(array $extra = []): void
    {
        $dir = dirname(self::lockFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents(self::lockFile(), json_encode([
            'installed_at' => time(),
            'version'      => (string) config('freeadmin.version'),
            'framework'    => \think\facade\App::version(),
            'php'          => PHP_VERSION,
        ] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @unlink(self::probeFile());
    }

    /**
     * 删除安装锁（重新安装入口）
     * @return void
     */
    public static function clearLock(): void
    {
        @unlink(self::lockFile());
        @unlink(self::probeFile());
    }

    /**
     * 读取安装锁内容
     * @return array
     */
    protected static function readLock(): array
    {
        if (!is_file(self::lockFile())) {
            return [];
        }
        return fa_json_decode((string) file_get_contents(self::lockFile()));
    }

    /**
     * 读取未安装缓存，过期或不存在返回 null
     * @return string|null
     */
    protected static function readProbe(): ?string
    {
        if (!is_file(self::probeFile())) {
            return null;
        }
        $data = fa_json_decode((string) file_get_contents(self::probeFile()));
        $time = (int) ($data['time'] ?? 0);

        return ($time > 0 && time() - $time < self::PROBE_TTL) ? 'no' : null;
    }

    /**
     * 记录未安装探测时间
     * @return void
     */
    protected static function writeProbe(): void
    {
        @file_put_contents(self::probeFile(), json_encode(['time' => time()]));
    }

    /**
     * 数据库探测：系统表存在且有超级管理员即视为已安装
     * 使用原生 PDO（不经过框架连接池），失败不抛异常
     * @return bool
     */
    protected static function probe(): bool
    {
        try {
            $db   = self::normalizeDb([]);
            $pdo  = self::pdo($db, true);
            $find = $pdo->query('select count(*) from ' . self::quoteId($db['database']) . '.' . self::quoteId($db['prefix'] . 'admin') . ' where is_super = 1');

            return (int) $find->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ==================================================================
    // 环境检测
    // ==================================================================

    /**
     * 运行环境检测
     * @param array $db 数据库参数，传入时同时检测数据库
     * @return array{pass:bool,items:array<int,array>,failures:array<int,string>,summary:array}
     */
    public static function checkEnvironment(array $db = []): array
    {
        $items = array_merge(
            self::phpItems(),
            self::extItems(),
            self::dirItems(),
            self::iniItems()
        );

        if ($db !== []) {
            $items = array_merge($items, self::dbItems($db));
        }

        // 按配置开关剔除不需要的检测分组
        $items = self::filterItems($items);

        $failures = [];
        foreach ($items as $item) {
            if ($item['level'] === 'required' && !$item['ok']) {
                $failures[] = $item['item'];
            }
        }

        return [
            'pass'     => $failures === [],
            'items'    => $items,
            'failures' => $failures,
            'summary'  => [
                'php'       => PHP_VERSION,
                'os'        => PHP_OS . ' (' . php_uname('r') . ')',
                'sapi'      => php_sapi_name(),
                'framework' => \think\facade\App::version(),
                'layui'     => (string) config('freeadmin.ui.layui', '2.11'),
                'version'   => (string) config('freeadmin.version'),
            ],
        ];
    }

    /**
     * PHP 版本条目
     * @return array
     */
    protected static function phpItems(): array
    {
        return [
            self::row('PHP 环境', 'PHP 版本', '>= ' . self::MIN_PHP, PHP_VERSION, version_compare(PHP_VERSION, self::MIN_PHP, '>='), 'required', '低于最低要求，框架使用了 8.2 语法，无法运行'),
            self::row('PHP 环境', 'ThinkPHP 内核', '^ 8.1', \think\facade\App::version(), version_compare(\think\facade\App::version(), '8.1.0', '>='), 'required', ''),
            self::row('PHP 环境', '时区', 'Asia/Shanghai', (string) date_default_timezone_get(), date_default_timezone_get() !== '', 'suggest', '建议在 .env 的 DEFAULT_TIMEZONE 中指定'),
            self::row('PHP 环境', '字符编码', 'UTF-8', (string) (ini_get('default_charset') ?: 'UTF-8'), strtolower((string) (ini_get('default_charset') ?: 'UTF-8')) === 'utf-8', 'suggest', '非 UTF-8 会出现中文乱码'),
        ];
    }

    /**
     * 扩展条目
     * @return array
     */
    protected static function extItems(): array
    {
        $items = [];
        foreach (self::REQUIRED_EXT as $ext) {
            $loaded = extension_loaded($ext);
            $items[] = self::row('PHP 扩展', '扩展 ' . $ext, '必须启用', $loaded ? '已加载' : '未加载', $loaded, 'required', $loaded ? '' : self::extTip($ext));
        }
        foreach (self::SUGGEST_EXT as $ext => $tip) {
            $loaded = extension_loaded($ext);
            $items[] = self::row('PHP 扩展', '扩展 ' . $ext, '建议启用', $loaded ? '已加载' : '未加载', $loaded, 'suggest', $loaded ? '' : $tip);
        }
        return $items;
    }

    /**
     * 扩展缺失提示
     * @param string $ext
     * @return string
     */
    protected static function extTip(string $ext): string
    {
        $map = [
            'pdo'       => '数据库访问基础扩展',
            'pdo_mysql' => 'PDO 的 MySQL 驱动，缺失将无法连接数据库',
            'openssl'   => 'API 报文 AES-256-CBC 加解密依赖',
            'mbstring'  => '中文长度处理、字符串截断依赖',
            'json'      => '接口统一返回格式依赖',
            'fileinfo'  => '上传文件 MIME 校验依赖',
            'gd'        => '登录验证码生成依赖',
        ];
        return $map[$ext] ?? '';
    }

    /**
     * 目录条目
     * @return array
     */
    protected static function dirItems(): array
    {
        $items  = [];
        // 这里必须用 stateDir()（项目 runtime 根）而不是 runtime_path()：
        // 多应用模式下 runtime_path() 会带上应用名（runtime/install/），检测目标会跑偏
        $writable = [
            [self::stateDir(), 'required', '缓存、会话、日志、模板编译目录，必须可写'],
            [root_path('public') . 'storage', 'required', '上传文件落盘目录，必须可写'],
            [root_path('database') . 'migrations', 'required', '迁移执行需要该目录可写'],
            [root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'js', 'suggest', 'CRUD 生成器输出前端脚本依赖'],
            [root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'css', 'suggest', '自定义样式写入依赖'],
        ];

        foreach ($writable as [$dir, $level, $tip]) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $ok = is_dir($dir) && is_writable($dir);
            $items[] = self::row('目录权限', '可写 ' . str_replace(root_path(), '', $dir), '必须可写', $ok ? '可写' : (is_dir($dir) ? '不可写' : '不存在'), $ok, $level, $tip);
        }

        // .env 可写（不存在时看根目录）
        $envFile = self::envFile();
        $target  = is_file($envFile) ? $envFile : root_path();
        $ok      = is_file($envFile) ? is_writable($envFile) : is_writable($target);
        $items[] = self::row(
            '目录权限',
            '配置文件 .env',
            '可写',
            $ok ? (is_file($envFile) ? '已存在且可写' : '不存在，根目录可自动创建') : '不可写',
            $ok,
            'required',
            '安装需要写入数据库配置与安全密钥'
        );

        return $items;
    }

    /**
     * php.ini 条目
     * @return array
     */
    protected static function iniItems(): array
    {
        $memory = self::returnBytes((string) ini_get('memory_limit'));
        $time   = (int) ini_get('max_execution_time');
        $post   = self::returnBytes((string) ini_get('post_max_size'));
        $upload = self::returnBytes((string) ini_get('upload_max_filesize'));

        return [
            self::row('运行参数', 'memory_limit', '>= 128M', (string) (ini_get('memory_limit') ?: '0'), $memory === 0 || $memory >= 134217728, 'suggest', '内存过小会导致迁移与大批量数据操作失败'),
            self::row('运行参数', 'max_execution_time', '>= 60 或 0（不限）', (string) $time, $time === 0 || $time >= 60, 'suggest', '安装过程会自动放开超时限制'),
            self::row('运行参数', 'file_uploads', '开启', (string) (ini_get('file_uploads') ? 'On' : 'Off'), (bool) ini_get('file_uploads'), 'required', '关闭后后台上传功能不可用'),
            self::row('运行参数', 'upload_max_filesize', '>= 2M', self::hintSize($upload), $upload >= 2097152, 'suggest', '影响单文件上传上限'),
            self::row('运行参数', 'post_max_size', '>= upload_max_filesize', self::hintSize($post), $post === 0 || $post >= $upload, 'suggest', '小于 upload_max_filesize 会导致大文件提交失败'),
            self::row('运行参数', 'session.auto_start', '关闭', (string) (ini_get('session.auto_start') ? 'On' : 'Off'), !ini_get('session.auto_start'), 'suggest', '开启会与框架会话管理冲突'),
        ];
    }

    /**
     * 数据库检测条目
     * @param array $db
     * @return array
     */
    protected static function dbItems(array $db): array
    {
        $db  = self::normalizeDb($db);
        try {
            $pdo  = self::pdo($db, false);
            $conn = ['ok' => true, 'version' => (string) $pdo->query('select version()')->fetchColumn(), 'error' => '', 'pdo' => $pdo];
        } catch (\Throwable $e) {
            return [
                self::row('数据库', '数据库连接', '可连接', '连接失败', false, 'required', $e->getMessage()),
            ];
        }

        $exists = false;
        $create = false;
        $tables = 0;
        try {
            $stmt   = $conn['pdo']->query('select count(*) from information_schema.schemata where schema_name = ' . $conn['pdo']->quote($db['database']));
            $exists = (int) $stmt->fetchColumn() > 0;
            if ($exists) {
                $stmt   = $conn['pdo']->query('select count(*) from information_schema.tables where table_schema = ' . $conn['pdo']->quote($db['database']));
                $tables = (int) $stmt->fetchColumn();
            } else {
                $create = self::canCreateDatabase($conn['pdo']);
            }
        } catch (\Throwable $e) {
            $create = false;
        }

        $mysqlNeed = self::minMysql();
        $mysqlOk   = version_compare(strtolower((string) preg_replace('/[^\d.].*$/', '', $conn['version'])), $mysqlNeed, '>=');
        $mysqlTip  = self::mysqlStrict()
            ? '必过项：低于 ' . $mysqlNeed . ' 将终止安装'
            : '兼容模式（install.mysql_strict=false）：仅警告，不阻止安装；JSON/窗口函数/utf8mb4_0900 等特性可能不可用';

        $collation = self::utf8mb4Charset($conn['pdo']);

        return [
            self::row('数据库', sprintf('数据库连接 %s:%s', $db['hostname'], $db['hostport']), '可连接', '连接成功', true, 'required', ''),
            self::row('数据库', 'MySQL 版本', '>= ' . $mysqlNeed, $conn['version'], $mysqlOk, self::mysqlStrict() ? 'required' : 'suggest', $mysqlTip),
            self::row('数据库', '数据库 ' . $db['database'], '存在或可自动创建', $exists ? '已存在（' . $tables . ' 张表）' : ($create ? '不存在，当前账号可自动创建' : '不存在，且当前账号无建库权限'), $exists || $create, 'required', $exists ? '' : '请先手动创建库并指定 utf8mb4 字符集'),
            self::row('数据库', '字符集支持 utf8mb4', '支持', $collation !== '' ? $collation : '未检测到 utf8mb4 排序规则', $collation !== '', 'required', '需 utf8mb4_general_ci（MySQL 5.7）或 utf8mb4_0900_ai_ci（MySQL 8.0）'),
            self::row('数据库', '数据表前缀', '字母开头，仅字母数字下划线', $db['prefix'], preg_match('/^[A-Za-z][A-Za-z0-9_]{0,19}$/', (string) $db['prefix']) === 1, 'required', '默认 fa_，安装后不建议修改，请谨慎填写'),
        ];
    }

    /**
     * 按 config('freeadmin.install.check') 过滤检测分组
     * @param array $items
     * @return array
     */
    protected static function filterItems(array $items): array
    {
        $switch = (array) config('freeadmin.install.check', []);
        if ($switch === []) {
            return $items;
        }

        return array_values(array_filter($items, static function (array $item) use ($switch): bool {
            $key = self::CHECK_GROUP[$item['group']] ?? '';
            return $key === '' || (bool) ($switch[$key] ?? true);
        }));
    }

    /**
     * 组装检测条目
     * @param string $group
     * @param string $item
     * @param string $need
     * @param string $now
     * @param bool   $ok
     * @param string $level
     * @param string $tip
     * @return array
     */
    protected static function row(string $group, string $item, string $need, string $now, bool $ok, string $level, string $tip): array
    {
        return [
            'group'  => $group,
            'item'   => $item,
            'need'   => $need,
            'now'    => $now,
            'ok'     => $ok,
            'level'  => $level,
            'tip'    => $tip,
            'result' => $ok ? '通过' : ($level === 'required' ? '未通过' : '建议处理'),
            // 安装页直接作为单元格 class 使用，避免模板里写复杂条件
            'cls'    => $ok ? 'ok' : ($level === 'required' ? 'bad' : 'sug'),
        ];
    }

    /**
     * php.ini 容量转字节
     * @param string $value
     * @return int
     */
    protected static function returnBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1' || $value === '0') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $num  = (int) $value;
        switch ($unit) {
            case 'g':
                $num *= 1024;
                // no break
            case 'm':
                $num *= 1024;
                // no break
            case 'k':
                $num *= 1024;
        }
        return $num;
    }

    /**
     * 字节数回显
     * @param int $bytes
     * @return string
     */
    protected static function hintSize(int $bytes): string
    {
        if ($bytes <= 0) {
            return '不限';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . 'M';
        }
        return round($bytes / 1024, 2) . 'K';
    }

    /**
     * 当前账号是否有建库权限
     * @param \PDO $pdo
     * @return bool
     */
    protected static function canCreateDatabase(\PDO $pdo): bool
    {
        try {
            foreach ($pdo->query('show grants for current_user()') as $row) {
                foreach ($row as $grant) {
                    if (stripos((string) $grant, 'all privileges') !== false || stripos((string) $grant, 'create') !== false) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    /**
     * 服务端可用的 utf8mb4 排序规则
     * MySQL 5.7 没有 information_schema.collations（8.0.3+ 才有），
     * 因此优先用两个版本都支持的 SHOW COLLATION
     * @param \PDO $pdo
     * @return string
     */
    protected static function utf8mb4Charset(\PDO $pdo): string
    {
        $list = [];
        try {
            foreach ($pdo->query("show collation where charset = 'utf8mb4'") as $row) {
                $name = is_array($row) ? (string) ($row['Collation'] ?? $row['collation'] ?? reset($row)) : (string) $row;
                if ($name !== '') {
                    $list[] = $name;
                }
            }
        } catch (\Throwable $e) {
            $list = [];
        }

        if ($list === []) {
            try {
                $stmt = $pdo->query("select collation_name from information_schema.collations where charsetname = 'utf8mb4' limit 1");
                $name = (string) $stmt->fetchColumn();
                if ($name !== '') {
                    $list[] = $name;
                }
            } catch (\Throwable $e) {
                // 两个途径都失败时保持空字符串，由检测项判为未通过
            }
        }

        if ($list === []) {
            return '';
        }
        foreach (['utf8mb4_general_ci', 'utf8mb4_unicode_ci', 'utf8mb4_0900_ai_ci'] as $prefer) {
            if (in_array($prefer, $list, true)) {
                return $prefer;
            }
        }
        return $list[0] . '（共 ' . count($list) . ' 个）';
    }

    // ==================================================================
    // 数据库连接与测试
    // ==================================================================

    /**
     * 归一化数据库参数
     * @param array $db
     * @return array{hostname:string,hostport:string,database:string,username:string,password:string,prefix:string,charset:string}
     */
    public static function normalizeDb(array $db): array
    {
        $conf = (array) config('database.connections.' . config('database.default', 'mysql'));

        return [
            'hostname' => trim((string) ($db['hostname'] ?? ($conf['hostname'] ?? '127.0.0.1'))),
            'hostport' => trim((string) ($db['hostport'] ?? ($conf['hostport'] ?? '3306'))),
            'database' => trim((string) ($db['database'] ?? ($conf['database'] ?? 'freeadmin'))),
            'username' => trim((string) ($db['username'] ?? ($conf['username'] ?? 'root'))),
            'password' => (string) ($db['password'] ?? ($conf['password'] ?? '')),
            'prefix'   => trim((string) ($db['prefix'] ?? ($conf['prefix'] ?? 'fa_'))) ?: 'fa_',
            'charset'  => trim((string) ($db['charset'] ?? ($conf['charset'] ?? 'utf8mb4'))) ?: 'utf8mb4',
        ];
    }

    /**
     * 当前 .env 中的数据库配置（安装页预填）
     * @return array
     */
    public static function existingDbConfig(): array
    {
        return self::normalizeDb([]);
    }

    /**
     * 建立原生 PDO 连接（不加载库名时用于建库与版本检测）
     * @param array $db
     * @param bool  $withDatabase
     * @return \PDO
     */
    protected static function pdo(array $db, bool $withDatabase = true): \PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=%s',
            $db['hostname'],
            $db['hostport'],
            $db['charset'] !== 'utf8mb4' ? 'utf8mb4' : $db['charset']
        );
        if ($withDatabase && $db['database'] !== '') {
            $dsn .= ';dbname=' . $db['database'];
        }

        return new \PDO($dsn, $db['username'], $db['password'], [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT            => 5,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
    }

    /**
     * MySQL 最低要求版本
     * @return string
     */
    public static function minMysql(): string
    {
        return (string) config('freeadmin.install.min_mysql', self::MIN_MYSQL) ?: self::MIN_MYSQL;
    }

    /**
     * MySQL 版本不足是否强制阻断
     * @return bool
     */
    public static function mysqlStrict(): bool
    {
        return (bool) config('freeadmin.install.mysql_strict', true);
    }

    /**
     * 数据库连通性测试（安装页“测试连接”）
     * @param array $db
     * @return array{ok:bool,msg:string,version:string,exists:bool,tables:int,installed:bool}
     */
    public static function testDatabase(array $db): array
    {
        $db     = self::normalizeDb($db);
        $result = ['ok' => false, 'msg' => '', 'warn' => '', 'version' => '', 'exists' => false, 'tables' => 0, 'installed' => false];

        if ($db['hostname'] === '' || $db['database'] === '' || $db['username'] === '') {
            $result['msg'] = '数据库地址、库名、账号均不能为空';
            return $result;
        }
        if (preg_match('/^[a-zA-Z0-9_]*$/', $db['prefix']) !== 1) {
            $result['msg'] = '表前缀仅允许字母、数字与下划线';
            return $result;
        }

        try {
            $pdo     = self::pdo($db, false);
            $version = (string) $pdo->query('select version()')->fetchColumn();
            $clean   = (string) preg_replace('/[^\d.].*$/', '', $version);
            $result  = array_merge($result, ['version' => $version]);

            if (!version_compare($clean, self::minMysql(), '>=')) {
                if (self::mysqlStrict()) {
                    $result['msg'] = 'MySQL 版本需 >= ' . self::minMysql() . '，当前为 ' . $version;
                    return $result;
                }
                $result['warn'] = '当前 MySQL ' . $version . ' 低于要求的 ' . self::minMysql() . '，已按兼容模式继续（部分语法可能不可用）';
            }

            $stmt   = $pdo->query('select count(*) from information_schema.schemata where schema_name = ' . $pdo->quote($db['database']));
            $exists = (int) $stmt->fetchColumn() > 0;
            $result['exists'] = $exists;

            if (!$exists) {
                if (!self::canCreateDatabase($pdo)) {
                    $result['msg'] = '数据库 ' . $db['database'] . ' 不存在，且当前账号没有建库权限，请先手动创建';
                    return $result;
                }
                $result['ok']  = true;
                $result['msg'] = '连接成功，数据库 ' . $db['database'] . ' 不存在，安装时会自动创建';
                return $result;
            }

            $stmt            = $pdo->query('select count(*) from information_schema.tables where table_schema = ' . $pdo->quote($db['database']));
            $result['tables'] = (int) $stmt->fetchColumn();
            $result['ok']      = true;
            $result['msg']     = '连接成功';

            try {
                $find = $pdo->query('select count(*) from ' . self::quoteId($db['database']) . '.' . self::quoteId($db['prefix'] . 'admin') . ' where is_super = 1');
                $result['installed'] = (int) $find->fetchColumn() > 0;
            } catch (\Throwable $e) {
                $result['installed'] = false;
            }
            if ($result['installed']) {
                $result['msg'] = '连接成功，该库中已存在 FreeAdmin 数据，继续安装将复用已有数据';
            }

            return $result;
        } catch (\Throwable $e) {
            $result['msg'] = '数据库连接失败：' . $e->getMessage();
            return $result;
        }
    }

    /**
     * 标识符反引号包裹
     * @param string $name
     * @return string
     */
    protected static function quoteId(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    // ==================================================================
    // 建表方式：数据表迁移 或 SQL 脚本导入
    // ==================================================================

    /** 交付 SQL 脚本中的书写前缀，换前缀导入时由程序改写表名 */
    protected const SQL_PREFIX = 'fa_';

    /** 迁移日志表（不含前缀），SQL 脚本已同步其记录，避免之后 migrate 重复建表 */
    protected const MIGRATE_TABLE = 'migrations';

    /**
     * 允许的建表方式
     * @return array<int,string>
     */
    public static function modes(): array
    {
        $list = (array) config('freeadmin.install.mode_list', ['migrate', 'sql']);

        return $list === [] ? ['migrate', 'sql'] : $list;
    }

    /**
     * 归一化建表方式（非法值回退配置默认，配置缺省回退 migrate）
     * @param string $mode
     * @return string
     */
    public static function modeInput(string $mode): string
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, self::modes(), true)) {
            $default = strtolower((string) config('freeadmin.install.mode', 'migrate'));
            $mode    = in_array($default, self::modes(), true) ? $default : 'migrate';
        }
        return $mode;
    }

    /**
     * SQL 安装脚本绝对路径
     * @return string
     */
    public static function sqlFile(): string
    {
        $dir  = rtrim((string) config('freeadmin.install.sql_dir', 'database/sql'), '/\\');
        $file = basename((string) config('freeadmin.install.sql_file', 'freeadmin.sql'));

        return root_path() . $dir . DIRECTORY_SEPARATOR . $file;
    }

    /**
     * SQL 安装脚本是否就绪
     * @return array{available:bool,file:string,size:int}
     */
    public static function sqlState(): array
    {
        $file = self::sqlFile();
        $ok   = is_file($file) && is_readable($file);

        return ['available' => $ok, 'file' => $file, 'size' => $ok ? (int) filesize($file) : 0];
    }

    /**
     * 拆分 SQL 脚本为单条语句
     * 仅适用于本框架交付的脚本：语句以分号结尾、注释以 -- 开头，不含存储过程与自定义分隔符
     * 注意：必须用字节安全的 \r\n|\r|\n 分行，不能用 \R——缺少 u 修饰符时它会按字节匹配，
     * 而 UTF-8 汉字的第二、三字节可能是 0x85（NEL），会把注释行腰斩成两半。
     * @param string $raw
     * @return array<int,string>
     */
    protected static function splitStatements(string $raw): array
    {
        $statements = [];
        $buffer     = '';

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = rtrim($line);
            if ($line === '' || str_starts_with($line, '--') || str_starts_with($line, '#')) {
                continue;
            }
            $buffer .= $line . "\n";
            if (str_ends_with($buffer, ";\n")) {
                $statements[] = trim($buffer);
                $buffer       = '';
            }
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }

    /**
     * 按目标表前缀改写语句中的表名
     * 只重写 CREATE / DROP / INSERT 后的表标识符，不触碰列名与数据内容
     * @param string $statement
     * @param string $prefix
     * @return string
     */
    protected static function rewritePrefix(string $statement, string $prefix): string
    {
        if ($prefix === self::SQL_PREFIX) {
            return $statement;
        }

        return (string) preg_replace_callback(
            '/\b(create\s+table\s+(?:if\s+not\s+exists\s+)?|drop\s+table\s+(?:if\s+exists\s+)?|insert\s+(?:ignore\s+)?into\s+)`([^`]+)`/i',
            static function (array $m) use ($prefix): string {
                $bare = str_starts_with($m[2], self::SQL_PREFIX) ? substr($m[2], strlen(self::SQL_PREFIX)) : $m[2];

                return $m[1] . '`' . $prefix . $bare . '`';
            },
            $statement
        );
    }

    /**
     * 导入 SQL 脚本建表并写入初始化数据
     * @param array    $db
     * @param callable $logger
     * @return int 系统表数量
     */
    public static function importSql(array $db, callable $logger): int
    {
        $db   = self::normalizeDb($db);
        $state = self::sqlState();
        if (!$state['available']) {
            throw new ApiException(500, '未找到 SQL 安装脚本：' . $state['file']);
        }

        $raw = (string) file_get_contents($state['file']);
        $pdo = self::pdo($db, true);

        $count = 0;
        foreach (self::splitStatements($raw) as $statement) {
            $statement = self::rewritePrefix($statement, $db['prefix']);
            try {
                $pdo->exec($statement);
            } catch (\Throwable $e) {
                throw new ApiException(500, 'SQL 脚本执行失败：' . $e->getMessage()
                    . '（语句：' . mb_substr(preg_replace('/\s+/su', ' ', $statement) ?: $statement, 0, 120) . '…）');
            }
            $count++;
        }
        $logger('  已导入 ' . basename($state['file']) . '，执行语句 ' . $count . ' 条');

        $created = self::systemTablesCreated();
        $missing = array_values(array_diff(self::SYSTEM_TABLES, $created));
        if ($missing !== []) {
            throw new ApiException(500, '以下系统表未创建：' . implode(', ', $missing));
        }

        return count(array_intersect(self::SYSTEM_TABLES, $created));
    }

    /**
     * 指定库中的 FreeAdmin 数据表情况（安装页“已检测到旧数据”提示）
     * @param array $db
     * @return array{connected:bool,database:bool,tables:int,system:int,installed:bool,names:array<int,string>,msg:string}
     */
    public static function legacyTables(array $db = []): array
    {
        $db     = self::normalizeDb($db);
        $result = ['connected' => false, 'database' => false, 'tables' => 0, 'system' => 0, 'installed' => false, 'names' => [], 'msg' => ''];

        // 与其他入口保持一致：密码留空表示沿用现有配置
        if ($db['password'] === '') {
            $name = (string) config('database.default', 'mysql');
            $db['password'] = (string) config('database.connections.' . $name . '.password', '');
        }

        try {
            $pdo    = self::pdo($db, false);
            $result['connected'] = true;

            $stmt = $pdo->query('select count(*) from information_schema.schemata where schema_name = ' . $pdo->quote($db['database']));
            if ((int) $stmt->fetchColumn() === 0) {
                return $result;
            }
            $result['database'] = true;
            $result['names']    = self::fetchTables($pdo, $db['database'], $db['prefix']);
            $result['tables']   = count($result['names']);

            $bare = array_map(static fn(string $t): string => substr($t, strlen($db['prefix'])), $result['names']);
            $result['system'] = count(array_intersect(self::SYSTEM_TABLES, $bare));

            if (in_array($db['prefix'] . 'admin', $result['names'], true)) {
                $find = $pdo->query('select count(*) from ' . self::quoteId($db['database']) . '.' . self::quoteId($db['prefix'] . 'admin') . ' where is_super = 1');
                $result['installed'] = (int) $find->fetchColumn() > 0;
            }
        } catch (\Throwable $e) {
            $result['msg'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * 取库中指定前缀的表名
     * @param \PDO   $pdo
     * @param string $database
     * @param string $prefix
     * @return array<int,string>
     */
    protected static function fetchTables(\PDO $pdo, string $database, string $prefix): array
    {
        $stmt = $pdo->prepare('select table_name from information_schema.tables where table_schema = ? and table_name like ? order by table_name');
        $stmt->execute([$database, $prefix . '%']);

        $names = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_NUM) ?: [] as $row) {
            $names[] = (string) $row[0];
        }
        return $names;
    }

    /**
     * 删除 FreeAdmin 自身的数据表
     * 只删“当前前缀 + 系统表白名单”命中的表，库中其他业务表不受影响
     * @param array    $db
     * @param callable $logger
     * @return int 实际删除的表数量
     */
    public static function dropSystemTables(array $db, ?callable $logger = null): int
    {
        $logger ??= static function (string $line): void {
        };
        $db   = self::normalizeDb($db);
        $pdo  = self::pdo($db, true);
        $list = array_merge(self::SYSTEM_TABLES, [self::MIGRATE_TABLE]);

        // 只删库中真实存在且在名单内的表，计数也只统计实际删除项
        $present = array_map('strtolower', self::fetchTables($pdo, $db['database'], $db['prefix']));

        $deleted = 0;
        foreach ($list as $bare) {
            $table = strtolower($db['prefix'] . $bare);
            if (!in_array($table, $present, true)) {
                continue;
            }
            $pdo->exec('drop table if exists ' . self::quoteId($table));
            $deleted++;
            $logger('  已删除数据表：' . $table);
        }

        return $deleted;
    }

    /**
     * 清空旧表，把系统退回未安装状态（重装前置动作，随后即可走正常安装流程）
     * 三重闸门：配置开关 + 会话令牌（由调用方校验）+ 确认串逐字一致
     * @param array         $db
     * @param string        $confirm
     * @param callable|null $logger
     * @return array{dropped:int,db:string,confirm:string}
     */
    public static function reinstall(array $db, string $confirm, ?callable $logger = null): array
    {
        if (!config('freeadmin.install.reinstall', false)) {
            throw new ApiException(403, '重装入口默认关闭，请在 config/freeadmin.php 中将 install.reinstall 置为 true 后重试');
        }
        $need = (string) config('freeadmin.install.confirm_text', 'RESET');
        if ($confirm !== $need) {
            throw new ApiException(422, '确认串不匹配，请逐字输入 ' . $need);
        }

        $db      = self::normalizeDb($db);
        $legacy  = self::legacyTables($db);
        $dropped = 0;

        // 先删安装锁，再删表：表清空后数据库探测不会再补写安装锁
        self::clearLock();
        if ($legacy['database']) {
            $dropped = self::dropSystemTables($db, $logger ?? static function (string $line): void {
            });
        } else {
            $logger ??= static function (string $line): void {
            };
            $logger('  数据库 ' . $db['database'] . ' 不存在，无需清理');
        }

        return ['dropped' => $dropped, 'db' => $db['database'], 'confirm' => $need];
    }

    // ==================================================================
    // 配置文件
    // ==================================================================

    /**
     * .env 路径
     * @return string
     */
    public static function envFile(): string
    {
        return root_path() . '.env';
    }

    /**
     * 写入或更新 .env，并返回本次生效的安全密钥
     * @param array $db
     * @param bool  $write
     * @return array{aes_key:string,sign_secret:string,admin_token:string,written:bool}
     */
    public static function writeEnv(array $db, bool $write = true): array
    {
        $db     = self::normalizeDb($db);
        $file   = self::envFile();
        $exists = is_file($file);
        $data   = $exists ? self::parseEnv((string) file_get_contents($file)) : self::defaultEnv();

        // 安全密钥：已存在且合法则保留，避免线上加密数据失效
        $aes  = (string) ($data['SECURITY']['AES_KEY'] ?? '');
        $sign = (string) ($data['SECURITY']['SIGN_SECRET'] ?? '');
        $token = (string) ($data['SECURITY']['ADMIN_TOKEN'] ?? '');
        if (strlen($aes) !== 32) {
            $aes = bin2hex(random_bytes(16));
        }
        if ($sign === '') {
            $sign = bin2hex(random_bytes(32));
        }
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
        }

        $data['DATABASE'] = array_merge($data['DATABASE'] ?? [], [
            'TYPE'     => 'mysql',
            'HOSTNAME' => $db['hostname'],
            'DATABASE' => $db['database'],
            'USERNAME' => $db['username'],
            'PASSWORD' => $db['password'],
            'HOSTPORT' => $db['hostport'],
            'CHARSET'  => $db['charset'],
            'PREFIX'   => $db['prefix'],
        ]);
        $data['SECURITY'] = [
            'AES_KEY'     => $aes,
            'SIGN_SECRET' => $sign,
            'ADMIN_TOKEN' => $token,
        ] + ($data['SECURITY'] ?? []);

        if ($write) {
            if (file_put_contents($file, self::dumpEnv($data)) === false) {
                throw new ApiException(500, '.env 写入失败，请检查根目录写权限');
            }
        }

        return ['aes_key' => $aes, 'sign_secret' => $sign, 'admin_token' => $token, 'written' => $write];
    }

    /**
     * .env 默认模板（首次安装）
     * @return array
     */
    protected static function defaultEnv(): array
    {
        return [
            ''         => [
                'APP_DEBUG'   => 'true',
                'DEFAULT_APP' => 'admin',
            ],
            'APP'      => ['DEFAULT_TIMEZONE' => 'Asia/Shanghai'],
            'DATABASE' => [
                'TYPE'     => 'mysql',
                'HOSTNAME' => '127.0.0.1',
                'DATABASE' => 'freeadmin',
                'USERNAME' => 'root',
                'PASSWORD' => '',
                'HOSTPORT' => '3306',
                'CHARSET'  => 'utf8mb4',
                'DEBUG'    => 'true',
                'PREFIX'   => 'fa_',
            ],
            'SESSION'  => ['EXPIRE' => '7200'],
            'CACHE'    => ['DRIVER' => 'file'],
            'SECURITY' => ['AES_KEY' => '', 'SIGN_SECRET' => '', 'ADMIN_TOKEN' => ''],
            'API'      => ['DEBUG' => 'true', 'DEBUG_IP' => '127.0.0.1'],
        ];
    }

    /**
     * 解析 .env 为分段数组（保留原始顺序与未知键）
     * @param string $raw
     * @return array
     */
    protected static function parseEnv(string $raw): array
    {
        $data    = ['' => []];
        $section = '';
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                continue;
            }
            if (preg_match('/^\[(.+?)\]$/', $line, $m) === 1) {
                $section = strtoupper($m[1]);
                $data[$section] ??= [];
                continue;
            }
            if (preg_match('/^([\w.\-]+)\s*=\s*(.*)$/', $line, $m) === 1) {
                $data[$section][strtoupper($m[1])] = self::stripEnvValue($m[2]);
            }
        }
        return $data;
    }

    /**
     * 去掉值两侧引号
     * @param string $value
     * @return string
     */
    protected static function stripEnvValue(string $value): string
    {
        $value = trim($value);
        if (strlen($value) >= 2 && (
            ($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'"))
        )) {
            return substr($value, 1, -1);
        }
        return $value;
    }

    /**
     * 输出 .env 文本
     * @param array $data
     * @return string
     */
    protected static function dumpEnv(array $data): string
    {
        $lines = ['# FreeAdmin 环境配置（由安装程序生成，请勿提交到版本库）'];
        foreach ($data as $section => $keys) {
            if ($section !== '') {
                $lines[] = '';
                $lines[] = '[' . $section . ']';
            }
            foreach ((array) $keys as $key => $value) {
                $lines[] = strtoupper((string) $key) . ' = ' . self::formatEnvValue((string) $value);
            }
        }
        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /**
     * 写出安全的 ini 值
     * parse_ini_file(RAW) 会在未加引号的值中把分号当注释，且不支持引号内转义
     * @param string $value
     * @return string
     */
    protected static function formatEnvValue(string $value): string
    {
        if ($value === '') {
            return '""';
        }
        if (preg_match('/^[A-Za-z0-9_@.:+\/-]+$/', $value) === 1) {
            return $value;
        }
        if (str_contains($value, '"')) {
            throw new ApiException(422, '配置值不能包含英文双引号（.env 无法安全保存该字符）：请调整数据库密码');
        }
        return '"' . $value . '"';
    }

    /**
     * 把 .env 关键配置同步进当前进程，并强制释放旧数据库连接
     * @param array   $db
     * @param array   $secrets
     * @return void
     */
    public static function syncRuntime(array $db, array $secrets): void
    {
        /** @var \think\Config $config */
        $config = app()->config;
        $db     = self::normalizeDb($db);

        $database = (array) $config->get('database');
        $default  = $database['default'] ?? 'mysql';
        foreach (['hostname', 'database', 'username', 'password', 'hostport', 'prefix', 'charset'] as $key) {
            $database['connections'][$default][$key] = $db[$key];
        }
        $config->set($database, 'database');

        $freeadmin                  = (array) $config->get('freeadmin');
        $freeadmin['api']['aes_key']     = $secrets['aes_key'];
        $freeadmin['api']['sign_secret'] = $secrets['sign_secret'];
        $freeadmin['security']['master_key'] = $secrets['admin_token'];
        $config->set($freeadmin, 'freeadmin');

        try {
            Db::connect(null, true);
        } catch (\Throwable $e) {
            // 连接尚未初始化时忽略
        }
    }

    // ==================================================================
    // 一键安装
    // ==================================================================

    /**
     * 执行安装
     * @param array         $config {db:{...}, admin:{username,password,nickname}, with_demo:bool, write_env:bool, mode:migrate|sql, reset:bool}
     * @param callable|null $logger 逐行日志回调（命令行输出 / 在线安装日志）
     * @return array{tables:int,seeds:array,nodes:array,admin:string,env:string,mode:string,dropped:int,login_url:string,doc_url:string}
     */
    public static function install(array $config, ?callable $logger = null): array
    {
        $logger ??= static function (string $line): void {
        };

        $db      = self::normalizeDb((array) ($config['db'] ?? []));
        $admin   = self::normalizeAdmin((array) ($config['admin'] ?? []));
        $demo    = (bool) ($config['with_demo'] ?? true);
        $write   = (bool) ($config['write_env'] ?? true);
        $mode    = self::modeInput((string) ($config['mode'] ?? ''));
        $reset   = (bool) ($config['reset'] ?? false);
        $dropped = 0;

        // 1) 环境复检（未达标直接终止）
        $check = self::checkEnvironment($db);
        if (!$check['pass']) {
            throw new ApiException(412, '环境检测未通过：' . implode('、', $check['failures']));
        }
        $logger('[1/6] 环境检测通过（PHP ' . PHP_VERSION . '，扩展齐全，目录可写）');

        // 2) 配置文件
        $secrets = self::writeEnv($db, $write);
        self::syncRuntime($db, $secrets);
        $logger('[2/6] ' . ($write ? '已写入 .env（数据库 ' . $db['hostname'] . ':' . $db['hostport'] . '/' . $db['database'] . '，表前缀 ' . $db['prefix'] . '）' : '沿用现有 .env 配置'));

        // 3) 数据库与建库
        self::ensureDatabase($db, $logger);

        // 3.5) 重装模式：先清空旧的 FreeAdmin 数据表（由调用方显式请求并已通过确认校验）
        if ($reset) {
            $dropped = self::dropSystemTables($db, $logger);
            $logger('  重装模式：已清空旧数据表 ' . $dropped . ' 张');
        }

        // 4) 建表：数据库迁移 或 SQL 脚本导入
        if ($mode === 'sql') {
            $tables = self::importSql($db, $logger);
            $logger('[3/6] SQL 脚本导入完成，系统表 ' . $tables . ' 张');
        } else {
            $tables = self::runMigrations($logger);
            $logger('[3/6] 数据表迁移完成，系统表 ' . $tables . ' 张');
        }

        // 5) 初始化数据（SQL 脚本已内置与 seeds 一致的初始化数据，不重复写入）
        if ($mode === 'sql') {
            $seeds = ['sql' => 1];
            $logger('[4/6] 初始化数据随 SQL 脚本导入完成');
            if (!$demo) {
                self::stripDemo($logger);
            }
        } else {
            $seeds = self::runSeeds($demo, $logger);
            $logger('[4/6] 初始化数据写入完成');
        }

        // 5.1) 全国省市区数据（内置 CSV，迁移与 SQL 两种建表方式统一补齐，失败不阻断安装）
        $seeds['region'] = self::seedRegions($logger);

        // 6) 超级管理员
        self::createAdmin($admin, $logger);
        $logger('[5/6] 超级管理员就绪：' . $admin['username']);

        // 7) 权限节点
        $nodes = self::scanNodes($logger);
        $logger('[6/6] 权限节点扫描完成：新增 ' . $nodes['add'] . '，更新 ' . $nodes['update'] . '，失效 ' . $nodes['disable']);

        self::ensureDirs($logger);
        self::markInstalled(['db' => $db['database'], 'admin' => $admin['username']]);

        return [
            'tables'    => $tables,
            'seeds'     => $seeds,
            'nodes'     => $nodes,
            'admin'     => $admin['username'],
            'env'       => self::envFile(),
            'mode'      => $mode,
            'dropped'   => $dropped,
            'login_url' => (string) config('freeadmin.admin.login_url', '/admin/login/index'),
            'doc_url'   => (string) config('freeadmin.api.prefix', '/api/v1') . '/doc/index',
        ];
    }

    /**
     * 导入内置的全国省市区数据（幂等，失败不阻断安装）
     * 数据源：database/data/region.csv（省、市、区县及港澳台，共 3800+ 条）
     * @param callable $logger
     * @return array{created:int,updated:int}
     */
    protected static function seedRegions(callable $logger): array
    {
        $file = root_path() . 'database' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'region.csv';
        if (!is_file($file)) {
            $logger('  未找到 database/data/region.csv，跳过省市区数据导入');
            return ['created' => 0, 'updated' => 0];
        }

        try {
            $result = RegionService::import($file);
        } catch (\Throwable $e) {
            $logger('  省市区数据导入失败（不影响安装）：' . $e->getMessage());
            return ['created' => 0, 'updated' => 0];
        }

        $logger('  fa_region：省市区数据新增 ' . $result['created'] . ' 条，更新 ' . $result['updated'] . ' 条');

        return ['created' => $result['created'], 'updated' => $result['updated']];
    }

    /**
     * 移除演示数据（SQL 模式且未勾选演示数据时使用，与 seeds 的 with_demo=0 行为对齐）
     * seeds 会跳过 DEMO_CODES 命中的字典类型与配置项，此处删除同样的集合
     * @param callable $logger
     * @return int
     */
    protected static function stripDemo(callable $logger): int
    {
        $typeIds = Db::name('dict_type')->whereIn('code', self::DEMO_CODES)->column('id');
        $items   = $typeIds === [] ? 0 : Db::name('dict_item')->whereIn('type_id', $typeIds)->delete();
        $types   = $typeIds === [] ? 0 : Db::name('dict_type')->whereIn('id', $typeIds)->delete();
        $configs = Db::name('config')->whereIn('code', self::DEMO_CODES)->delete();

        if ($types === 0 && $configs === 0) {
            return 0;
        }
        $logger('  未勾选演示数据，已移除演示字典类型 ' . $types . ' 组（字典项 ' . $items . ' 条）、演示配置项 ' . $configs . ' 条');

        return $types + $configs;
    }

    /**
     * 归一化超级管理员参数
     * @param array $admin
     * @return array{username:string,password:string,nickname:string}
     */
    public static function normalizeAdmin(array $admin): array
    {
        return [
            'username' => strtolower(trim((string) ($admin['username'] ?? ''))) ?: 'admin',
            'password' => (string) ($admin['password'] ?? '') ?: '123456',
            'nickname' => trim((string) ($admin['nickname'] ?? '')) ?: '超级管理员',
        ];
    }

    /**
     * 校验连接并按需建库
     * @param array    $db
     * @param callable $logger
     * @return void
     */
    protected static function ensureDatabase(array $db, callable $logger): void
    {
        try {
            $pdo  = self::pdo($db, false);
            $stmt = $pdo->query('select count(*) from information_schema.schemata where schema_name = ' . $pdo->quote($db['database']));
            if ((int) $stmt->fetchColumn() > 0) {
                $logger('  数据库连接正常：' . $db['database']);
                return;
            }
            $pdo->exec('create database if not exists ' . self::quoteId($db['database']) . ' default character set utf8mb4 collate utf8mb4_general_ci');
            $logger('  数据库不存在，已自动创建：' . $db['database']);
        } catch (\Throwable $e) {
            throw new ApiException(500, '数据库连接失败：' . $e->getMessage() . '（请检查数据库配置）');
        }
    }

    /**
     * 执行迁移，并校验系统表是否齐全
     * @param callable $logger
     * @return int
     */
    protected static function runMigrations(callable $logger): int
    {
        $output = '';
        try {
            $result = Console::call('migrate:run', [], 'buffer');
            $output = (string) $result->fetch();
        } catch (\Throwable $e) {
            throw new ApiException(500, '数据表迁移失败：' . $e->getMessage());
        }

        $created = self::systemTablesCreated();
        $missing = array_values(array_diff(self::SYSTEM_TABLES, $created));
        if ($missing !== []) {
            $logger('  迁移输出：' . mb_substr(strip_tags($output), 0, 500));
            throw new ApiException(500, '以下系统表未创建：' . implode(', ', $missing));
        }

        return count(self::SYSTEM_TABLES);
    }

    /**
     * 当前库中已存在的系统表（返回不含前缀的表名）
     * 不依赖 fa_table_exists 的 fa_ 硬编码白名单，兼容自定义表前缀
     * @return array<int,string>
     */
    protected static function systemTablesCreated(): array
    {
        $name   = (string) config('database.default', 'mysql');
        $prefix = (string) config('database.connections.' . $name . '.prefix');
        $dbname = (string) config('database.connections.' . $name . '.database');
        $rows   = Db::query(
            'select table_name from information_schema.tables where table_schema = ? and table_name like ?',
            [$dbname, $prefix . '%']
        );

        $found = [];
        foreach ($rows as $row) {
            $table = (string) ($row['table_name'] ?? reset($row));
            if ($prefix === '' || str_starts_with($table, $prefix)) {
                $found[] = substr($table, strlen($prefix));
            }
        }
        return $found;
    }

    /**
     * 写入初始化数据（幂等，可重复执行）
     * @param bool     $withDemo
     * @param callable $logger
     * @return array<string,int>
     */
    protected static function runSeeds(bool $withDemo, callable $logger): array
    {
        $dir = root_path() . 'database' . DIRECTORY_SEPARATOR . 'seeds';
        if (!is_dir($dir)) {
            $logger('  未找到 database/seeds 目录，跳过初始化数据');
            return [];
        }

        $summary = [];
        $now     = time();

        foreach (self::SEED_ORDER as $table) {
            $file = $dir . DIRECTORY_SEPARATOR . $table . '.php';
            if (!is_file($file)) {
                continue;
            }
            $rows = require $file;
            if (!is_array($rows) || $rows === []) {
                continue;
            }

            if ($table === 'menu') {
                $summary['menu'] = $thisMenu = self::insertMenuRows($rows, 0);
                $logger('  fa_menu：新增 ' . $thisMenu . ' 条');
                continue;
            }

            if ($table === 'config') {
                $rows = self::resolveConfigGroup($rows);
            }

            $unique   = self::SEED_UNIQUE[$table] ?? 'code';
            $inserted = 0;
            foreach ($rows as $row) {
                $code       = (string) ($row[$unique] ?? '');
                $duplicated = $code !== '' && self::existsByCode($table, $unique, $code);

                if ($table === 'dict_type') {
                    $items = (array) ($row['items'] ?? []);
                    unset($row['items']);
                    if (!$withDemo && in_array($code, self::DEMO_CODES, true)) {
                        continue;
                    }
                    $typeId = $duplicated
                        ? (int) Db::name('dict_type')->where('code', '=', $code)->value('id')
                        : self::insertReturnId('dict_type', array_merge($row, ['create_time' => $now, 'update_time' => $now]));
                    if (!$duplicated) {
                        $inserted++;
                    }
                    $seeded = self::seedDictItems($typeId, $items, $withDemo);
                    $summary['dict_item'] = ($summary['dict_item'] ?? 0) + $seeded;
                    if ($seeded > 0) {
                        $logger('  fa_dict_item：类型 #' . $typeId . ' 新增 ' . $seeded . ' 条');
                    }
                    continue;
                }

                if ($duplicated) {
                    continue;
                }
                if (!$withDemo && in_array($code, self::DEMO_CODES, true)) {
                    continue;
                }

                $row['create_time'] = $row['create_time'] ?? $now;
                if ($table !== 'config_group') {
                    $row['update_time'] = $row['update_time'] ?? $now;
                }
                Db::name($table)->insert($row);
                $inserted++;
            }

            $summary[$table] = $inserted;
            $logger('  fa_' . $table . '：新增 ' . $inserted . ' 条');
        }

        return $summary;
    }

    /**
     * 字典项写入
     * @param int   $typeId
     * @param array $items
     * @param bool  $withDemo
     * @return int
     */
    protected static function seedDictItems(int $typeId, array $items, bool $withDemo = true): int
    {
        if ($typeId <= 0 || $items === []) {
            return 0;
        }
        $now   = time();
        $count = 0;
        foreach ($items as $index => $item) {
            if (!$withDemo && in_array((string) ($item['value'] ?? ''), ['demo'], true)) {
                continue;
            }
            if (Db::name('dict_item')->where('type_id', '=', $typeId)->where('value', '=', (string) ($item['value'] ?? ''))->count() > 0) {
                continue;
            }
            $item['type_id']     = $typeId;
            $item['sort']        = $item['sort'] ?? ($index + 1) * 10;
            $item['create_time'] = $now;
            $item['update_time'] = $now;
            Db::name('dict_item')->insert($item);
            $count++;
        }
        return $count;
    }

    /**
     * 递归插入菜单（支持 children，自动回填 pid）
     * @param array $rows
     * @param int   $pid
     * @return int
     */
    protected static function insertMenuRows(array $rows, int $pid): int
    {
        $now   = time();
        $count = 0;
        foreach ($rows as $row) {
            $children = (array) ($row['children'] ?? []);
            unset($row['children']);

            $sign  = (string) ($row['node_sign'] ?? '');
            $title = (string) ($row['title'] ?? '');
            // 目录型菜单（无 node_sign）按“父级 + 标题”判重，否则重复执行安装会多出重复目录
            $old = $sign !== ''
                ? Db::name('menu')->where('node_sign', '=', $sign)->where('title', '=', $title)->find()
                : Db::name('menu')->where('pid', '=', $pid)->where('title', '=', $title)->where('node_sign', '=', '')->find();

            if ($old !== null) {
                $menuId = (int) $old['id'];
            } else {
                $row['pid']         = $pid;
                $row['create_time'] = $now;
                $row['update_time'] = $now;
                $menuId             = self::insertReturnId('menu', $row);
                $count++;
            }

            if ($children !== []) {
                $count += self::insertMenuRows($children, $menuId);
            }
        }
        return $count;
    }

    /**
     * 配置项 group_code → group_id
     * @param array $rows
     * @return array
     */
    protected static function resolveConfigGroup(array $rows): array
    {
        $groups = Db::name('config_group')->column('id', 'code');
        foreach ($rows as &$row) {
            $code = (string) ($row['group_code'] ?? '');
            unset($row['group_code']);
            $row['group_id'] = (int) ($groups[$code] ?? 0);
        }
        unset($row);
        return $rows;
    }

    /**
     * 判重
     * @param string $table
     * @param string $field
     * @param string $value
     * @return bool
     */
    protected static function existsByCode(string $table, string $field, string $value): bool
    {
        return Db::name($table)->where($field, '=', $value)->count() > 0;
    }

    /**
     * 插入并返回自增主键
     * @param string $table
     * @param array  $row
     * @return int
     */
    protected static function insertReturnId(string $table, array $row): int
    {
        return (int) Db::name($table)->insertGetId($row);
    }

    /**
     * 创建超级管理员（存在则只确保超管标记，不重置密码）
     * @param array    $admin
     * @param callable $logger
     * @return void
     */
    protected static function createAdmin(array $admin, callable $logger): void
    {
        $admin = self::normalizeAdmin($admin);
        $now   = time();

        $exists = Db::name('admin')->where('username', '=', $admin['username'])->find();
        if ($exists) {
            Db::name('admin')->where('id', '=', (int) $exists['id'])->update([
                'is_super'    => 1,
                'status'      => 1,
                'delete_time' => null,
                'update_time' => $now,
            ]);
            $logger('  管理员 ' . $admin['username'] . ' 已存在，已确保其为超级管理员（密码未修改）');
            return;
        }

        $id = self::insertReturnId('admin', [
            'username'        => $admin['username'],
            'nickname'        => $admin['nickname'],
            'avatar'          => '',
            'password'        => password_hash($admin['password'], PASSWORD_BCRYPT),
            'salt'            => '',
            'mobile'          => '',
            'email'           => '',
            'is_super'        => 1,
            'status'          => 1,
            'last_login_time' => 0,
            'last_login_ip'   => '',
            'login_fail'      => 0,
            'lock_until'      => 0,
            'ip_whitelist'    => '',
            'remark'          => '安装程序自动创建',
            'create_time'     => $now,
            'update_time'     => $now,
            'delete_time'     => null,
        ]);

        // 个人偏好（布局）随账号独立创建
        Db::name('admin_pref')->insert([
            'admin_id'      => $id,
            'layout'        => (string) config('freeadmin.admin.default_layout', 'side'),
            'theme'         => (string) config('freeadmin.admin.default_theme', 'dark'),
            'sidebar_theme' => 'dark',
            'menu_collapse' => 0,
            'tab_mode'      => (int) config('freeadmin.admin.default_tab_mode', 1),
            'extra'         => json_encode([], JSON_UNESCAPED_UNICODE),
            'create_time'   => $now,
            'update_time'   => $now,
        ]);

        $logger('  超级管理员创建成功：' . $admin['username']);
    }

    /**
     * 扫描权限节点
     * @param callable $logger
     * @return array
     */
    protected static function scanNodes(callable $logger): array
    {
        $result = NodeService::scan('*');
        NodeService::clearCache();
        if ((int) ($result['skip'] ?? 0) > 0) {
            foreach ((array) ($result['errors'] ?? []) as $error) {
                $logger('  ! 控制器加载失败已跳过：' . $error);
            }
        }
        return [
            'add'     => (int) ($result['add'] ?? 0),
            'update'  => (int) ($result['update'] ?? 0),
            'disable' => (int) ($result['disable'] ?? 0),
            'total'   => array_sum((array) ($result['apps'] ?? [])),
        ];
    }

    /**
     * 确保运行目录存在
     * @param callable $logger
     * @return void
     */
    protected static function ensureDirs(callable $logger): void
    {
        $dirs = [
            runtime_path(),
            root_path('public') . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
            root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'js',
            root_path('public') . 'static' . DIRECTORY_SEPARATOR . 'css',
        ];
        foreach ($dirs as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                $logger('  目录创建失败，请手动创建：' . $dir);
            }
        }
    }
}
