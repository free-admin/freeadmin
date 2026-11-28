<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 主体绑定服务（应用主体：机构/企业等核心实体）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use think\facade\Db;
use think\facade\Session;

/**
 * 主体绑定服务
 * 1) 判断应用是否绑定主体表
 * 2) 计算当前登录管理员所属主体 ID（独立权限读独立管理员表；继承权限读映射表）
 * 3) 提供主体下拉选项与名称
 */
class SubjectService
{
    /**
     * 当前管理员在指定应用下绑定的主体 ID（0 表示未启用/未绑定）
     * @param string $app
     * @return int
     */
    public static function currentId(string $app): int
    {
        $profile = AppProfile::get($app);
        if (!$profile['subject']['enabled']) {
            return 0;
        }
        $admin = Session::get('admin');
        if (empty($admin['id'])) {
            return 0;
        }
        // 独立权限：主体 ID 直接存在独立管理员表（会话内）
        if ($profile['independent']) {
            return (string) ($admin['app'] ?? '') === $profile['name'] ? (int) ($admin['subject_id'] ?? 0) : 0;
        }
        // 继承权限：总后台管理员 → 应用主体映射表
        $table = $profile['auth']['admin_subject_table'];
        if (!self::tableExists($table)) {
            return 0;
        }
        $subjectId = Db::table($table)->where('admin_id', (int) $admin['id'])->value('subject_id');
        return (int) $subjectId;
    }

    /**
     * 主体下拉选项（[{id, name}]）
     * @param string $app
     * @param int    $limit
     * @return array<int,array{id:int,name:string}>
     */
    public static function options(string $app, int $limit = 500): array
    {
        $profile = AppProfile::get($app);
        if (!$profile['subject']['enabled'] || !self::tableExists($profile['subject']['table'])) {
            return [];
        }
        $pk    = $profile['subject']['pk'];
        $label = self::labelField($profile['subject']['table'], $pk);
        $rows  = Db::table($profile['subject']['table'])
            ->field($pk . ' AS id,' . $label . ' AS name')
            ->order($pk . ' asc')
            ->limit($limit)
            ->select()->toArray();
        $list = [];
        foreach ($rows as $row) {
            $list[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }
        return $list;
    }

    /**
     * 主体名称（按 ID）
     * @param string $app
     * @param int    $id
     * @return string
     */
    public static function label(string $app, int $id): string
    {
        if ($id <= 0) {
            return '';
        }
        $profile = AppProfile::get($app);
        if (!$profile['subject']['enabled'] || !self::tableExists($profile['subject']['table'])) {
            return '';
        }
        $pk    = $profile['subject']['pk'];
        $label = self::labelField($profile['subject']['table'], $pk);
        $value = Db::table($profile['subject']['table'])->where($pk, $id)->value($label);
        return (string) ($value ?? '');
    }

    /**
     * 主体显示字段：优先 name/title/username/realname，否则使用主键
     * @param string $table
     * @param string $pk
     * @return string
     */
    public static function labelField(string $table, string $pk): string
    {
        $columns = [];
        try {
            $columns = array_map(
                static fn(array $col): string => (string) ($col['Field'] ?? ''),
                Db::query('SHOW COLUMNS FROM ' . self::quoteName($table))
            );
        } catch (\Throwable $e) {
            $columns = [];
        }
        foreach (['name', 'title', 'username', 'realname', 'company', 'org_name'] as $field) {
            if (in_array($field, $columns, true)) {
                return $field;
            }
        }
        return $pk;
    }

    /**
     * 数据表是否存在
     * @param string $table
     * @return bool
     */
    public static function tableExists(string $table): bool
    {
        if ($table === '' || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return false;
        }
        try {
            return Db::query("SHOW TABLES LIKE '" . $table . "'") !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 反引号包裹表名（防注入，仅允许字母数字下划线）
     * @param string $table
     * @return string
     */
    protected static function quoteName(string $table): string
    {
        return '`' . preg_replace('/[^A-Za-z0-9_]/', '', $table) . '`';
    }
}
