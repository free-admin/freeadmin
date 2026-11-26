<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 用户查询参数验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 管理员列表接口的查询参数验证
 * page/limit 由 BaseApiController::pageParam 兜底，这里只校验取值范围
 */
class UserValidate extends Validate
{
    protected $rule = [
        'keyword' => 'max:50',
        'status'  => 'in:0,1',
        'page'    => 'integer|egt:1',
        'limit'   => 'integer|between:1,100',
    ];

    protected $message = [
        'keyword.max'   => 'keyword 最长 50 个字符',
        'status.in'     => 'status 只能是 0 或 1',
        'page.integer'  => 'page 必须为整数',
        'page.egt'      => 'page 最小为 1',
        'limit.integer' => 'limit 必须为整数',
        'limit.between' => 'limit 取值范围 1-100',
    ];

    /**
     * 列表场景
     * @return static
     */
    public function sceneList(): static
    {
        return $this->only(['keyword', 'status', 'page', 'limit']);
    }
}
