<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统配置服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\Config;
use app\common\model\ConfigGroup;
use think\facade\Cache;
use think\facade\Db;

/**
 * 配置服务
 * 读取优先级：数据库配置缓存 > config/freeadmin.php 默认值
 * 缓存键：freeadmin.cache.config，保存后整体清除
 */
class ConfigService
{
    /** 内存级缓存，避免单次请求重复反序列化 */
    protected static ?array $items = null;

    /**
     * 取全部配置（code => value）
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        if (self::$items !== null) {
            return self::$items;
        }

        $key  = (string) config('freeadmin.cache.config', 'fa_config_cache');
        $data = Cache::get($key);
        if (!is_array($data)) {
            // 一次查询取回全部配置，敏感项在读取时按需解密
            $rows = Config::field('code,value,type')->order('sort asc, id asc')->select()->toArray();
            $data = [];
            foreach ($rows as $row) {
                $data[(string) $row['code']] = self::castValue((string) $row['type'], (string) ($row['value'] ?? ''));
            }
            Cache::set($key, $data, 0);
        }
        self::$items = $data;
        return self::$items;
    }

    /**
     * 读取单项配置
     * @param string $code    配置标识，支持点号读取分组内配置
     * @param mixed  $default 缺省值
     * @return mixed
     */
    public static function get(string $code, mixed $default = null): mixed
    {
        $all = self::all();
        if (array_key_exists($code, $all) && $all[$code] !== '') {
            return $all[$code];
        }
        // 回落到框架配置文件默认值
        return $default;
    }

    /**
     * 读取并解密敏感配置（AES 主密钥加密存储的配置）
     * @param string $code
     * @param string $default
     * @return string
     */
    public static function getSecret(string $code, string $default = ''): string
    {
        $value = (string) self::get($code, $default);
        if ($value === '') {
            return '';
        }
        // 约定：敏感配置以 enc: 前缀标记密文
        if (str_starts_with($value, 'enc:')) {
            try {
                return fa_decrypt(substr($value, 4));
            } catch (\Throwable $e) {
                // 密钥变更导致解密失败时返回空串，避免把密文暴露给业务
                return '';
            }
        }
        return $value;
    }

    /**
     * 写入（或更新）单项配置
     * @param string $code
     * @param mixed  $value
     * @param bool   $encrypt 是否加密存储
     * @return void
     */
    public static function set(string $code, mixed $value, bool $encrypt = false): void
    {
        $store = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
        if ($encrypt && $store !== '') {
            $store = 'enc:' . fa_encrypt($store);
        }

        $row = Config::where('code', '=', $code)->find();
        if ($row === null) {
            // 不存在的配置项自动挂在“系统参数”分组下创建，保证代码读取不报错
            $groupId = (int) (ConfigGroup::where('code', '=', 'system')->value('id') ?? 0);
            Config::create([
                'group_id' => $groupId,
                'code'     => $code,
                'title'    => $code,
                'type'     => 'text',
                'value'    => $store,
                'sort'     => 0,
            ]);
        } else {
            $row->save(['value' => $store]);
        }

        self::clearCache();
    }

    /**
     * 批量保存配置项
     * @param array<string,mixed> $data code => value
     * @param array<string,string> $types code => 配置类型（image/file 类型会做路径处理）
     * @return void
     */
    public static function save(array $data, array $types = []): void
    {
        Db::transaction(function () use ($data, $types) {
            foreach ($data as $code => $value) {
                $type  = $types[(string) $code] ?? (string) Config::where('code', '=', (string) $code)->value('type');
                $store = $value;

                // 多选/复选存为 JSON
                if (in_array((string) $type, ['checkbox', 'multiples'], true) && is_array($value)) {
                    $store = json_encode($value, JSON_UNESCAPED_UNICODE);
                } elseif (is_array($value)) {
                    $store = json_encode($value, JSON_UNESCAPED_UNICODE);
                }

                // switch 统一为 0/1
                if ((string) $type === 'switch') {
                    $store = ((string) $value === '1' || $value === true) ? '1' : '0';
                }

                Config::where('code', '=', (string) $code)->update([
                    'value'       => (string) $store,
                    'update_time' => time(),
                ]);
            }
        });

        self::clearCache();
    }

    /**
     * 值类型转换（number 转数字、switch 转 0/1、select 保持字符串）
     * @param string $type
     * @param string $value
     * @return mixed
     */
    protected static function castValue(string $type, string $value): mixed
    {
        return match ($type) {
            'number'  => $value === '' ? '' : (str_contains($value, '.') ? (float) $value : (int) $value),
            'switch'  => (int) $value,
            'json'    => $value === '' ? [] : (json_decode($value, true) ?: []),
            default   => $value,
        };
    }

    /**
     * 清除配置缓存
     * @return void
     */
    public static function clearCache(): void
    {
        self::$items = null;
        Cache::delete((string) config('freeadmin.cache.config', 'fa_config_cache'));
    }

    /**
     * 取分组列表（含分组下配置数量，用于左侧分组导航）
     * @return array
     */
    public static function groups(): array
    {
        $groups = ConfigGroup::order('sort asc, id asc')->select()->toArray();
        foreach ($groups as &$group) {
            $group['count'] = Config::where('group_id', '=', (int) $group['id'])->count();
        }
        unset($group);
        return $groups;
    }
}
