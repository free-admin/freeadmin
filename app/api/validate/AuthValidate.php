<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 鉴权参数验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 接口鉴权参数验证
 * 只做格式校验，客户端凭证与账号密码的正确性由 ApiService / AdminService 负责
 */
class AuthValidate extends Validate
{
    protected $rule = [
        'client_id'     => 'require|length:2,64|alphaDash',
        'client_secret' => 'require|length:6,128',
        'username'      => 'length:2,50|alphaDash',
        'password'      => 'length:5,64',
        'refresh_token' => 'length:16,128',
    ];

    protected $message = [
        'client_id.require'       => '缺少 client_id',
        'client_id.length'        => 'client_id 长度为 2-64 个字符',
        'client_id.alphaDash'     => 'client_id 只能包含字母、数字、下划线和破折号',
        'client_secret.require'   => '缺少 client_secret',
        'client_secret.length'    => 'client_secret 长度为 6-128 个字符',
        'username.length'         => 'username 长度为 2-50 个字符',
        'username.alphaDash'      => 'username 只能包含字母、数字、下划线和破折号',
        'password.length'         => 'password 长度为 5-64 个字符',
        'refresh_token.length'    => 'refresh_token 不合法',
    ];

    protected $field = [
        'client_id'     => '客户端标识',
        'client_secret' => '客户端密钥',
        'username'      => '管理员账号',
        'password'      => '管理员密码',
        'refresh_token' => '刷新令牌',
    ];

    /**
     * 获取令牌场景：客户端凭证必填，管理员账号选填
     * @return static
     */
    public function sceneLogin(): static
    {
        return $this->only(['client_id', 'client_secret', 'username', 'password']);
    }

    /**
     * 刷新令牌场景：refresh_token 必填
     * @return static
     */
    public function sceneRefresh(): static
    {
        return $this->only(['client_id', 'client_secret', 'refresh_token'])
            ->append('refresh_token', 'require');
    }
}
