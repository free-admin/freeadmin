<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 回收站服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Trash;
use think\facade\Config;
use think\facade\Db;

/**
 * 回收站服务
 * 约定：
 * 1) 软删除表：先把整行数据 JSON 落 fa_trash，再置 delete_time
 * 2) 非软删除表：先落 fa_trash，再物理删除（恢复时按原主键插回）
 * 3) 表名一律通过「当前前缀 + 小写字母数字下划线」正则 + 当前库存在性双重校验，杜绝跨表操作
 */
class TrashService
{
    /**
     * 表名正则（前缀跟随 database 配置，兼容自定义前缀安装）
     * @return string
     */
    protected static function tableRegex(): string
    {
        $prefix = (string) Config::get('database.connections.' . Config::get('database.default', 'mysql') . '.prefix', 'fa_');
        return '/^' . preg_quote($prefix, '/') . '[a-z0-9_]+$/';
    }

    /**
     * 删除一条记录（自动识别软删除 / 物理删除）
     * @param string $table 含前缀真实表名，如 fa_admin
     * @param mixed  $row   模型对象或数据数组
     * @param int|string $pk 主键值
     * @param string $app   所属应用
     * @return bool
     */
    public static function delete(string $table, mixed $row, int|string $pk, string $app = 'admin'): bool
    {
        $table = self::safeTable($table);
        $data  = self::toArray($row);
        $admin = fa_admin();

        // 写入回收站（失败不阻断删除动作本身）
        self::record($table, $pk, $data, $app, (string) ($admin['username'] ?? 'system'));

        // 物理删除时同步移除原记录；软删除模型由 ORM 置 delete_time
        if (is_object($row) && method_exists($row, 'delete')) {
            $row->delete();
        } else {
            Db::table($table)->where(self::pkField($table), '=', $pk)->delete();
        }
        return true;
    }

    /**
     * 软删除场景专用（明确调用模型 delete()，由 SoftDelete 决定行为）
     * @param mixed  $model
     * @param string $table
     * @param int|string $pk
     * @param string $adminName
     * @param string $app
     * @return bool
     */
    public static function softDelete(mixed $model, string $table, int|string $pk, string $adminName = '', string $app = 'admin'): bool
    {
        $table = self::safeTable($table);
        self::record($table, $pk, self::toArray($model), $app, $adminName !== '' ? $adminName : ((string) (fa_admin()['username'] ?? 'system')));
        if (is_object($model) && method_exists($model, 'delete')) {
            return (bool) $model->delete();
        }
        return Db::table($table)->where(self::pkField($table), '=', $pk)->delete() > 0;
    }

    /**
     * 记录一条回收站数据
     * @param string $table
     * @param int|string $pk
     * @param array $data
     * @param string $app
     * @param string $adminName
     * @return int
     */
    public static function record(string $table, int|string $pk, array $data, string $app = 'admin', string $adminName = 'system'): int
    {
        $admin = fa_admin();
        try {
            $row = Trash::create([
                'app'         => $app,
                'table_name'  => $table,
                'pk'          => (string) $pk,
                'data'        => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'admin_id'    => (int) ($admin['id'] ?? 0),
                'admin_name'  => (string) ($admin['username'] ?? $adminName),
                'is_restored' => 0,
                'restore_time' => 0,
                'create_time' => time(),
            ]);
            return (int) $row['id'];
        } catch (\Throwable $e) {
            try {
                \think\facade\Log::error('[freeadmin] trash record failed: ' . $e->getMessage());
            } catch (\Throwable $ignore) {
            }
            return 0;
        }
    }

