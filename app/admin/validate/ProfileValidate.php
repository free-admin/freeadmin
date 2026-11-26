<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 个人资料 / 密码验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 个人中心验证
 * sceneProfile：基本资料；scenePassword：修改密码
 */
class ProfileValidate extends Validate
{
    protected $rule = [
        'nickname'         => 'require|length:1,50',
        'avatar'           => 'max:255',
        'mobile'           => 'mobile',
        'email'            => 'email',
        'old_password'     => 'require|length:5,64',
        'password'         => 'require|length:5,64',
        'password_confirm' => 'require|confirm:password',
    ];

    protected $message = [
        'nickname.require'          => '请输入昵称',
        'nickname.length'           => '昵称长度为 1-50 个字符',
        'avatar.max'                => '头像地址长度不能超过 255 个字符',
        'mobile.mobile'             => '手机号格式不正确，请输入 11 位手机号',
        'email.email'               => '邮箱格式不正确',
        'old_password.require'      => '请输入原密码',
        'old_password.length'       => '原密码长度为 5-64 个字符',
        'password.require'          => '请输入新密码',
        'password.length'           => '新密码长度为 5-64 个字符',
        'password_confirm.require'  => '请确认新密码',
        'password_confirm.confirm'  => '两次输入的密码不一致',
    ];

    protected $field = [
        'nickname'         => '昵称',
        'avatar'           => '头像',
        'mobile'           => '手机号',
        'email'            => '邮箱',
        'old_password'     => '原密码',
        'password'         => '新密码',
        'password_confirm' => '确认密码',
    ];

    /**
     * 基本资料场景
     * @return static
     */
    public function sceneProfile(): static
    {
        return $this->only(['nickname', 'avatar', 'mobile', 'email']);
    }

    /**
     * 修改密码场景
     * @return static
     */
    public function scenePassword(): static
    {
        return $this->only(['old_password', 'password', 'password_confirm']);
    }
}
