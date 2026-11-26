<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 登录参数验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

/**
 * 登录表单验证
 * 只校验格式，账号是否存在/密码是否正确由 AdminService::login 负责
 */
class LoginValidate extends Validate
{
    protected $rule = [
        'username' => 'require|length:2,50|alphaDash',
        'password' => 'require|length:5,64',
        'captcha'  => 'max:10',
    ];

    protected $message = [
        'username.require'    => '请输入登录账号',
        'username.length'     => '登录账号长度为 2-50 个字符',
        'username.alphaDash'  => '登录账号只能包含字母、数字、下划线和破折号',
        'password.require'    => '请输入登录密码',
        'password.length'     => '密码长度为 5-64 个字符',
        'captcha.max'         => '验证码填写不正确',
    ];

    protected $field = [
        'username' => '登录账号',
        'password' => '密码',
        'captcha'  => '验证码',
    ];

    /**
     * 登录场景（不校验验证码格式，交由服务层按开关处理）
     * @return static
     */
    public function sceneLogin(): static
    {
        return $this->only(['username', 'password']);
    }
}
