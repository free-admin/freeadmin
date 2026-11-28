<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 应用配置档案（读取 app/{name}/config/app.php 中的主体与权限配置）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * 应用配置档案
 * 生成后台应用时写入两段配置：
 * 1) subject：是否绑定主体表（应用核心实体，如机构/企业），管理员与业务数据挂主体 ID
 * 2) auth   ：权限体系模式 inherit=与总后台同表 independent=独立一套权限表（表名以应用名标记）
 */
class AppProfile
{
    /** 已读取的配置（单次请求缓存） */
    protected static array $cache = [];

    /**
     * 读取应用配置（内置应用/未配置应用返回默认值）
     * @param string $app
     * @return array{name:string,title:string,independent:bool,subject:array,auth:array}
     */
    public static function get(string $app): array
    {
        $app = strtolower(trim($app));
        if ($app === '' || in_array($app, ['admin', 'api', 'install', 'common'], true)) {
            return self::normalize($app === '' ? 'admin' : $app, []);
        }
        if (isset(self::$cache[$app])) {
            return self::$cache[$app];
        }
        $file   = root_path('app') . $app . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        $config = [];
        if (is_file($file)) {
            try {
                $config = (array) include $file;
            } catch (\Throwable $e) {
                $config = [];
            }
        }
        return self::$cache[$app] = self::normalize($app, $config);
    }

    /**
     * 是否独立权限体系
     * @param string $app
     * @return bool
     */
    public static function independent(string $app): bool
    {
        return (bool) self::get($app)['independent'];
    }

    /**
     * 主体绑定配置
     * @param string $app
     * @return array{enabled:bool,table:string,pk:string,title:string}
     */
    public static function subject(string $app): array
    {
        return (array) self::get($app)['subject'];
    }

    /**
     * 清除缓存（生成应用后刷新）
     * @return void
     */
    public static function flush(): void
    {
        self::$cache = [];
    }

    /**
     * 标准化配置（补齐表名与默认值）
     * @param string $app
     * @param array  $config
     * @return array
     */
    protected static function normalize(string $app, array $config): array
    {
        $prefix  = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        $prefix  = $prefix === '' ? 'fa_' : $prefix;
        $subject = (array) ($config['subject'] ?? []);
        $auth    = (array) ($config['auth'] ?? []);

        $mode = strtolower(trim((string) ($auth['mode'] ?? 'inherit')));
        if (!in_array($mode, ['inherit', 'independent'], true)) {
            $mode = 'inherit';
        }

        $table = trim((string) ($subject['table'] ?? ''));

        return [
            'name'        => $app,
            'title'       => trim((string) ($config['app_title'] ?? $app)) ?: $app,
            'independent' => $mode === 'independent',
            'subject'     => [
                'enabled' => (int) ($subject['enabled'] ?? 0) === 1 && $table !== '',
                'table'   => $table,
                'pk'      => trim((string) ($subject['pk'] ?? 'id')) ?: 'id',
                'title'   => trim((string) ($subject['title'] ?? '')) ?: '主体',
            ],
            'auth'        => [
                'mode'             => $mode,
                'admin_table'      => (string) ($auth['admin_table'] ?? ($prefix . $app . '_admin')),
                'dept_table'       => (string) ($auth['dept_table'] ?? ($prefix . $app . '_dept')),
                'role_table'       => (string) ($auth['role_table'] ?? ($prefix . $app . '_role')),
                'admin_role_table' => (string) ($auth['admin_role_table'] ?? ($prefix . $app . '_admin_role')),
                'role_node_table'  => (string) ($auth['role_node_table'] ?? ($prefix . $app . '_role_node')),
                'admin_subject_table' => (string) ($auth['admin_subject_table'] ?? ($prefix . $app . '_admin_subject')),
                // 独立权限的应用菜单表（完整一套权限：管理员/部门/角色/菜单）
                'menu_table'       => $mode === 'independent'
                    ? (trim((string) ($auth['menu_table'] ?? '')) ?: ($prefix . $app . '_menu'))
                    : '',
            ],
        ];
    }
}
