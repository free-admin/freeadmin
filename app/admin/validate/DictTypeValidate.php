<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 字典类型验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 字典类型验证
 */
class DictTypeValidate extends Validate
{
    protected $rule = [
        'name'   => 'require|length:1,50',
        'code'   => 'require|length:1,50|regex:/^[a-z][a-z0-9_]*$/|unique:dict_type',
        'remark' => 'max:255',
        'status' => 'in:0,1',
    ];

    protected $message = [
        'name.require'  => '请输入字典名称',
        'name.length'   => '字典名称长度为 1-50 个字符',
        'code.require'  => '请输入字典标识',
        'code.length'   => '字典标识长度为 1-50 个字符',
        'code.regex'    => '字典标识必须以小写字母开头，仅允许小写字母、数字和下划线',
        'code.unique'   => '字典标识已存在，请更换',
        'remark.max'    => '备注长度不能超过 255 个字符',
        'status.in'     => '状态取值不合法',
    ];

    protected $field = [
        'name'   => '字典名称',
        'code'   => '字典标识',
        'remark' => '备注',
        'status' => '状态',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['name', 'code', 'remark', 'status']);
    }

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'name', 'code', 'remark', 'status'])
            ->append('code', 'unique:dict_type');
    }
}
