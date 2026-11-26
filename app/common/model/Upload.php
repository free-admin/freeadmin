<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 上传记录模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 上传记录（fa_upload）
 * 说明：只追加，不更新；storage 记录实际存储驱动（local / oss）
 */
class Upload extends BaseModel
{
    /** 数据表名 */
    protected $name = 'upload';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除（删除即物理删除 + 删记录） */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'        => 'integer',
        'admin_id'  => 'integer',
        'size'      => 'integer',
        'create_time' => 'integer',
    ];

    /**
     * 文件大小可读文本
     */
    public function getSizeTextAttr(mixed $value, array $data): string
    {
        $size = (int) ($data['size'] ?? 0);
        if ($size < 1024) {
            return $size . ' B';
        }
        if ($size < 1048576) {
            return round($size / 1024, 1) . ' KB';
        }
        if ($size < 1073741824) {
            return round($size / 1048576, 2) . ' MB';
        }
        return round($size / 1073741824, 2) . ' GB';
    }

    /**
     * 时间文本
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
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
     * 搜索器：模块
     */
    public function searchModuleAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('module', '=', (string) $value);
        }
    }

    /**
     * 搜索器：后缀
     */
    public function searchExtAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('ext', '=', strtolower((string) $value));
        }
    }

    /**
     * 搜索器：原文件名关键词
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('origin_name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }
}
