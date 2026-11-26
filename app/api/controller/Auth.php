<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 鉴权控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\api\validate\AuthValidate;
use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\exception\ApiException;
use app\common\library\token\ApiToken;
use app\common\service\AdminService;
use app\common\service\ApiService;
use think\Response;

/**
 * 令牌接口
 * 路由前缀：/api/v1/auth/{action}
 * 登录链路：客户端凭证（client_id + client_secret）必须正确；
 *          附带 username + password 时再把令牌绑定到具体管理员，
 *          绑定后即可使用需要 RBAC 节点校验的业务接口。
 */
class Auth extends BaseApiController
{
    /**
     * 获取访问令牌
     * @return Response
     */
    #[AuthNode(title: '获取访问令牌', module: '接口鉴权')]
    #[ApiDoc(
        title: '获取访问令牌',
        group: '鉴权',
        needToken: false,
        param: 'client_id:string:是:客户端标识|client_secret:string:是:客户端密钥|username:string:否:管理员账号，传入后令牌绑定该管理员|password:string:否:管理员密码',
        return: '{"access_token":"64位令牌","refresh_token":"64位刷新令牌","expires_in":7200,"token_type":"Bearer"}'
    )]
    public function login(): Response
    {
        $data = $this->only(['client_id', 'client_secret', 'username', 'password']);
        $this->validate(AuthValidate::class, $data, 'login');

        if (!ApiService::checkClient((string) $data['client_id'], (string) $data['client_secret'])) {
            throw new ApiException(401, 'client_id 或 client_secret 不正确');
        }

        $username = (string) ($data['username'] ?? '');
        $password = (string) ($data['password'] ?? '');
        $adminId  = 0;

        if ($username !== '' || $password !== '') {
            $admin   = AdminService::authenticate($username, $password);
            $adminId = (int) $admin['id'];
        }

        $token = ApiToken::issue((string) $data['client_id'], $adminId);
        return $this->apiSuccess($token, '令牌签发成功');
    }

    /**
     * 刷新访问令牌
     * @return Response
     */
    #[AuthNode(title: '刷新访问令牌', module: '接口鉴权')]
    #[ApiDoc(
        title: '刷新访问令牌',
        group: '鉴权',
        needToken: false,
        param: 'client_id:string:是:客户端标识|client_secret:string:是:客户端密钥|refresh_token:string:是:登录时下发的 refresh_token',
        return: '{"access_token":"新令牌","refresh_token":"新刷新令牌","expires_in":7200,"token_type":"Bearer"}'
    )]
    public function refresh(): Response
    {
        $data = $this->only(['client_id', 'client_secret', 'refresh_token']);
        $this->validate(AuthValidate::class, $data, 'refresh');

        if (!ApiService::checkClient((string) $data['client_id'], (string) $data['client_secret'])) {
            throw new ApiException(401, 'client_id 或 client_secret 不正确');
        }

        $token = ApiToken::refresh((string) $data['client_id'], (string) $data['refresh_token']);
        return $this->apiSuccess($token, '令牌已刷新');
    }

    /**
     * 注销访问令牌
     * @return Response
     */
    #[AuthNode(title: '注销访问令牌', module: '接口鉴权')]
    #[ApiDoc(
        title: '注销访问令牌',
        group: '鉴权',
        param: '无（使用请求头 Authorization: Bearer {token}）',
        return: '{}'
    )]
    public function logout(): Response
    {
        $token = (string) ($this->apiToken['token'] ?? ApiToken::fromRequest($this->request));
        if ($token === '') {
            throw new ApiException(400, '缺少访问令牌');
        }
        ApiToken::revoke($token);
        return $this->apiSuccess([], '令牌已注销');
    }

    /**
     * 客户端凭证自检（联调第一步，验证加解密与签名是否配置正确）
     * @return Response
     */
    #[AuthNode(title: '客户端凭证自检', module: '接口鉴权')]
    #[ApiDoc(
        title: '客户端凭证自检',
        group: '鉴权',
        needToken: false,
        param: 'client_id:string:是:客户端标识|client_secret:string:是:客户端密钥',
        return: '{"client_id":"freeadmin_client","token_expire":7200,"sign_expire":300,"encrypt_enable":true}'
    )]
    public function check(): Response
    {
        $data = $this->only(['client_id', 'client_secret']);
        $this->validate(AuthValidate::class, $data, 'login');

        if (!ApiService::checkClient((string) $data['client_id'], (string) $data['client_secret'])) {
            throw new ApiException(401, 'client_id 或 client_secret 不正确');
        }

        return $this->apiSuccess([
            'client_id'      => (string) $data['client_id'],
            'token_expire'   => (int) config('freeadmin.api.token_expire'),
            'sign_expire'    => (int) config('freeadmin.api.sign_expire'),
            'encrypt_enable' => (bool) config('freeadmin.api.enable_crypt'),
        ], '客户端凭证有效');
    }
}
