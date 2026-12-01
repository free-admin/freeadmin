<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据表结构服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use think\facade\Db;

/**
 * 数据表结构服务
 * 1) 读取 SHOW FULL COLUMNS，探测主键
 * 2) 按字段类型 / 注释推断默认控件、校验规则与搜索方式
 * 3) 为后台字段配置界面输出默认配置
 * 代码生成命令与 Build 控制器共用本服务，保证界面默认值与生成结果一致
 */
class TableSchemaService
{
    /** 敏感字段（默认不进入表单与列表） */
    public const SENSITIVE = [
        'password', 'passwd', 'salt', 'token', 'secret', 'access_token', 'refresh_token',
    ];

    /** 字段配置支持的控件类型 */
    public const COMPONENTS = [
        'text', 'textarea', 'editor', 'json', 'number', 'switch',
        'select', 'radio', 'checkbox', 'image', 'images', 'file',
        'date', 'datetime', 'time',
    ];

    /** 可精确匹配的控件 */
    public const CHOICE_COMPONENTS = ['select', 'radio', 'checkbox', 'switch'];

    /**
     * 读取表字段（SHOW FULL COLUMNS）
     * @param string $table 含前缀的完整表名
     * @return array
     */
    public static function columns(string $table): array
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1) {
            return [];
        }
        try {
            return (array) Db::query('show full columns from `' . $table . '`');
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 主键探测：优先自增主键，其次 Key=PRI
     * @param array $rows
     * @return string
     */
    public static function primaryKey(array $rows): string
    {
        $autoInc = '';
        $primary = '';
        foreach ($rows as $row) {
            $field = (string) $row['Field'];
            if ($autoInc === '' && str_contains(strtolower((string) ($row['Extra'] ?? '')), 'auto_increment')) {
                $autoInc = $field;
            }
            if ($primary === '' && strtoupper((string) ($row['Key'] ?? '')) === 'PRI') {
                $primary = $field;
            }
        }

        return $autoInc !== '' ? $autoInc : ($primary !== '' ? $primary : (string) ($rows[0]['Field'] ?? 'id'));
    }

    /**
     * 分析全部字段
     * @param array  $rows
     * @param string $pk
     * @return array<string,array> 字段名 => 定义
     */
    public static function analyze(array $rows, string $pk): array
    {
        $fields = [];
        $index  = 0;
        foreach ($rows as $row) {
            $field = self::analyzeField($row, $pk, $index);
            if ($field !== null) {
                $fields[$field['name']] = $field;
                $index++;
            }
        }

        return $fields;
    }

    /**
     * 输出字段配置（后台字段配置界面的默认值）
     * @param array<string,array> $fields
     * @return array<int,array>
     */
    public static function config(array $fields): array
    {
        $list = [];
        foreach ($fields as $field) {
            $options = [];
            foreach ($field['options'] as $opt) {
                $options[] = ['value' => $opt['value'], 'label' => $opt['label']];
            }
            $optionText = $field['dict'] !== ''
                ? 'dict:' . $field['dict']
                : implode(',', array_map(
                    static fn(array $opt): string => $opt['value'] . '=' . $opt['label'],
                    $options
                ));

            $list[] = [
                'name'       => $field['name'],
                'type'       => self::displayType($field),
                'comment'    => $field['comment'],
                'title'      => $field['comment'],
                'component'  => $field['component'],
                'form'       => $field['form'] ? 1 : 0,
                'list'       => $field['list'] ? 1 : 0,
                'search'     => $field['search'],
                'require'    => in_array('require', $field['rules'], true) ? 1 : 0,
                'unique'     => $field['unique'] ? 1 : 0,
                'options'    => $options,
                'dict'       => $field['dict'],
                'option_text' => $optionText,
                'is_pk'      => $field['is_pk'] ? 1 : 0,
                'is_system'  => $field['is_system'] ? 1 : 0,
                'sort'       => $field['sort'],
            ];
        }

        return $list;
    }

    /**
     * 单字段分析：类型、组件、校验规则、搜索方式
     * @param array  $row
     * @param string $pk
     * @param int    $sort
     * @return array|null
     */
    protected static function analyzeField(array $row, string $pk, int $sort): ?array
    {
        $name     = (string) $row['Field'];
        $dbType   = strtolower((string) $row['Type']);
        $comment  = trim((string) ($row['Comment'] ?? ''));
        $nullable = strtoupper((string) ($row['Null'] ?? 'NO')) === 'YES';
        $default  = $row['Default'] ?? null;
        $key      = strtoupper((string) ($row['Key'] ?? ''));

        if (preg_match('/^([a-z]+)/', $dbType, $match) !== 1) {
            return null;
        }
        $base     = $match[1];
        $length   = preg_match('/\(\s*(\d+)/', $dbType, $lm) === 1 ? (int) $lm[1] : 0;
        $scale    = preg_match('/,\s*(\d+)/', $dbType, $sm) === 1 ? (int) $sm[1] : 0;
        $unsigned = str_contains($dbType, 'unsigned');

        $isPk      = $name === $pk;
        $isTime    = in_array($name, ['create_time', 'update_time', 'delete_time'], true);
        $isIntTime = !$isTime
            && in_array($base, ['int', 'bigint', 'mediumint', 'smallint'], true)
            && preg_match('/(_time|_date|_at)$/', $name) === 1;

        // 类型映射（模型 $type）
        $cast = match (true) {
            in_array($base, ['int', 'bigint', 'mediumint', 'smallint', 'tinyint'], true) => 'integer',
            in_array($base, ['decimal', 'float', 'double'], true) => 'float',
            $base === 'json' => 'json',
            in_array($base, ['datetime', 'timestamp'], true) => 'datetime',
            $base === 'date' => 'date',
            default => 'string',
        };

        $options = self::parseOptions($comment, $base);
        $dict    = self::parseDict($comment);

        // 组件与校验规则
        $component = 'text';
        $rules     = [];

        if (in_array($base, ['text', 'mediumtext', 'longtext', 'tinytext'], true) || $length > 255) {
            $component = 'textarea';
        }
        if ($base === 'json') {
            $component = 'json';
        }
        if ($isIntTime || in_array($base, ['datetime', 'timestamp', 'date', 'time'], true)) {
            $component = match ($base) {
                'date'  => 'date',
                'time'  => 'time',
                default => 'datetime',
            };
        }
        if (in_array($base, ['int', 'bigint', 'mediumint', 'smallint', 'year'], true)) {
            $component = $isIntTime ? 'datetime' : 'number';
        }
        if (in_array($base, ['decimal', 'float', 'double'], true)) {
            $component = 'number';
        }
        if (($base === 'tinyint' && $length === 1) || $base === 'boolean') {
            $component = 'switch';
        }
        if ($options !== []) {
            $component = 'select';
        }
        if ($dict !== '') {
            $component = 'select';
        }
        if ($comment !== '' && (str_contains($comment, '富文本') || str_contains($comment, '编辑器'))) {
            $component = 'editor';
        }
        if (preg_match('/(images|album|gallery|pics)$/i', $name) === 1) {
            $component = 'images';
        } elseif (preg_match('/(image|avatar|thumb|logo|cover|pic)$/i', $name) === 1) {
            $component = 'image';
        } elseif (preg_match('/(file|attach|attachment|excel|doc)$/i', $name) === 1) {
            $component = 'file';
        }

        // 验证规则
        $needRequire = !$nullable && !$isPk && !$isTime && $default === null && !in_array($component, ['switch'], true);
        if ($needRequire) {
            $rules[] = 'require';
        }
        switch (true) {
            case in_array($base, ['int', 'bigint', 'mediumint', 'smallint', 'year'], true):
                $rules[] = 'integer';
                if ($unsigned) {
                    $rules[] = 'egt:0';
                }
                break;
            case in_array($base, ['decimal', 'float', 'double'], true):
                $rules[] = 'float';
                if ($unsigned) {
                    $rules[] = 'egt:0';
                }
                break;
            case $base === 'boolean' || ($base === 'tinyint' && $length === 1):
                $rules[] = 'in:0,1';
                break;
            case in_array($base, ['datetime', 'timestamp', 'date'], true) || $isIntTime:
                $rules[] = 'date';
                break;
        }
        if (in_array($component, ['text', 'textarea'], true) && $length > 0) {
            $rules[] = 'max:' . $length;
        }
        if (preg_match('/邮箱|email/i', $comment . $name) === 1) {
            $rules[] = 'email';
        }
        if (preg_match('/手机|mobile|phone/i', $comment . $name) === 1) {
            $rules[] = 'mobile';
        }
        if ($options !== []) {
            $values = array_column($options, 'value');
            // tinyint(1) 已生成 in:0,1，注释解析出的枚举不重复追加规则
            $hasIn  = false;
            foreach ($rules as $rule) {
                if (str_starts_with($rule, 'in:')) {
                    $hasIn = true;
                    break;
                }
            }
            if (!$hasIn) {
                $rules[] = 'in:' . implode(',', $values);
            }
        }
        if ($key === 'UNI') {
            $rules[] = 'UNIQUE';
        }

        // 搜索方式
        $search = 'none';
        if (!$isPk && in_array($component, ['text', 'textarea'], true) && mb_strlen($comment) <= 12) {
            $search = 'like';
        }
        if (in_array($component, ['select', 'switch'], true) || $base === 'enum') {
            $search = 'equal';
        }
        if ($isIntTime || in_array($base, ['datetime', 'timestamp', 'date'], true)) {
            $search = 'range';
        }
        if (self::isSensitive($name)) {
            $search = 'none';
        }

        return [
            'name'        => $name,
            'comment'     => $comment !== '' ? $comment : $name,
            'db_type'     => $base,
            'length'      => $length,
            'scale'       => $scale,
            'unsigned'    => $unsigned,
            'nullable'    => $nullable,
            'default'     => $default,
            'is_pk'       => $isPk,
            'is_system'   => $isTime,
            'is_int_time' => $isIntTime,
            'unique'      => $key === 'UNI',
            'cast'        => $cast,
            'component'   => $component,
            'options'     => $options,
            'dict'        => $dict,
            'rules'       => $rules,
            'search'      => $search,
            'form'        => !$isPk && !$isTime && !self::isSensitive($name) && $name !== 'password',
            'list'        => !self::isSensitive($name),
            'hide_form'   => self::isSensitive($name),
            'sort'        => $sort,
        ];
    }

    /**
     * 是否敏感字段
     * @param string $name
     * @return bool
     */
    public static function isSensitive(string $name): bool
    {
        return in_array(strtolower($name), self::SENSITIVE, true);
    }

    /**
     * 从注释解析枚举：状态：1正常,0禁用
     * @param string $comment
     * @param string $base
     * @return array<int,array{value:string,label:string}>
     */
    public static function parseOptions(string $comment, string $base): array
    {
        if ($comment === '') {
            return [];
        }
        // 长注释多为业务说明，仅短注释做枚举解析（enum 类型除外）
        if (mb_strlen($comment) > 60 && $base !== 'enum') {
            return [];
        }
        if (!preg_match('/[：:]\s*([^：:]+)$/u', $comment, $match)) {
            return [];
        }
        $seg   = trim($match[1]);
        $items = preg_split('/[,，；\/|\s]+/u', $seg) ?: [];
        $opts  = [];
        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '' || preg_match('/^([0-9a-zA-Z_\-\.\+]+)\s*(.+)$/u', $item, $m) !== 1) {
                return [];
            }
            $opts[] = ['value' => $m[1], 'label' => trim($m[2])];
        }

        return count($opts) >= 2 ? $opts : [];
    }

    /**
     * 从注释解析字典绑定：字典:status 或 dict:status
     * @param string $comment
     * @return string
     */
    public static function parseDict(string $comment): string
    {
        if ($comment !== '' && preg_match('/(?:字典|dict)\s*[：:]\s*([a-zA-Z0-9_]+)/u', $comment, $match) === 1) {
            return $match[1];
        }

        return '';
    }

    /**
     * 字段类型展示（长度 + 无符号）
     * @param array $field
     * @return string
     */
    protected static function displayType(array $field): string
    {
        $type = $field['db_type'];
        if (in_array($field['db_type'], ['enum', 'set'], true)) {
            return $type . '（' . implode('/', array_column($field['options'], 'value')) . '）';
        }
        if ($field['length'] > 0) {
            $type .= '(' . $field['length'];
            if ($field['scale'] > 0) {
                $type .= ',' . $field['scale'];
            }
            $type .= ')';
        }
        if ($field['unsigned']) {
            $type .= ' unsigned';
        }

        return $type;
    }
}