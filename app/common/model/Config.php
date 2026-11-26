<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统配置模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 系统配置项（fa_config）
 * type：text / textarea / number / switch / select / image / file / radio / checkbox
 * options：select/radio/checkbox 使用 JSON 字符串存储选项
 */
class Config extends BaseModel
{
    /** 数据表名 */
    protected $name = 'config';

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'       => 'integer',
        'group_id' => 'integer',
        'sort'     => 'integer',
    ];

    /**
     * options 读取器：JSON 字符串 → 数组
     * @param mixed $value
     * @param array $data
     * @return array
     */
    public function getOptionsAttr(mixed $value, array $data): array
    {
        return self::parseJson($value);
    }

    /**
     * options 写入器：数组 → JSON 字符串
     * @param mixed $value
     * @return string
     */
    public function setOptionsAttr(mixed $value): string
    {
        return self::toJsonString($value);
    }

    /**
     * 搜索器：配置分组
     */
    public function searchGroupIdAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('group_id', '=', (int) $value);
        }
    }

    /**
     * 搜索器：标识或标题关键词
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('code', 'like', $keyword)->whereOr('title', 'like', $keyword);
            });
        }
    }
}