    /**
     * 恢复一条数据
     * @param int $trashId
     * @return bool
     */
    public static function restore(int $trashId): bool
    {
        $row = Trash::find($trashId);
        if ($row === null) {
            throw new ApiException(1, '回收站记录不存在');
        }
        if ((int) $row['is_restored'] === 1) {
            throw new ApiException(1, '该数据已恢复');
        }

        $table = self::safeTable((string) $row['table_name']);
        // 模型读取器已将 data 转为数组，此处兼容数组与 JSON 文本两种形态
        $raw   = $row['data'];
        $data  = is_array($raw) ? $raw : fa_json_decode((string) $raw);
        $pk    = (string) $row['pk'];

        unset($data['__trash_id']);
        $pkField = self::pkField($table);
        // 快照可能含有追加字段（如 status_text），按真实表字段过滤并转换类型后再写库
        $meta    = self::columnMeta($table);
        $columns = array_keys($meta);
        if ($columns !== []) {
            $data = array_intersect_key($data, array_flip($columns));
        }
        $data = self::castData($data, $meta);
        if ($data === []) {
            throw new ApiException(1, '原始数据缺失，无法恢复');
        }
        $data[$pkField] = is_numeric($pk) ? (int) $pk : $pk;

        Db::transaction(function () use ($table, $data, $pkField, $pk, $row, $columns, $meta) {
            $softDel = $columns === [] || in_array('delete_time', $columns, true);
            $exists  = Db::table($table)->where($pkField, '=', $pk)->find();
            if ($exists !== null) {
                // 主键仍占用（此前为软删除）：还原数据并把 delete_time 置空
                unset($data[$pkField]);
                if ($softDel) {
                    $data['delete_time'] = self::emptyTime($meta['delete_time'] ?? null);
                }
                if ($columns === [] || in_array('update_time', $columns, true)) {
                    $data['update_time'] = time();
                }
                Db::table($table)->where($pkField, '=', $pk)->update($data);
            } else {
                if ($softDel) {
                    $data['delete_time'] = self::emptyTime($meta['delete_time'] ?? null);
                }
                Db::table($table)->insert($data);
            }
            $row->save(['is_restored' => 1, 'restore_time' => time()]);
        });

        return true;
    }

    /**
     * 彻底删除（物理删除数据 + 删除回收站记录）
     * @param int $trashId
     * @return bool
     */
    public static function destroy(int $trashId): bool
    {
        $row = Trash::find($trashId);
        if ($row === null) {
            throw new ApiException(1, '回收站记录不存在');
        }
        $table   = self::safeTable((string) $row['table_name']);
        $pkField = self::pkField($table);
        $pk      = (string) $row['pk'];

        Db::transaction(function () use ($table, $pkField, $pk, $row) {
            Db::table($table)->where($pkField, '=', $pk)->delete();
            $row->delete();
        });
        return true;
    }

    /**
     * 清空某张表的回收站记录（不删除业务数据）
     * @param string $table
     * @return int
     */
    public static function clear(string $table): int
    {
        $table = self::safeTable($table);
        return Trash::where('table_name', '=', $table)->delete(true);
    }

    /**
     * 表名安全校验：正则 + 白名单 + 当前库存在性
     * @param string $table
     * @return string 合法的真实表名
     */
    public static function safeTable(string $table): string
    {
        $table = strtolower(trim($table));
        // 允许传入不带前缀的表名（如 config），统一补全为真实表名
        $prefix = (string) Config::get('database.connections.' . Config::get('database.default', 'mysql') . '.prefix', 'fa_');
        if ($table !== '' && $prefix !== '' && !str_starts_with($table, $prefix)) {
            $table = fa_table_name($table);
        }
        if (!preg_match(self::tableRegex(), $table)) {
            throw new ApiException(1, '非法数据表名：' . $table);
        }
        // 允许回收站表白名单（config）之外，凡当前库真实存在的 fa_ 表均可恢复
        $allow = array_map(fn($t) => fa_table_name((string) $t), (array) Config::get('freeadmin.trash.tables', []));
        if (!in_array($table, $allow, true) && !fa_table_exists($table)) {
            throw new ApiException(1, '数据表不存在或不允许进入回收站');
        }
        return $table;
    }

    /**
     * 取表全部字段（用于还原时过滤非表字段）
     * @param string $table
     * @return array<int,string>
     */
    public static function columns(string $table): array
    {
        return array_keys(self::columnMeta($table));
    }

    /**
     * 表字段元信息（真实类型 + 是否可空）
     * 模型读取器会把 int 时间戳格式化成日期字符串，还原时必须按列类型回写
     * @param string $table
     * @return array<string,array{type:string,nullable:bool}>
     */
    public static function columnMeta(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $meta = [];
        try {
            foreach (Db::query('show columns from `' . $table . '`') as $column) {
                $name = (string) ($column['Field'] ?? '');
                if ($name === '') {
                    continue;
                }
                $meta[$name] = [
                    'type'     => strtolower((string) ($column['Type'] ?? '')),
                    'nullable' => strtoupper((string) ($column['Null'] ?? 'NO')) === 'YES',
                ];
            }
        } catch (\Throwable $e) {
            // 探测失败返回空数组，调用方据此跳过过滤与类型转换
            return $cache[$table] = [];
        }
        return $cache[$table] = $meta;
    }

