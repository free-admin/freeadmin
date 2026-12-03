<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件运行时（加载器 / 事件总线 / 自动加载）
// | 契约：plugin-spec §7 钩子与事件；事件命名 {模块}.{动作}.{时机}
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\Plugin;
use app\common\plugin\PluginEventBus;
use app\common\plugin\PluginInterface;
use think\facade\Cache;
use think\facade\Log;

/**
 * 插件运行时
 * 1) 每次请求启动时加载 status=1 的插件（进程内缓存）；
 * 2) 为每个插件注册 PSR-4 自动加载（FreeAdmin\Plugin\{Pascal}\ → plugins/{code}/src/）；
 * 3) 实例化入口类并调用 register() 订阅事件；
 * 4) 事件订阅仅允许「核心白名单 + plugin.json hooks 声明」内的事件。
 */
class PluginRuntime
{
    /** 是否已启动 */
    protected static bool $booted = false;

    /** 已加载插件：code => 行数据 */
    protected static array $plugins = [];

    /** 事件监听器：event => [['plugin'=>code,'listener'=>callable], ...] */
    protected static array $listeners = [];

    /** 加载错误 */
    protected static array $errors = [];

    /** 已注册自动加载的插件 code */
    protected static array $autoloaded = [];

    /** 启用插件列表缓存键 */
    protected const CACHE_KEY = 'fa_plugin_active_rows';

    /**
     * 启动插件运行时（幂等）
     * @return void
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        foreach (self::rows() as $row) {
            try {
                self::loadPlugin($row);
            } catch (\Throwable $e) {
                $code = (string) ($row['code'] ?? '');
                self::$errors[$code] = $e->getMessage();
                Log::error('[plugin] 加载失败 ' . $code . '：' . $e->getMessage());
            }
        }
    }

    /**
     * 启用中的插件行数据（缓存 10 分钟，安装/启停后由安装器清缓存）
     * @return array
     */
    public static function rows(): array
    {
        $rows = Cache::get(self::CACHE_KEY);
        if (is_array($rows)) {
            return $rows;
        }
        try {
            $rows = Plugin::where('status', '=', 1)->order('id asc')->select()->toArray();
        } catch (\Throwable $e) {
            // 安装初始化阶段数据表可能尚未创建，按无插件处理
            $rows = [];
        }
        Cache::set(self::CACHE_KEY, $rows, 600);
        return $rows;
    }

    /**
     * 已加载插件（code => 行数据）
     * @return array
     */
    public static function activePlugins(): array
    {
        return self::$plugins;
    }

    /**
     * 单个已加载插件
     * @param string $code
     * @return array|null
     */
    public static function plugin(string $code): ?array
    {
        return self::$plugins[$code] ?? null;
    }

    /**
     * 订阅事件
     * 规则：事件必须在核心白名单（config/plugin.php hooks）内，且已在插件 plugin.json 中声明
     * @param string   $pluginCode
     * @param string   $event
     * @param callable $listener
     * @return void
     */
    public static function listen(string $pluginCode, string $event, callable $listener): void
    {
        $event = strtolower(trim($event));
        $white = array_map('strtolower', (array) config('plugin.hooks', []));
        if (!in_array($event, $white, true)) {
            Log::info('[plugin] 拒绝订阅非白名单事件：' . $pluginCode . ' → ' . $event);
            return;
        }

        $row    = self::$plugins[$pluginCode] ?? null;
        $hooks  = $row === null ? [] : self::decodeList($row['hooks'] ?? '');
        $hooks  = array_map('strtolower', $hooks);
        if (!in_array($event, $hooks, true)) {
            Log::info('[plugin] 拒绝订阅未声明事件：' . $pluginCode . ' → ' . $event);
            return;
        }

        self::$listeners[$event][] = [
            'plugin'   => $pluginCode,
            'listener' => $listener,
        ];
    }

