<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户登录参数验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 客户端用户接口参数验证
 * 覆盖：账号密码登录/注册、短信验证码、公众号授权、小程序登录、刷新令牌、资料修改
 * 说明：只做格式校验，账号是否存在、密码是否正确由控制器与模型负责
 */
class ClientAuthValidate extends Validate
{
    protected $rule = [
        'account_id'    => 'integer|egt:0',
        'username'      => 'require|length:2,50|alphaDash',
        'password'      => 'require|length:6,64',
        'mobile'        => 'mobile',
        'code'          => 'require|length:4,8',
        'nickname'      => 'length:0,50',
        'avatar'        => 'length:0,255',
        'email'         => 'email|length:0,100',
        'gender'        => 'in:0,1,2',
        'redirect_uri'  => 'require|url|length:0,255',
        'scope'         => 'in:snsapi_base,snsapi_userinfo',
        'state'         => 'length:0,64',
        'platform'      => 'in:h5,mp,mini,app,pc',
        'refresh_token' => 'require|length:32,128',
        'phone_code'    => 'length:1,128',
    ];

    protected $message = [
        'account_id.integer'  => '微信账号ID必须为整数',
        'account_id.egt'      => '微信账号ID不能为负数',
        'username.require'    => '请输入用户名',
        'username.length'     => '用户名长度为 2-50 个字符',
        'username.alphaDash'  => '用户名只能包含字母、数字、下划线和破折号',
        'password.require'    => '请输入密码',
        'password.length'     => '密码长度为 6-64 个字符',
        'mobile.mobile'       => '手机号格式不正确',
        'code.require'        => '请输入验证码',
        'code.length'         => '验证码长度为 4-8 位',
        'nickname.length'     => '昵称最长 50 个字符',
        'avatar.length'       => '头像地址过长',
        'email.email'         => '邮箱格式不正确',
        'email.length'        => '邮箱地址过长',
        'gender.in'           => '性别取值不正确',
        'redirect_uri.require' => '缺少授权回调地址',
        'redirect_uri.url'    => '授权回调地址必须是完整的 http/https 地址',
        'scope.in'            => '授权方式仅支持 snsapi_base / snsapi_userinfo',
        'state.length'        => 'state 最长 64 个字符',
        'platform.in'         => '登录端仅支持 h5/mp/mini/app/pc',
        'refresh_token.require' => '缺少 refresh_token',
        'refresh_token.length'  => 'refresh_token 不合法',
        'phone_code.length'   => '手机号凭证不合法',
    ];

    protected $field = [
        'account_id'    => '微信账号ID',
        'username'      => '用户名',
        'password'      => '密码',
        'mobile'        => '手机号',
        'code'          => '验证码',
        'nickname'      => '昵称',
        'avatar'        => '头像',
        'email'         => '邮箱',
        'gender'        => '性别',
        'redirect_uri'  => '授权回调地址',
        'scope'         => '授权方式',
        'state'         => '自定义参数',
        'platform'      => '登录端',
        'refresh_token' => '刷新令牌',
        'phone_code'    => '手机号凭证',
    ];

    /**
     * 账号密码登录
     * @return static
     */
    public function sceneLogin(): static
    {
        return $this->only(['username', 'password', 'platform']);
    }

    /**
     * 账号注册
     * @return static
     */
    public function sceneRegister(): static
    {
        return $this->only(['username', 'password', 'mobile', 'nickname', 'email', 'platform']);
    }

    /**
     * 发送短信验证码
     * @return static
     */
    public function sceneSmsCode(): static
    {
        return $this->only(['mobile'])->append('mobile', 'require');
    }

    /**
     * 短信验证码登录
     * @return static
     */
    public function sceneSmsLogin(): static
    {
        return $this->only(['mobile', 'code', 'platform'])->append('mobile', 'require');
    }

    /**
     * 获取公众号授权地址
     * @return static
     */
    public function sceneWechatUrl(): static
    {
        return $this->only(['account_id', 'redirect_uri', 'scope', 'state']);
    }

    /**
     * 公众号授权登录
     * @return static
     */
    public function sceneWechatLogin(): static
    {
        return $this->only(['account_id', 'code', 'platform']);
    }

    /**
     * 小程序登录
     * @return static
     */
    public function sceneMiniLogin(): static
    {
        return $this->only(['account_id', 'code', 'phone_code', 'nickname', 'avatar', 'gender', 'platform']);
    }

    /**
     * 刷新令牌
     * @return static
     */
    public function sceneRefresh(): static
    {
        return $this->only(['refresh_token', 'platform']);
    }

    /**
     * 修改资料
     * @return static
     */
    public function sceneUpdate(): static
    {
        return $this->only(['nickname', 'avatar', 'email', 'gender']);
    }

    /**
     * 绑定手机号
     * @return static
     */
    public function sceneBindMobile(): static
    {
        return $this->only(['mobile', 'code'])->append('mobile', 'require');
    }
}