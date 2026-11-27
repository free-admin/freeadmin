<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 敏感词模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 敏感词库
 */
class SensitiveWord extends BaseModel
{
    /**
     * 表名（不含前缀）
     * @var string
     */
    protected $name = 'sensitive_word';

    /**
     * 无删除字段
     * @var bool
     */
    protected $deleteTime = false;

    /**
     * 字段类型转换
     * @var array
     */
    protected $type = [
        'id'          => 'integer',
        'status'      => 'integer',
        'create_time' => 'integer',
        'update_time' => 'integer',
    ];
}