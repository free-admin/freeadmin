<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 操作日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 操作日志（fa_log）
 * 只追加、不更新：因此关闭 update_time，仅保留 create_time
 */
class Log extends BaseModel
{
    /** 数据表名 */
    protected $name = 'log';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'         => 'integer',
        'admin_id'   => 'integer',
        'code'       => 'integer',
        'duration'   => 'integer',
        'create_time' => 'integer',
    ];

    /**
     * 请求参数读取器：JSON 字符串 → 数组（便于详情弹窗直接展示）
     * @param mixed $value
     * @param array $data
     * @return array
     */
    public function getParamsAttr(mixed $value, array $data): array
    {
        return self::parseJson($value);
    }

    /**
     * 请求参数写入器：数组 → JSON 字符串
     * @param mixed $value
     * @return string
     */
    public function setParamsAttr(mixed $value): string
    {
        return self::toJsonString($value);
    }

    /**
     * 时间文本读取器
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
    }

    /**
     * 搜索器：管理员名称
     */
    public function searchAdminNameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('admin_name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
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
     * 搜索器：控制器
     */
    public function searchControllerAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('controller', '=', (string) $value);
        }
    }

    /**
     * 搜索器：关键词（标题 / URL / IP）
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', $keyword)
                    ->whereOr('url', 'like', $keyword)
                    ->whereOr('ip', 'like', $keyword);
            });
        }
    }

    /**
     * 搜索器：时间区间（前端传 start_time / end_time 日期字符串）
     */
    public function searchCreateTimeAttr($query, mixed $value, mixed $data): void
    {
        if (!empty($data['start_time']) || !empty($data['end_time'])) {
            $start = !empty($data['start_time']) ? strtotime((string) $data['start_time'] . ' 00:00:00') : 0;
            $end   = !empty($data['end_time']) ? strtotime((string) $data['end_time'] . ' 23:59:59') : time();
            $query->whereBetweenTime('create_time', $start ?: time() - 86400, $end ?: time());
        }
    }
}