    /**
     * 分发事件（逐个调用监听器，单个失败不中断其余插件）
     * @param string $event
     * @param mixed  $payload
     * @return array 每个监听器的执行结果
     */
    public static function dispatch(string $event, mixed $payload = null): array
    {
        $event = strtolower(trim($event));
        self::boot();

        $results = [];
        foreach (self::$listeners[$event] ?? [] as $item) {
            $code = (string) $item['plugin'];
            try {
                $results[] = [
                    'plugin' => $code,
                    'result' => call_user_func($item['listener'], $payload),
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'plugin' => $code,
                    'error'  => $e->getMessage(),
                ];
                Log::error('[plugin] 事件处理失败 ' . $event . ' @ ' . $code . '：' . $e->getMessage());
            }
        }
        return $results;
    }

    /**
     * 加载错误（code => message）
     * @return array
     */
    public static function errors(): array
    {
        return self::$errors;
    }

    /**
     * 清空运行时状态与启用插件缓存（安装/启停/升级/卸载后调用）
     * @return void
     */
    public static function clearCache(): void
    {
        Cache::delete(self::CACHE_KEY);
        self::$plugins   = [];
        self::$listeners = [];
        self::$errors    = [];
        self::$booted    = false;
    }

    /**
     * 插件安装目录
     * @param string $code 留空返回插件根目录
     * @return string
     */
    public static function directory(string $code = ''): string
    {
        $base = root_path() . (string) config('plugin.directory', 'plugins');
        return $code === '' ? $base : $base . DIRECTORY_SEPARATOR . $code;
    }

    /**
     * code 转 PascalCase（payment_alipay → PaymentAlipay）
     * @param string $code
     * @return string
     */
    public static function pascal(string $code): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $code)));
    }

    /**
     * 加载单个插件：注册自动加载并实例化入口类
     * @param array $row
     * @return void
     */
    protected static function loadPlugin(array $row): void
    {
        $code = (string) ($row['code'] ?? '');
        if ($code === '') {
            return;
        }
        self::$plugins[$code] = $row;
        self::registerAutoload($code);

        $entry = (string) ($row['entry'] ?? 'src/Plugin.php');
        $file  = self::directory($code) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $entry);
        if (!is_file($file)) {
            self::$errors[$code] = '入口文件不存在：' . $entry;
            Log::warning('[plugin] 入口文件不存在：' . $code . ' → ' . $file);
            return;
        }

        $class = self::entryClass($code, $entry);
        if (!class_exists($class)) {
            require_once $file;
        }
        if (!class_exists($class)) {
            self::$errors[$code] = '入口类不存在：' . $class;
            return;
        }

        $instance = new $class();
        if ($instance instanceof PluginInterface) {
            $instance->register(new PluginEventBus($code));
        } elseif (method_exists($instance, 'boot')) {
            $instance->boot();
        }
    }

    /**
     * 注册插件 PSR-4 自动加载
     * @param string $code
     * @return void
     */
    protected static function registerAutoload(string $code): void
    {
        if (isset(self::$autoloaded[$code])) {
            return;
        }
        self::$autoloaded[$code] = true;

        $prefix = 'FreeAdmin\\Plugin\\' . self::pascal($code) . '\\';
        $base   = self::directory($code) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        spl_autoload_register(static function (string $class) use ($prefix, $base): void {
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $file     = $base . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    /**
     * 入口类全名
     * @param string $code
     * @param string $entry
     * @return string
     */
    protected static function entryClass(string $code, string $entry): string
    {
        $relative = str_replace('\\', '/', trim($entry));
        if (str_ends_with($relative, '.php')) {
            $relative = substr($relative, 0, -4);
        }
        if (str_starts_with($relative, 'src/')) {
            $relative = substr($relative, 4);
        }
        return 'FreeAdmin\\Plugin\\' . self::pascal($code) . '\\' . str_replace('/', '\\', $relative);
    }

    /**
     * 解析 JSON 字符串数组
     * @param mixed $value
     * @return array
     */
    protected static function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $data = json_decode((string) $value, true);
        return is_array($data) ? $data : [];
    }
}
