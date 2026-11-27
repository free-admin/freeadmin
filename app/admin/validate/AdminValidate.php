<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 管理员表单验证
 * unique 规则使用不含前缀的表名，think-validate 会自动加上数据库前缀
 */
class AdminValidate extends Validate
{
    protected $rule = [
        'username'     => 'require|length:2,50|alphaDash|unique:admin',
        'nickname'     => 'require|length:1,50',
        'password'     => 'require|length:5,64',
        'mobile'       => 'mobile',
        'email'        => 'email',
        'status'       => 'in:0,1',
        'is_super'     => 'in:0,1',
        'ip_whitelist' => 'max:500',
        'remark'       => 'max:255',
    ];

    protected $message = [
        'username.require'   => '请输入登录账号',
        'username.length'    => '登录账号长度为 2-50 个字符',
        'username.alphaDash' => '登录账号只能包含字母、数字、下划线和破折号',
        'username.unique'    => '登录账号已存在，请更换',
        'nickname.require'   => '请输入昵称',
        'nickname.length'    => '昵称长度为 1-50 个字符',
        'password.require'   => '请输入密码',
        'password.length'    => '密码长度为 5-64 个字符',
        'mobile.mobile'      => '手机号格式不正确，请输入 11 位手机号',
        'email.email'        => '邮箱格式不正确',
        'status.in'          => '状态取值不合法',
        'is_super.in'        => '超管标记取值不合法',
        'ip_whitelist.max'   => 'IP 白名单长度不能超过 500 个字符',
        'remark.max'         => '备注长度不能超过 255 个字符',
    ];

    protected $field = [
        'username'     => '登录账号',
        'nickname'     => '昵称',
        'password'     => '密码',
        'mobile'       => '手机号',
        'email'        => '邮箱',
        'status'       => '状态',
        'is_super'     => '超级管理员',
        'ip_whitelist' => 'IP 白名单',
        'remark'       => '备注',
    ];

    /**
     * 新增场景
     * @return static
     */
    public function sceneAdd(): static
    {
        return $this->only(['username', 'nickname', 'password', 'mobile', 'email', 'status', 'ip_whitelist', 'remark']);
    }

    /**
     * 编辑场景（unique 排除自身，think-validate 依据主键自动排除）
     * @return static
     */
    public function sceneEdit(): static
    {
        return $this->only(['id', 'username', 'nickname', 'mobile', 'email', 'status', 'ip_whitelist', 'remark'])
            ->append('username', 'unique:admin');
    }

    /**
     * 重置密码场景
     * @return static
     */
    public function scenePassword(): static
    {
        return $this->only(['password']);
    }
}
