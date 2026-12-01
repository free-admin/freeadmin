<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 多表联查配置服务（代码生成 / 接口生成共用）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * 多表联查配置服务
 *
 * 统一配置结构（后台生成弹窗与命令行 --joins 共用）：
 * {
 *   "enabled": 1,
 *   "tables": [
 *     {
 *       "table": "fa_category",          // 联查表（含前缀，未带前缀时自动补）
 *       "type": "left",                  // left / inner
 *       "main_field": "category_id",     // 主表关联字段
 *       "join_field": "id",              // 联查表关联字段
 *       "fields": [                      // 需要输出的联查字段
 *         {"name": "name", "search": "like"},
 *         {"name": "status", "search": "equal"}
 *       ]
 *     }
 *   ]
 * }
 *
 * 约定：
 *   主表固定别名 t，联查表依次为 j1、j2……（最多 5 张）
 *   联查字段输出列名固定为 {别名}_{字段名}，如 j1_name
 *   联查字段只读：只参与列表、搜索、排序、导出与 API 输出，不进入表单、保存与验证
 */
class JoinConfigService
{
    /** 最多联查表数量 */
    public const MAX_TABLES = 5;

    /** 允许的联查方式 */
    public const TYPES = ['left', 'inner'];

    /** 允许的联查字段搜索方式 */
    public const SEARCHES = ['none', 'like', 'equal', 'range'];

    /**
     * 解析并校验联查配置
     * @param mixed  $input      JSON 字符串 / 数组 / ['enabled'=>1,'tables'=>[...]]
     * @param string $mainTable  主表（含前缀）
     * @return array{enabled:bool,tables:array<int,array>}
     * @throws \InvalidArgumentException
     */
    public static function normalize(mixed $input, string $mainTable): array
    {
        if (is_string($input)) {
            $input = trim($input);
            if ($input === '') {
                return self::empty();
            }
            $decoded = json_decode($input, true);
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('联查配置必须是合法的 JSON');
            }
            $input = $decoded;
        }
        if (!is_array($input)) {
            return self::empty();
        }

        $rows = isset($input['tables']) && is_array($input['tables']) ? $input['tables'] : $input;
        if ($rows === []) {
            return self::empty();
        }
        if (count($rows) > self::MAX_TABLES) {
            throw new \InvalidArgumentException('最多支持 ' . self::MAX_TABLES . ' 张联查表');
        }

        $mainColumns = self::columnMap($mainTable);
        if ($mainColumns === []) {
            throw new \InvalidArgumentException('主表不存在或无字段：' . $mainTable);
        }
        $prefix   = self::tablePrefix();
        $usedAs   = array_fill_keys(array_keys($mainColumns), true);
        $tables   = [];
        $index    = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $index++;
            if ($index > self::MAX_TABLES) {
                throw new \InvalidArgumentException('最多支持 ' . self::MAX_TABLES . ' 张联查表');
            }

            $table = strtolower(trim((string) ($row['table'] ?? '')));
            if ($table === '' || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
                throw new \InvalidArgumentException('第 ' . $index . ' 张联查表名不合法');
            }
            if ($prefix !== '' && !str_starts_with($table, $prefix)) {
                $table = $prefix . $table;
            }
            if ($table === $mainTable) {
                throw new \InvalidArgumentException('联查表不能与主表相同：' . $table);
            }
            $columns = self::columnMap($table);
            if ($columns === []) {
                throw new \InvalidArgumentException('联查表不存在或无字段：' . $table);
            }
            $short = $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;
            $alias = 'j' . $index;
            $pk    = TableSchemaService::primaryKey(TableSchemaService::columns($table));

            // 联查方式
            $type = strtolower(trim((string) ($row['type'] ?? 'left')));
            if (!in_array($type, self::TYPES, true)) {
                $type = 'left';
            }

            // 主表关联字段：未指定时按 {联查表名}_id / {联查表名}id 自动探测
            $mainField = trim((string) ($row['main_field'] ?? ''));
            if ($mainField === '') {
                $mainField = self::guessMainField($short, $mainColumns);
            }
            if ($mainField === '' || !isset($mainColumns[$mainField])) {
                throw new \InvalidArgumentException('联查表 ' . $table . ' 未指定有效的主表关联字段（main_field）');
            }

