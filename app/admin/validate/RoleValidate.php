<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 角色验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 角色表单验证
 */
class RoleValidate extends Validate
{
    protected $rule = [
        'name'    => 'require|length:1,50|unique:role',
        'pid'     => 'integer|egt:0',
        'remark'  => 'max:255',
        'sort'    => 'integer|between:0,9999',
        'status'  => 'in:0,1',
    ];

    protected $message = [
        'name.require'  => '请输入角色名称',
        'name.length'   => '角色名称长度为 1-50 个字符',
        'name.unique'   => '角色名称已存在，请更换',
        'pid.integer'   => '上级角色取值不合法',
        'pid.egt'       => '上级角色取值不合法',
        'remark.max'    => '备注长度不能超过 255 个字符',
        'sort.integer'  => '排序必须为整数',
        'sort.between'  => '排序取值范围 0-9999',
        'status.in'     => '状态取值不合法',
    ];

    protected $field = [
        'name'   => '角色名称',
        'pid'    => '上级角色',
        'remark' => '备注',
        'sort'   => '排序',
        'status' => '状态',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['name', 'pid', 'remark', 'sort', 'status']);
    }

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'name', 'pid', 'remark', 'sort', 'status'])
            ->append('name', 'unique:role');
    }
}
