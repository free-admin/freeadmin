<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 菜单验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 菜单表单验证
 * url 是否为真实控制器方法的校验放在 MenuService::checkRules
 */
class MenuValidate extends Validate
{
    protected $rule = [
        'pid'       => 'integer|egt:0',
        'app'       => 'require|alphaDash|length:1,30',
        'type'      => 'require|in:0,1,2',
        'title'     => 'require|length:1,50',
        'icon'      => 'max:50',
        'url'       => 'max:200',
        'node_sign' => 'max:150',
        'sort'      => 'integer|between:0,9999',
        'status'    => 'in:0,1',
        'target'    => 'in:0,1',
    ];

    protected $message = [
        'pid.integer'    => '上级菜单取值不合法',
        'app.require'    => '请选择所属应用',
        'app.alphaDash'  => '应用名只能包含字母、数字和下划线',
        'app.length'     => '应用名长度为 1-30 个字符',
        'type.require'   => '请选择菜单类型',
        'type.in'        => '菜单类型取值不合法',
        'title.require'  => '请输入菜单名称',
        'title.length'   => '菜单名称长度为 1-50 个字符',
        'icon.max'       => '图标名称长度不能超过 50 个字符',
        'url.max'        => '链接地址长度不能超过 200 个字符',
        'node_sign.max'  => '节点标识长度不能超过 150 个字符',
        'sort.integer'   => '排序必须为整数',
        'sort.between'   => '排序取值范围 0-9999',
        'status.in'      => '状态取值不合法',
        'target.in'      => '打开方式取值不合法',
    ];

    protected $field = [
        'pid'       => '上级菜单',
        'app'       => '所属应用',
        'type'      => '菜单类型',
        'title'     => '菜单名称',
        'icon'      => '图标',
        'url'       => '链接地址',
        'node_sign' => '节点标识',
        'sort'      => '排序',
        'status'    => '状态',
        'target'    => '打开方式',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['pid', 'app', 'type', 'title', 'icon', 'url', 'node_sign', 'sort', 'status', 'target']);
    }

    /**
     * 编辑场景
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'pid', 'app', 'type', 'title', 'icon', 'url', 'node_sign', 'sort', 'status', 'target']);
    }
}
