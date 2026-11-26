<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 字典项验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 字典项验证
 * 「同一类型下 value 不可重复」由 DictService::saveItem 处理
 */
class DictItemValidate extends Validate
{
    protected $rule = [
        'type_id'   => 'require|integer|egt:1',
        'label'     => 'require|length:1,50',
        'value'     => 'require|length:0,100',
        'css_class' => 'max:50',
        'sort'      => 'integer|between:0,9999',
        'status'    => 'in:0,1',
    ];

    protected $message = [
        'type_id.require'  => '请选择所属字典类型',
        'type_id.integer'  => '所属字典类型取值不合法',
        'label.require'    => '请输入显示名称',
        'label.length'     => '显示名称长度为 1-50 个字符',
        'value.require'    => '请输入存储值',
        'value.length'     => '存储值长度不能超过 100 个字符',
        'css_class.max'    => '样式类名长度不能超过 50 个字符',
        'sort.integer'     => '排序必须为整数',
        'sort.between'     => '排序取值范围 0-9999',
        'status.in'        => '状态取值不合法',
    ];

    protected $field = [
        'type_id'   => '所属类型',
        'label'     => '显示名称',
        'value'     => '存储值',
        'css_class' => '样式类名',
        'sort'      => '排序',
        'status'    => '状态',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['type_id', 'label', 'value', 'css_class', 'sort', 'status']);
    }

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'type_id', 'label', 'value', 'css_class', 'sort', 'status']);
    }
}
