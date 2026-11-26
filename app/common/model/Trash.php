<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 回收站模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 回收站（fa_trash）
 * 软删除时把原始数据 JSON 快照写入本表，支持恢复与彻底删除
 */
class Trash extends BaseModel
{
    /** 数据表名 */
    protected $name = 'trash';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'           => 'integer',
        'admin_id'     => 'integer',
        'is_restored'  => 'integer',
        'restore_time' => 'integer',
    ];

    /**
     * 原始数据读取器：JSON → 数组
     */
    public function getDataAttr(mixed $value, array $data): array
    {
        return self::parseJson($value);
    }

    /**
     * 原始数据写入器：数组 → JSON
     */
    public function setDataAttr(mixed $value): string
    {
        return self::toJsonString($value);
    }

    /**
     * 是否已恢复文本
     */
    public function getRestoredTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['is_restored'] ?? 0) === 1 ? '已恢复' : '未恢复';
    }

    /**
     * 时间文本
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
    }

    /**
     * 恢复时间文本
     */
    public function getRestoreTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['restore_time'] ?? 0));
    }

    /**
     * 搜索器：应用
     */
    public function searchAppAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('app', '=', (string) $value);
        }
    }

    /**
     * 搜索器：数据表名
     */
    public function searchTableNameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('table_name', '=', (string) $value);
        }
    }

    /**
     * 搜索器：是否已恢复
     */
    public function searchIsRestoredAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('is_restored', '=', (int) $value);
        }
    }

    /**
     * 搜索器：关键词（表名 / 删除人）
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('table_name', 'like', $keyword)->whereOr('admin_name', 'like', $keyword);
            });
        }
    }
}
