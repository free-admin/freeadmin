<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 权限节点验证
 * 节点由扫描生成，后台只允许修改标题、模块与状态
 */
class NodeValidate extends Validate
{
    protected $rule = [
        'id'     => 'require|integer|egt:1',
        'title'  => 'require|length:1,100',
        'module' => 'max:50',
        'status' => 'in:0,1',
    ];

    protected $message = [
        'id.require'     => '节点不存在',
        'title.require'  => '请输入节点标题',
        'title.length'   => '节点标题长度为 1-100 个字符',
        'module.max'     => '模块名称长度不能超过 50 个字符',
        'status.in'      => '状态取值不合法',
    ];

    protected $field = [
        'id'     => '节点',
        'title'  => '节点标题',
        'module' => '所属模块',
        'status' => '状态',
    ];

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'title', 'module', 'status']);
    }
}
