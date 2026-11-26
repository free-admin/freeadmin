<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 站内消息模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;
use think\model\concern\SoftDelete;

/**
 * 站内消息（fa_message）
 * 每个接收人一条记录，便于独立已读/删除
 */
class Message extends BaseModel
{
    use SoftDelete;

    /** 数据表名 */
    protected $name = 'message';

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'sender_id'   => 'integer',
        'receiver_id' => 'integer',
        'type'        => 'integer',
        'is_read'     => 'integer',
        'read_time'   => 'integer',
    ];

    /**
     * 发送人
     * @return \think\model\relation\BelongsTo
     */
    public function sender(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Admin::class, 'sender_id')->bind(['sender_name' => 'nickname']);
    }

    /**
     * 接收人
     * @return \think\model\relation\BelongsTo
     */
    public function receiver(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Admin::class, 'receiver_id')->bind(['receiver_name' => 'nickname']);
    }
}