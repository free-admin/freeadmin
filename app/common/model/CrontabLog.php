<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 定时任务执行日志模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 定时任务执行日志（fa_crontab_log）
 * 只追加：记录开始/结束时间、耗时、状态与输出
 */
class CrontabLog extends BaseModel
{
    /** 数据表名 */
    protected $name = 'crontab_log';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'crontab_id'  => 'integer',
        'start_time'  => 'integer',
        'end_time'    => 'integer',
        'duration'    => 'integer',
        'status'      => 'integer',
        'create_time' => 'integer',
    ];
}