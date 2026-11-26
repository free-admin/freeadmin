<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 请求日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 接口日志（fa_api_log）
 * 只追加：记录 client_id、调用的 api、方法、脱敏参数、IP、耗时、是否加密
 */
class ApiLog extends BaseModel
{
    /** 数据表名 */
    protected $name = 'api_log';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'code'        => 'integer',
        'is_encrypt'  => 'integer',
        'duration'    => 'integer',
        'create_time' => 'integer',
    ];

    /**
     * 请求参数读取器
     */
    public function getParamsAttr(mixed $value, array $data): array
    {
        return self::parseJson($value);
    }

    /**
     * 请求参数写入器
     */
    public function setParamsAttr(mixed $value): string
    {
        return self::toJsonString($value);
    }

    /**
     * 加密标识文本
     */
    public function getEncryptTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['is_encrypt'] ?? 0) === 1 ? '加密' : '明文';
    }

    /**
     * 时间文本
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
    }

    /**
     * 搜索器：客户端标识
     */
    public function searchClientIdAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('client_id', '=', (string) $value);
        }
    }

    /**
     * 搜索器：接口路径
     */
    public function searchApiAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('api', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：是否加密
     */
    public function searchIsEncryptAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('is_encrypt', '=', (int) $value);
        }
    }

    /**
     * 搜索器：时间区间
     */
    public function searchCreateTimeAttr($query, mixed $value, mixed $data): void
    {
        if (!empty($data['start_time']) || !empty($data['end_time'])) {
            $start = !empty($data['start_time']) ? strtotime((string) $data['start_time'] . ' 00:00:00') : time() - 86400;
            $end   = !empty($data['end_time']) ? strtotime((string) $data['end_time'] . ' 23:59:59') : time();
            $query->whereBetweenTime('create_time', $start, $end);
        }
    }
}
