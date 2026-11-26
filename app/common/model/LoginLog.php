<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 登录日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 登录日志（fa_login_log）
 * 只追加记录，无更新与软删除
 */
class LoginLog extends BaseModel
{
    /** 数据表名 */
    protected $name = 'login_log';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'admin_id'    => 'integer',
        'status'      => 'integer',
        'create_time' => 'integer',
    ];

    /**
     * 状态文本读取器
     */
    public function getStatusTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['status'] ?? 0) === 1 ? '成功' : '失败';
    }

    /**
     * 时间文本读取器
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
    }

    /**
     * 搜索器：管理员 ID
     */
    public function searchAdminIdAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('admin_id', '=', (int) $value);
        }
    }

    /**
     * 搜索器：登录账号
     */
    public function searchUsernameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('username', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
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
