<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统信息服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\Admin;
use app\common\model\AuthNode;
use app\common\model\Log;
use app\common\model\Menu;
use app\common\model\Role;
use think\facade\Db;

/**
 * 系统信息服务
 * 提供后台首页统计卡片、系统运行环境信息、安装自检项
 */
class SystemService
{
    /**
     * 首页统计
     * @return array{admin:int,role:int,menu:int,node:int,today_log:int}
     */
    public static function stats(): array
    {
        return [
            'admin'     => Admin::count(),
            'role'      => Role::count(),
            'menu'      => Menu::count(),
            'node'      => AuthNode::where('status', '=', 1)->count(),
            'today_log' => Log::where('create_time', '>=', strtotime('today'))->count(),
        ];
    }

    /**
     * 最近操作日志
     * @param int $limit
     * @return array
     */
    public static function recentLogs(int $limit = 10): array
    {
        return Log::order('id desc')->limit($limit)->field('id,admin_name,title,url,method,ip,code,duration,create_time')->select()->toArray();
    }

    /**
     * 运行环境信息
     * @return array<string,string>
     */
    public static function env(): array
    {
        $mysqlVersion = '';
        try {
            $row = Db::query('select version() as v');
            $mysqlVersion = (string) ($row[0]['v'] ?? '');
        } catch (\Throwable $e) {
            $mysqlVersion = '未连接';
        }

        return [
            'os'          => PHP_OS . ' (' . php_uname('r') . ')',
            'php_version' => PHP_VERSION,
            'tp_version'  => \think\facade\App::version(),
            'mysql'       => $mysqlVersion,
            'sapi'        => php_sapi_name(),
            'memory'      => (string) ini_get('memory_limit'),
            'upload_max'  => (string) ini_get('upload_max_filesize'),
            'timezone'    => (string) date_default_timezone_get(),
            'root_path'   => root_path(),
            'app_debug'   => (string) (config('app.app_debug') ? 'true' : 'false'),
        ];
    }

    /**
     * 安装自检：目录可写、扩展、配置完整性
     * @return array<int,array{item:string,okbool:bool,status:string,tip:string}>
     */
    public static function check(): array
    {
        $items = [];

        $items[] = self::item(
            'PHP 版本 >= 8.2',
            PHP_VERSION_ID >= 80200,
            PHP_VERSION
        );

        foreach (['openssl', 'pdo', 'mbstring', 'json', 'gd', 'fileinfo'] as $ext) {
            $items[] = self::item('扩展 ' . $ext, extension_loaded($ext), extension_loaded($ext) ? '已加载' : '未加载');
        }

        foreach ([runtime_path(), root_path('public') . 'storage'] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $items[] = self::item('目录可写 ' . $dir, is_dir($dir) && is_writable($dir), is_dir($dir) && is_writable($dir) ? 'OK' : '请赋予 755 权限');
        }

        $items[] = self::item(
            '数据库连接',
            self::dbOk(),
            self::dbOk() ? '连接正常' : '连接失败，请检查 .env 数据库配置'
        );

        $items[] = self::item(
            'API 加密密钥已配置',
            (string) config('freeadmin.api.aes_key') !== '' && (string) config('freeadmin.api.sign_secret') !== '',
            '为空时 API 加密接口不可用'
        );

        return $items;
    }

    /**
     * 数据库是否可连接
     * @return bool
     */
    public static function dbOk(): bool
    {
        try {
            Db::query('select 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 组装自检条目
     * @param string $item
     * @param bool   $ok
     * @param string $tip
     * @return array
     */
    protected static function item(string $item, bool $ok, string $tip): array
    {
        return [
            'item'   => $item,
            'okbool' => $ok,
            'status' => $ok ? '通过' : '未通过',
            'tip'    => $tip,
        ];
    }
}
