<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 邮件发送日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 邮件发送日志（fa_mail_log）
 * 只追加：记录收件人、主题、场景、正文与失败原因
 */
class MailLog extends BaseModel
{
    /** 数据表名 */
    protected $name = 'mail_log';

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