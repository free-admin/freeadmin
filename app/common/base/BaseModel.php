<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 模型基类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\base;

use think\Model;

/**
 * 模型基类
 * 统一约定：
 * 1) 时间戳字段 int 类型：create_time / update_time
 * 2) 软删除由各模型 use SoftDelete 自行启用，基类不强制
 * 3) 提供通用搜索条件构造、JSON 字段读写辅助
 */
abstract class BaseModel extends Model
{
    /** 自动写入时间戳，输出 int */
    protected $autoWriteTimestamp = 'int';

    /** 创建时间字段 */
    protected $createTime = 'create_time';

    /** 更新时间字段 */
    protected $updateTime = 'update_time';

    /** 软删除字段（未 use SoftDelete 时无效） */
    protected $deleteTime = 'delete_time';

    /** 默认软删除值 */
    protected $defaultSoftDelete = null;

    /** 输出时隐藏的敏感字段，子类覆盖 */
    protected $hidden = ['password', 'salt'];

    /**
     * JSON 字段安全解析
     * @param mixed $value 数据库中的字符串
     * @return array
     */
    public static function parseJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $data = json_decode($value, true);
        return is_array($data) ? $data : [];
    }

    /**
     * JSON 字段序列化（写入数据库前调用）
     * @param mixed $value
     * @return string
     */
    public static function toJsonString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        return (string) json_encode($value ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 通用查询条件构造
     * 条件格式：[字段, 操作符, 值]，操作符支持 eq/neq/like/in/gte/lte/between
     * @param \think\db\Query|\think\Model $query 查询对象
     * @param array                        $where 条件数组
     * @return void
     */
    public static function applyWhere(mixed $query, array $where): void
    {
        foreach ($where as $item) {
            if (count($item) < 3) {
                continue;
            }
            [$field, $op, $value] = $item;
            // 空值条件直接跳过，避免生成无意义 SQL
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            switch ($op) {
                case 'eq':
                    $query->where($field, '=', $value);
                    break;
                case 'neq':
                    $query->where($field, '<>', $value);
                    break;
                case 'like':
                    $query->where($field, 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
                    break;
                case 'in':
                    $query->where($field, 'in', (array) $value);
                    break;
                case 'gte':
                    $query->where($field, '>=', $value);
                    break;
                case 'lte':
                    $query->where($field, '<=', $value);
                    break;
                case 'between':
                    $query->whereBetweenTime($field, (int) ($value[0] ?? 0), (int) ($value[1] ?? time()));
                    break;
            }
        }
    }

    /**
     * status 字段文本读取器（各模型自动继承，字段存在即生效）
     * @param mixed $value
     * @param array $data
     * @return string
     */
    public function getStatusTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['status'] ?? 0) === 1 ? '启用' : '禁用';
    }
}
