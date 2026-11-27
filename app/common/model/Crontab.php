<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 定时任务模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 定时任务（fa_crontab）
 * task 支持：命令、url:地址、shell:命令、Class@method
 */
class Crontab extends BaseModel
{
    /** 数据表名 */
    protected $name = 'crontab';

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'         => 'integer',
        'status'     => 'integer',
        'last_run'   => 'integer',
        'next_run'   => 'integer',
        'run_count'  => 'integer',
        'fail_count' => 'integer',
    ];
}