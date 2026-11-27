<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 短信发送日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 短信发送日志（fa_sms_log）
 * 只追加：记录接收手机号、驱动、场景、内容摘要与网关返回
 */
class SmsLog extends BaseModel
{
    /** 数据表名 */
    protected $name = 'sms_log';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'status'      => 'integer',
        'admin_id'    => 'integer',
        'create_time' => 'integer',
    ];

    /**
     * 模板参数读取器
     */
    public function getParamsAttr(mixed $value, array $data): array
    {
        return self::parseJson($value);
    }

    /**
     * 模板参数写入器
     */
    public function setParamsAttr(mixed $value): string
    {
        return self::toJsonString($value);
    }

    /**
     * 发送状态文本
     */
    public function getStatusTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['status'] ?? 0) === 1 ? '成功' : '失败';
    }

    /**
     * 时间文本
     */
    public function getCreateTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['create_time'] ?? 0));
    }
}