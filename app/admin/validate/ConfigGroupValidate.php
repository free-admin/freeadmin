<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 配置分组验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 配置分组验证
 */
class ConfigGroupValidate extends Validate
{
    protected $rule = [
        'name'  => 'require|length:1,50|unique:config_group',
        'code'  => 'require|length:1,50|regex:/^[a-zA-Z][a-zA-Z0-9_]*$/|unique:config_group',
        'icon'  => 'max:50',
        'sort'  => 'integer|between:0,9999',
    ];

    protected $message = [
        'name.require'  => '请输入分组名称',
        'name.length'   => '分组名称长度为 1-50 个字符',
        'name.unique'   => '分组名称已存在，请更换',
        'code.require'  => '请输入分组标识',
        'code.length'   => '分组标识长度为 1-50 个字符',
        'code.regex'    => '分组标识必须以字母开头，仅允许字母、数字和下划线',
        'code.unique'   => '分组标识已存在，请更换',
        'icon.max'      => '图标名称长度不能超过 50 个字符',
        'sort.integer'  => '排序必须为整数',
        'sort.between'  => '排序取值范围 0-9999',
    ];

    protected $field = [
        'name' => '分组名称',
        'code' => '分组标识',
        'icon' => '图标',
        'sort' => '排序',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['name', 'code', 'icon', 'sort']);
    }

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'name', 'code', 'icon', 'sort'])
            ->append('code', 'unique:config_group');
    }
}