            // 联查表关联字段：默认联查表主键
            $joinField = trim((string) ($row['join_field'] ?? '')) ?: $pk;
            if (!isset($columns[$joinField])) {
                throw new \InvalidArgumentException('联查表 ' . $table . ' 不存在字段：' . $joinField);
            }

            $fields = self::parseFields($row['fields'] ?? [], $columns, $table, $alias, $pk, $usedAs);
            if ($fields === []) {
                throw new \InvalidArgumentException('联查表 ' . $table . ' 至少选择一个输出字段');
            }

            $tables[] = [
                'table'      => $table,
                'short'      => $short,
                'alias'      => $alias,
                'type'       => $type,
                'main_field' => $mainField,
                'join_field' => $joinField,
                'pk'         => $pk,
                'soft_delete' => isset($columns['delete_time']),
                'fields'     => $fields,
            ];
        }

        if ($tables === []) {
            return self::empty();
        }

        return ['enabled' => true, 'tables' => $tables];
    }

    /**
     * 空配置
     * @return array{enabled:bool,tables:array}
     */
    public static function empty(): array
    {
        return ['enabled' => false, 'tables' => []];
    }

    /**
     * 配置是否启用
     * @param array $config
     * @return bool
     */
    public static function enabled(array $config): bool
    {
        return !empty($config['enabled']) && !empty($config['tables']);
    }

    /**
     * 导出为可再次解析的原始配置（供后台表单回填与 --joins 传参）
     * @param array $config normalize() 结果
     * @return array{enabled:int,tables:array<int,array>}
     */
    public static function export(array $config): array
    {
        if (!self::enabled($config)) {
            return ['enabled' => 0, 'tables' => []];
        }
        $tables = [];
        foreach ($config['tables'] as $table) {
            $fields = [];
            foreach ((array) ($table['fields'] ?? []) as $field) {
                $fields[] = [
                    'name'   => (string) ($field['name'] ?? ''),
                    'search' => (string) ($field['search'] ?? 'none'),
                ];
            }
            $tables[] = [
                'table'      => (string) ($table['table'] ?? ''),
                'type'       => (string) ($table['type'] ?? 'left'),
                'main_field' => (string) ($table['main_field'] ?? ''),
                'join_field' => (string) ($table['join_field'] ?? ''),
                'fields'     => $fields,
            ];
        }

        return ['enabled' => 1, 'tables' => $tables];
    }

    /**
     * 解析联查字段选择
     * 支持 ["name","title"] 与 [{"name":"name","search":"like"}] 两种写法
     * @param mixed  $input      字段配置
     * @param array  $columns    联查表字段（名称 => FULL COLUMNS 行）
     * @param string $table      联查表
     * @param string $alias      联查别名
     * @param string $pk         联查表主键
     * @param array  $usedAs     已占用输出列名（按引用更新）
     * @return array<int,array>
     */
    protected static function parseFields(mixed $input, array $columns, string $table, string $alias, string $pk, array &$usedAs): array
    {
        if (!is_array($input)) {
            $input = [];
        }
        if ($input === []) {
            $input = self::defaultFieldNames($columns, $pk);
        }

        $fields = [];
        $seen   = [];
        foreach ($input as $key => $item) {
            $name   = '';
            $search = 'none';
            if (is_string($item)) {
                // ["name", "title"] 或 ["name" => "like"]
                $name = is_string($key) && $key !== '' ? $key : $item;
                if (is_string($key) && $key !== '' && in_array($item, self::SEARCHES, true)) {
                    $search = $item;
                }
            } elseif (is_array($item)) {
                $name   = trim((string) ($item['name'] ?? (is_string($key) ? $key : '')));
                $search = strtolower(trim((string) ($item['search'] ?? 'none')));
            }
            $name = trim((string) $name);
            if ($name === '' || isset($seen[$name]) || !isset($columns[$name])) {
                continue;
            }
            if ($name === 'delete_time' || TableSchemaService::isSensitive($name)) {
                continue;
            }
            $seen[$name] = true;
            if (!in_array($search, self::SEARCHES, true)) {
                $search = 'none';
            }

            $as = $alias . '_' . $name;
            if (isset($usedAs[$as])) {
                throw new \InvalidArgumentException('联查字段输出名冲突：' . $as . '，请调整主表或联查字段');
            }
            $usedAs[$as] = true;

            $analyzed = TableSchemaService::analyze([$columns[$name]], $pk);
            $meta     = $analyzed[$name] ?? null;
            if ($meta === null) {
                continue;
            }

            $fields[] = [
                'name'      => $name,
                'as'        => $as,
                'title'     => $meta['comment'],
                'db_type'   => $meta['db_type'],
                'length'    => $meta['length'],
                'is_int_time' => $meta['is_int_time'],
                'component' => $meta['component'],
                'options'   => $meta['options'],
                'dict'      => $meta['dict'],
                'search'    => $search,
                'sort'      => count($fields),
            ];
        }

        return $fields;
    }

    /**
     * 猜测主表关联字段：{联查表短名}_id / {联查表短名}id / {单数}_id
     * @param string $joinShort   联查表去前缀短名
     * @param array  $mainColumns 主表字段（名称 => FULL COLUMNS 行）
     * @return string 未匹配返回空串
     */
    public static function guessMainField(string $joinShort, array $mainColumns): string
    {
        foreach ([$joinShort . '_id', $joinShort . 'id', self::singular($joinShort) . '_id'] as $guess) {
            if (isset($mainColumns[$guess])) {
                return $guess;
            }
        }

        return '';
    }

    /**
     * 默认联查字段：主键 + 首个文本字段（如 name/title）
     * @param array  $columns
     * @param string $pk
     * @return array<string>
     */
    public static function defaultFieldNames(array $columns, string $pk): array
    {
        $names = [];
        if (isset($columns[$pk])) {
            $names[] = $pk;
        }
        foreach ($columns as $name => $row) {
            if ($name === $pk || $name === 'delete_time' || TableSchemaService::isSensitive($name)) {
                continue;
            }
            $type = strtolower((string) ($row['Type'] ?? ''));
            if (str_starts_with($type, 'varchar') || str_starts_with($type, 'char')) {
                $names[] = $name;
                break;
            }
        }

        return $names;
    }

    /**
     * 联查表字段清单（供后台联查配置界面使用）
     * @param string $table 含前缀表名
     * @return array<int,array>
     */
    public static function tableFields(string $table): array
    {
        $columns = TableSchemaService::columns($table);
        if ($columns === []) {
            return [];
        }
        $pk    = TableSchemaService::primaryKey($columns);
        $list  = [];
        foreach (TableSchemaService::analyze($columns, $pk) as $field) {
            $list[] = [
                'name'      => $field['name'],
                'title'     => $field['comment'],
                'type'      => $field['db_type'],
                'is_pk'     => $field['is_pk'] ? 1 : 0,
                'is_system' => $field['is_system'] ? 1 : 0,
                'is_int_time' => $field['is_int_time'] ? 1 : 0,
                'component' => $field['component'],
                'options'   => $field['options'],
                'dict'      => $field['dict'],
                'sensitive' => TableSchemaService::isSensitive($field['name']) ? 1 : 0,
            ];
        }

        return $list;
    }

    /**
     * 字段名 => SHOW FULL COLUMNS 行
     * @param string $table
     * @return array<string,array>
     */
    protected static function columnMap(string $table): array
    {
        $map = [];
        foreach (TableSchemaService::columns($table) as $row) {
            $name = (string) ($row['Field'] ?? '');
            if ($name !== '') {
                $map[$name] = $row;
            }
        }

        return $map;
    }

    /**
     * 当前连接表前缀
     * @return string
     */
    public static function tablePrefix(): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');

        return $prefix === '' ? 'fa_' : $prefix;
    }

    /**
     * 表名转单数猜测（categories => category，仅用于关联字段探测）
     * @param string $short
     * @return string
     */
    protected static function singular(string $short): string
    {
        if (str_ends_with($short, 'ies')) {
            return substr($short, 0, -3) . 'y';
        }
        if (str_ends_with($short, 's')) {
            return substr($short, 0, -1);
        }

        return $short;
    }
}
