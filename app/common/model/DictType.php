<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据字典类型模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 字典类型（fa_dict_type）
 */
class DictType extends BaseModel
{
    /** 数据表名 */
    protected $name = 'dict_type';

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'     => 'integer',
        'status' => 'integer',
    ];

    /**
     * 关联字典项
     * @return \think\model\relation\HasMany
     */
    public function items(): \think\model\relation\HasMany
    {
        return $this->hasMany(DictItem::class, 'type_id')->order('sort asc, id asc');
    }

    /**
     * 搜索器：类型名称或标识
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', $keyword)->whereOr('code', 'like', $keyword);
            });
        }
    }

    /**
     * 搜索器：状态
     */
    public function searchStatusAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('status', '=', (int) $value);
        }
    }
}
