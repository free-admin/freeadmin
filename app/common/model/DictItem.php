<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据字典项模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 字典项（fa_dict_item）
 */
class DictItem extends BaseModel
{
    /** 数据表名 */
    protected $name = 'dict_item';

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'      => 'integer',
        'type_id' => 'integer',
        'sort'    => 'integer',
        'status'  => 'integer',
    ];

    /**
     * 关联字典类型
     * @return \think\model\relation\BelongsTo
     */
    public function type(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(DictType::class, 'type_id');
    }

    /**
     * 搜索器：字典类型 ID
     */
    public function searchTypeIdAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('type_id', '=', (int) $value);
        }
    }

    /**
     * 搜索器：标签关键词
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('label', 'like', $keyword)->whereOr('value', 'like', $keyword);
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
