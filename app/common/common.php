<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 公共函数库（多应用共享，框架通过 app/common.php 引入）
// +----------------------------------------------------------------------

declare(strict_types=1);

use app\common\library\Encrypt;
use app\common\model\Admin;
use app\common\service\ConfigService;
use app\common\service\DictService;
use think\facade\Db;
use think\facade\Session;

if (!function_exists('fa_config')) {
    /**
     * 读取系统配置（数据库配置项优先，其次取 config/freeadmin.php 默认值）
     * @param string $code    配置标识，如 site_name
     * @param mixed  $default 缺省值
     * @return mixed
     */
    function fa_config(string $code, mixed $default = null): mixed
    {
        return ConfigService::get($code, $default);
    }
}

if (!function_exists('fa_dict')) {
    /**
     * 读取数据字典项
     * @param string $code 字典类型标识
     * @return array [{label,value,css_class}]
     */
    function fa_dict(string $code): array
    {
        return DictService::get($code);
    }
}

if (!function_exists('fa_admin')) {
    /**
     * 取当前登录管理员（Session 中的精简信息），未登录返回 null
     * @return array|null
     */
    function fa_admin(): ?array
    {
        $admin = Session::get('admin');
        return is_array($admin) ? $admin : null;
    }
}

if (!function_exists('fa_auth')) {
    /**
     * 视图内按钮权限判断：返回 true/false，用于控制元素显隐
     * @param string $sign 节点标识 app/controller/action（小写）
     */
    function fa_auth(string $sign): bool
    {
        $admin = fa_admin();
        if (empty($admin)) {
            return false;
        }
        // 超级管理员拥有全部节点
        if (!empty($admin['is_super'])) {
            return true;
        }
        $node = strtolower(trim($sign, '/'));
        return \app\common\service\NodeService::adminHasNode((int) $admin['id'], $node);
    }
}

if (!function_exists('fa_mask_params')) {
    /**
     * 参数脱敏：把敏感字段值替换为 ***，用于日志与接口返回
     * @param array $params 原始参数
     * @param array $keys   需要脱敏的键名（为空则取配置 freeadmin.log.desensitize）
     */
    function fa_mask_params(array $params, array $keys = []): array
    {
        if (empty($keys)) {
            $keys = (array) config('freeadmin.log.desensitize');
        }
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $params[$k] = fa_mask_params($v, $keys);
                continue;
            }
            foreach ($keys as $key) {
                // 支持 a.b 形式的嵌套键匹配与通配 *
                if ($key !== '' && fnmatch((string) $key, (string) $k, FNM_CASEFOLD)) {
                    $params[$k] = $v === null || $v === '' ? '' : '***';
                    break;
                }
            }
        }
        return $params;
    }
}

if (!function_exists('fa_time')) {
    /**
     * 时间格式化（兼容 int 时间戳与日期字符串，0/空返回空串）
     * 说明：模型 autoWriteTimestamp 读取时会把 create_time 输出为日期字符串，
     *       调用方不要再用 (int) 强转（"2026-11-26 …" 会被截成 2026 导致 1970 年）
     * @param mixed  $time
     * @param string $format
     */
    function fa_time(mixed $time, string $format = 'Y-m-d H:i:s'): string
    {
        if ($time === null || $time === '' || $time === 0 || $time === '0') {
            return '';
        }
        if ($time instanceof \DateTimeInterface) {
            return $time->format($format);
        }
        if (is_string($time) && !ctype_digit($time)) {
            $ts = strtotime($time);
            return $ts !== false ? date($format, $ts) : $time;
        }
        $ts = (int) $time;
        return $ts > 0 ? date($format, $ts) : '';
    }
}

if (!function_exists('fa_table_name')) {
    /**
     * 取带前缀的真实数据表名（仅用于系统表，禁止接收外部自由输入）
     * @param string $table 不含前缀的表名
     */
    function fa_table_name(string $table): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix');
        return $prefix . preg_replace('/[^a-z0-9_]/', '', strtolower($table));
    }
}

if (!function_exists('fa_table_exists')) {
    /**
     * 判断数据表是否存在（表名必须符合「当前前缀 + 小写字母数字下划线」校验）
     * 前缀取自 database 配置，兼容安装时自定义表前缀（如 --prefix=zt_）
     * @param string $table 含前缀的表名
     */
    function fa_table_exists(string $table): bool
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix');
        // 严格白名单校验，防止 SQL 注入与跨库操作
        if ($prefix === '' || !preg_match('/^' . preg_quote($prefix, '/') . '[a-z0-9_]+$/', $table)) {
            return false;
        }
        $dbname = (string) config('database.connections.mysql.database');
        $find   = Db::query(
            'select table_name from information_schema.tables where table_schema = ? and table_name = ? limit 1',
            [$dbname, $table]
        );
        return !empty($find);
    }
}

if (!function_exists('fa_array_column_tree')) {
    /**
     * 列表转无限级树（委托 Tree 工具类）
     * @param array $data 含 id/pid 的二维数组
     */
    function fa_array_column_tree(array $data, string $pk = 'id', string $pidField = 'pid', string $children = 'children'): array
    {
        return \app\common\library\Tree::list2tree($data, $pk, $pidField, $children);
    }
}

if (!function_exists('fa_encrypt')) {
    /**
     * 字符串 AES 加密（配置项敏感值入库前调用）
     */
    function fa_encrypt(string $plain): string
    {
        return Encrypt::encrypt($plain);
    }
}

if (!function_exists('fa_decrypt')) {
    /**
     * 字符串 AES 解密
     */
    function fa_decrypt(string $cipher): string
    {
        return Encrypt::decrypt($cipher);
    }
}

if (!function_exists('fa_ip')) {
    /**
     * 获取当前请求 IP（不含任何信任代理的逻辑，避免伪造）
     */
    function fa_ip(): string
    {
        return request()->ip();
    }
}

if (!function_exists('fa_str_random')) {
    /**
     * 生成随机字符串（密码盐、nonce 等场景）
     */
    function fa_str_random(int $length = 16, string $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'): string
    {
        $max   = strlen($chars) - 1;
        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= $chars[random_int(0, $max)];
        }
        return $random;
    }
}

if (!function_exists('fa_json_decode')) {
    /**
     * 安全解析 JSON 为数组，失败返回空数组
     */
    function fa_json_decode(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }
}

if (!function_exists('fa_is_json_body')) {
    /**
     * 判断请求是否以 JSON 报文提交（依据 Content-Type，而非 Accept）
     * 说明：think\Request::isJson() 判定的是 Accept 头，客户端不显式声明
     *       Accept: application/json 时返回 false，不能用于请求体解析判定。
     * @param mixed $request think Request 实例
     */
    function fa_is_json_body($request): bool
    {
        return str_contains(strtolower((string) $request->contentType()), 'json');
    }
}

if (!function_exists('fa_build_url')) {
    /**
     * 构造后台访问 URL（多应用格式 /app/controller/action）
     * @param string $app   应用名
     * @param string $path  controller/action，支持 index/index 省略写法
     */
    function fa_build_url(string $app, string $path = ''): string
    {
        $path = trim($path, '/');
        if ($path === '') {
            return '/' . $app;
        }
        return '/' . $app . '/' . $path;
    }
}

if (!function_exists('camil_to_under')) {
    /**
     * 大驼峰转下划线小写（GoodsCategory -> goods_category）
     */
    function camil_to_under(string $name): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
    }
}

if (!function_exists('under_to_camil')) {
    /**
     * 下划线转大驼峰（goods_category -> GoodsCategory）
     */
    function under_to_camil(string $name): string
    {
        return str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));
    }
}
