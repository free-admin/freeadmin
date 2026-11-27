<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统配置验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 配置项验证（用于「新增配置 / 编辑配置」）
 */
class ConfigValidate extends Validate
{
    protected $rule = [
        'group_id' => 'require|integer|egt:1',
        'code'     => 'require|length:1,100|regex:/^[a-zA-Z][a-zA-Z0-9_]*$/|unique:config',
        'title'    => 'require|length:1,100',
        'type'     => 'require|in:text,textarea,number,switch,select,radio,checkbox,image,images,file,color,date,datetime,secret',
        'value'    => 'max:65535',
        'options'  => 'max:65535',
        'tip'      => 'max:255',
        'sort'     => 'integer|between:0,9999',
    ];

    protected $message = [
        'group_id.require'  => '请选择所属分组',
        'group_id.integer'  => '所属分组取值不合法',
        'code.require'      => '请输入变量名',
        'code.length'       => '变量名长度为 1-100 个字符',
        'code.regex'        => '变量名必须以字母开头，仅允许字母、数字和下划线',
        'code.unique'       => '变量名已存在，请更换',
        'title.require'     => '请输入配置标题',
        'title.length'      => '配置标题长度为 1-100 个字符',
        'type.require'      => '请选择配置类型',
        'type.in'           => '配置类型取值不合法',
        'value.max'         => '配置内容过长',
        'options.max'       => '选项内容过长',
        'tip.max'           => '提示语长度不能超过 255 个字符',
        'sort.integer'      => '排序必须为整数',
        'sort.between'      => '排序取值范围 0-9999',
    ];

    protected $field = [
        'group_id' => '所属分组',
        'code'     => '变量名',
        'title'    => '配置标题',
        'type'     => '配置类型',
        'value'    => '配置值',
        'options'  => '可选项',
        'tip'      => '提示语',
        'sort'     => '排序',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['group_id', 'code', 'title', 'type', 'value', 'options', 'tip', 'sort']);
    }

    /**
     * 编辑场景（变量名可改，unique 依据主键排除自身）
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'group_id', 'code', 'title', 'type', 'value', 'options', 'tip', 'sort'])
            ->append('code', 'unique:config');
    }
}