    /**
     * 按列类型转换数据（数值列收到日期字符串会被 MySQL 判为 Data truncated）
     * @param array $data
     * @param array<string,array{type:string,nullable:bool}> $meta
     * @return array
     */
    protected static function castData(array $data, array $meta): array
    {
        if ($meta === []) {
            return $data;
        }
        foreach ($data as $field => $value) {
            if (!isset($meta[$field]) || $value === null) {
                continue;
            }
            $type     = (string) $meta[$field]['type'];
            $nullable = (bool) $meta[$field]['nullable'];
            if (is_array($value)) {
                $value = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_bool($value)) {
                $value = $value ? 1 : 0;
            }

            if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/', $type)) {
                if (is_numeric($value)) {
                    $value = (int) $value;
                } else {
                    $ts    = strtotime((string) $value);
                    $value = $ts === false ? ($nullable ? null : 0) : $ts;
                }
            } elseif (preg_match('/^(decimal|float|double)/', $type)) {
                $value = is_numeric($value) ? (float) $value : 0.0;
            } elseif (preg_match('/^(datetime|timestamp)/', $type)) {
                if (is_numeric($value)) {
                    $ts    = (int) $value;
                    $value = $ts > 0 ? date('Y-m-d H:i:s', $ts) : ($nullable ? null : '1970-01-01 00:00:00');
                } else {
                    $value = trim((string) $value);
                    if ($value === '') {
                        $value = $nullable ? null : '1970-01-01 00:00:00';
                    }
                }
            } elseif ($type === 'date') {
                $ts = is_numeric($value) ? (int) $value : (strtotime((string) $value) ?: 0);
                $value = $ts > 0 ? date('Y-m-d', $ts) : ($nullable ? null : '1970-01-01');
            } elseif ($type === 'time') {
                $ts = is_numeric($value) ? (int) $value : (strtotime((string) $value) ?: 0);
                $value = $ts > 0 ? date('H:i:s', $ts) : '00:00:00';
            } elseif (is_scalar($value)) {
                $value = (string) $value;
            }
            $data[$field] = $value;
        }
        return $data;
    }

    /**
     * 软删除标记的“未删除”取值（整型列不能写 NULL 时用 0）
     * @param array{type:string,nullable:bool}|null $meta
     * @return int|null
     */
    protected static function emptyTime(?array $meta): ?int
    {
        if ($meta === null) {
            return null;
        }
        if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/', (string) $meta['type'])) {
            return $meta['nullable'] ? null : 0;
        }
        return null;
    }

    /**
     * 取表主键字段（系统表统一 id，业务表探测真实主键）
     * @param string $table
     * @return string
     */
    public static function pkField(string $table): string
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $pk = 'id';
        try {
            foreach (Db::query('show columns from `' . $table . '`') as $column) {
                $name = (string) ($column['Field'] ?? '');
                if (($column['Key'] ?? '') === 'PRI' && $name !== '') {
                    $pk = $name;
                    break;
                }
            }
        } catch (\Throwable $e) {
            // 探测失败按系统约定使用 id
        }
        return $cache[$table] = $pk;
    }

    /**
     * 可进入回收站的表列表（用于筛选下拉）
     * @return array
     */
    public static function tables(): array
    {
        $tables = [];
        foreach ((array) Config::get('freeadmin.trash.tables', []) as $name) {
            $real = fa_table_name((string) $name);
            if (fa_table_exists($real)) {
                $tables[] = $real;
            }
        }
        // 追加回收站记录中出现过的业务表，保证历史数据可被筛选
        foreach (Trash::distinct(true)->field('table_name')->select() as $row) {
            $real = (string) $row['table_name'];
            if (!in_array($real, $tables, true) && preg_match(self::tableRegex(), $real)) {
                $tables[] = $real;
            }
        }
        return $tables;
    }

    /**
     * 数据摘要（列表展示，最多 120 字）
     * @param array $data
     * @return string
     */
    public static function summary(array $data): string
    {
        $pick = [];
        foreach (['username', 'name', 'title', 'code', 'label', 'nickname', 'origin_name'] as $key) {
            if (isset($data[$key]) && !is_array($data[$key]) && (string) $data[$key] !== '') {
                $pick[] = $key . '=' . $data[$key];
            }
        }
        $text = $pick === [] ? json_encode($data, JSON_UNESCAPED_UNICODE) : implode(' ', $pick);
        return mb_substr((string) $text, 0, 120);
    }

    /**
     * 统一转数组
     * @param mixed $row
     * @return array
     */
    protected static function toArray(mixed $row): array
    {
        if (is_object($row) && method_exists($row, 'toArray')) {
            return $row->toArray();
        }
        return is_array($row) ? $row : [];
    }
}
