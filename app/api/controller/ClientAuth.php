<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户登录接口（账号密码 / 注册 / 短信 / 微信授权 / 小程序）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\api\validate\ClientAuthValidate;
use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\exception\ApiException;
use app\common\library\wechat\MiniProgramApi;
use app\common\library\wechat\OfficialAccountApi;
use app\common\library\wechat\WechatException;
use app\common\library\wechat\WechatService;
use app\common\model\User;
use app\common\model\UserSocial;
use app\common\model\UserToken;
use app\common\model\WechatAccount;
use app\common\model\WechatFans;
use app\common\service\SmsCodeService;
use app\common\service\SmsService;
use app\common\service\UserTokenService;
use think\Response;

/**
 * 客户端用户登录
 * 路由前缀：/api/v1/clientauth/{action}
 * 说明：
 * 1) 所有接口均要求加密报文与签名（不在加密白名单内），登录成功返回会员 Token
 * 2) Token 由 fa_user_token 维护，客户端后续请求携带 Authorization: Bearer {token}
 * 3) 登录方式：账号密码 / 手机验证码 / 公众号网页授权 / 小程序 code
 */
class ClientAuth extends BaseApiController
{
    /** 允许的登录端 */
    protected const PLATFORMS = ['h5', 'mp', 'mini', 'app', 'pc'];

    /**
     * 账号密码登录
     * @return Response
     */
    #[AuthNode(title: '客户端账号登录', module: '客户端用户')]
    #[ApiDoc(
        title: '客户端账号登录',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'username:string:是:用户名或手机号|password:string:是:密码|platform:string:否:登录端 h5/mp/mini/app/pc，默认 h5',
        return: '{"token":{"access_token":"64位令牌","refresh_token":"64位刷新令牌","expires_in":7200,"token_type":"Bearer","platform":"h5"},"user":{"id":1,"username":"demo"},"is_new":false}'
    )]
    public function login(): Response
    {
        $data = $this->only(['username', 'password', 'platform']);
        $this->validate(ClientAuthValidate::class, $data, 'login');

        $username = (string) $data['username'];
        $password = (string) $data['password'];

        $user = User::where('username', '=', $username)->find();
        if ($user === null && SmsService::isValidMobile($username)) {
            $user = User::where('mobile', '=', $username)->find();
        }
        if ($user === null || !$user->verifyPassword($password)) {
            throw new ApiException(401, '账号或密码不正确');
        }
        if ((int) $user['status'] !== 1) {
            throw new ApiException(403, '账号已被禁用，请联系管理员');
        }

        $user->touchLogin();
        return $this->tokenResponse($user, $this->platform($data), '登录成功');
    }

    /**
     * 账号注册
     * @return Response
     */
    #[AuthNode(title: '客户端账号注册', module: '客户端用户')]
    #[ApiDoc(
        title: '客户端账号注册',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'username:string:是:用户名（2-50位字母数字下划线）|password:string:是:密码（6-64位）|mobile:string:否:手机号|nickname:string:否:昵称|email:string:否:邮箱|platform:string:否:登录端，默认 h5',
        return: '{"token":{"access_token":"64位令牌"},"user":{"id":1,"username":"demo"},"is_new":true}'
    )]
    public function register(): Response
    {
        $data = $this->only(['username', 'password', 'mobile', 'nickname', 'email', 'platform']);
        $this->validate(ClientAuthValidate::class, $data, 'register');

        $username = (string) $data['username'];
        $mobile   = (string) ($data['mobile'] ?? '');

        if (User::where('username', '=', $username)->find() !== null) {
            throw new ApiException(422, '用户名已被注册');
        }
        if ($mobile !== '' && User::where('mobile', '=', $mobile)->find() !== null) {
            throw new ApiException(422, '手机号已被注册');
        }

        $user = $this->createUser([
            'username' => $username,
            'password' => (string) $data['password'],
            'mobile'   => $mobile,
            'nickname' => (string) ($data['nickname'] ?? '') ?: $username,
            'email'    => (string) ($data['email'] ?? ''),
        ]);
        $user->touchLogin();

        return $this->tokenResponse($user, $this->platform($data), '注册成功', true);
    }

    /**
     * 发送短信验证码
     * @return Response
     */
    #[AuthNode(title: '发送短信验证码', module: '客户端用户')]
    #[ApiDoc(
        title: '发送短信验证码',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'mobile:string:是:手机号',
        return: '{"expire_in":300,"interval":60}（日志驱动调试时额外返回 debug_code）'
    )]
    public function smsCode(): Response
    {
        $data = $this->only(['mobile']);
        $this->validate(ClientAuthValidate::class, $data, 'sms_code');

        $result = SmsCodeService::send((string) $data['mobile']);
        $body   = ['expire_in' => $result['expire_in'], 'interval' => $result['interval']];
        // 日志驱动便于联调，生产驱动不回传验证码
        if (SmsService::driverName() === 'log') {
            $body['debug_code'] = $result['code'];
        }
        return $this->apiSuccess($body, '验证码已发送');
    }

    /**
     * 短信验证码登录（手机号未注册时自动注册）
     * @return Response
     */
    #[AuthNode(title: '客户端短信登录', module: '客户端用户')]
    #[ApiDoc(
        title: '短信验证码登录',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'mobile:string:是:手机号|code:string:是:短信验证码|platform:string:否:登录端，默认 h5',
        return: '{"token":{"access_token":"64位令牌"},"user":{"id":1,"mobile":"13800000000"},"is_new":false}'
    )]
    public function smsLogin(): Response
    {
        $data = $this->only(['mobile', 'code', 'platform']);
        $this->validate(ClientAuthValidate::class, $data, 'sms_login');

        $mobile = (string) $data['mobile'];
        if (!SmsCodeService::verify($mobile, (string) $data['code'])) {
            throw new ApiException(422, '验证码不正确或已过期');
        }

        $user  = User::where('mobile', '=', $mobile)->find();
        $isNew = false;
        if ($user === null) {
            $user = $this->createUser([
                'username' => $this->uniqueUsername('m_' . $mobile),
                'nickname' => '用户' . substr($mobile, -4),
                'mobile'   => $mobile,
            ]);
            $isNew = true;
        }
        if ((int) $user['status'] !== 1) {
            throw new ApiException(403, '账号已被禁用，请联系管理员');
        }

        $user->touchLogin();
        return $this->tokenResponse($user, $this->platform($data), $isNew ? '注册并登录成功' : '登录成功', $isNew);
    }

    /**
     * 获取公众号网页授权地址
     * @return Response
     */
    #[AuthNode(title: '获取公众号授权地址', module: '客户端用户')]
    #[ApiDoc(
        title: '获取公众号授权地址',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'redirect_uri:string:是:授权回调地址（完整 http/https）|account_id:int:否:公众号账号ID，默认第一个启用的|scope:string:否:snsapi_base/snsapi_userinfo，默认 snsapi_userinfo|state:string:否:自定义参数，回调原样带回',
        return: '{"url":"https://open.weixin.qq.com/connect/oauth2/authorize?...","account":{"id":1,"name":"服务号","appid":"wx..."}}'
    )]
    public function wechatUrl(): Response
    {
        $data = $this->only(['account_id', 'redirect_uri', 'scope', 'state']);
        $this->validate(ClientAuthValidate::class, $data, 'wechat_url');

        $account = WechatService::account(WechatAccount::TYPE_OFFICIAL, (int) ($data['account_id'] ?? 0));
        $api     = new OfficialAccountApi(WechatService::client($account));
        $url     = $api->oauthUrl(
            (string) $data['redirect_uri'],
            (string) ($data['scope'] ?? 'snsapi_userinfo'),
            (string) ($data['state'] ?? '')
        );

        return $this->apiSuccess(['url' => $url, 'account' => $account->publicInfo()], '授权地址生成成功');
    }

    /**
     * 公众号网页授权登录
     * @return Response
     */
    #[AuthNode(title: '公众号授权登录', module: '客户端用户')]
    #[ApiDoc(
        title: '公众号授权登录',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'code:string:是:网页授权回调返回的 code|account_id:int:否:公众号账号ID，默认第一个启用的',
        return: '{"token":{"access_token":"64位令牌","platform":"mp"},"user":{"id":1,"nickname":"微信用户"},"is_new":false}'
    )]
    public function wechatLogin(): Response
    {
        $data = $this->only(['account_id', 'code']);
        $this->validate(ClientAuthValidate::class, $data, 'wechat_login');

        $account = WechatService::account(WechatAccount::TYPE_OFFICIAL, (int) ($data['account_id'] ?? 0));
        $api     = new OfficialAccountApi(WechatService::client($account));

        $oauth = [];
        try {
            $oauth  = $api->oauthAccessToken((string) $data['code']);
            $openid = (string) ($oauth['openid'] ?? '');
            if ($openid === '') {
                throw new ApiException(400, '微信授权失败：未返回 openid');
            }
            $profile = [];
            // snsapi_base 仅返回 openid，snsapi_userinfo 才能拉取昵称头像
            if ((string) ($oauth['scope'] ?? '') !== 'snsapi_base') {
                try {
                    $profile = $api->oauthUserInfo((string) $oauth['access_token'], $openid);
                } catch (\Throwable) {
                    // 用户未关注或接口受限时降级为仅 openid 登录
                    $profile = [];
                }
            }
        } catch (WechatException $e) {
            throw new ApiException(400, '微信授权失败：' . $e->getMessage());
        }

        $profile['openid']  = $openid;
        $profile['unionid'] = (string) ($oauth['unionid'] ?? $profile['unionid'] ?? '');

        [$user, $isNew] = $this->bindWechatUser(
            (int) $account['id'],
            'mp',
            $openid,
            (string) $profile['unionid'],
            $profile
        );

        // 授权用户同步到粉丝表（后台「粉丝管理」可查看）
        try {
            WechatFans::upsert((int) $account['id'], $profile);
        } catch (\Throwable) {
            // 粉丝资料同步失败不影响登录
        }

        if ((int) $user['status'] !== 1) {
            throw new ApiException(403, '账号已被禁用，请联系管理员');
        }
        $user->touchLogin();

        return $this->tokenResponse($user, 'mp', $isNew ? '授权登录成功' : '登录成功', $isNew);
    }

    /**
     * 小程序登录（code 换取 openid，可选手机号快速验证）
     * @return Response
     */
    #[AuthNode(title: '小程序登录', module: '客户端用户')]
    #[ApiDoc(
        title: '小程序登录',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'code:string:是:wx.login 返回的 code|account_id:int:否:小程序账号ID，默认第一个启用的|phone_code:string:否:getPhoneNumber 返回的 code，传入则同步手机号|nickname:string:否:昵称|avatar:string:否:头像|gender:int:否:性别 0未知 1男 2女',
        return: '{"token":{"access_token":"64位令牌","platform":"mini"},"user":{"id":1,"mobile":"13800000000"},"is_new":true}'
    )]
    public function miniLogin(): Response
    {
        $data = $this->only(['account_id', 'code', 'phone_code', 'nickname', 'avatar', 'gender']);
        $this->validate(ClientAuthValidate::class, $data, 'mini_login');

        $account = WechatService::account(WechatAccount::TYPE_MINI, (int) ($data['account_id'] ?? 0));
        $api     = new MiniProgramApi(WechatService::client($account));

        try {
            $session = $api->code2session((string) $data['code']);
        } catch (WechatException $e) {
            throw new ApiException(400, '小程序登录失败：' . $e->getMessage());
        }
        $openid = (string) ($session['openid'] ?? '');
        if ($openid === '') {
            throw new ApiException(400, '小程序登录失败：未返回 openid');
        }

        // 手机号快速验证（可选）
        $mobile = '';
        if (!empty($data['phone_code'])) {
            try {
                $phone  = $api->getPhoneNumber((string) $data['phone_code']);
                $mobile = (string) ($phone['phone_info']['mobile'] ?? '');
            } catch (\Throwable) {
                $mobile = '';
            }
        }

        $profile = [
            'openid'     => $openid,
            'unionid'    => (string) ($session['unionid'] ?? ''),
            'nickname'   => (string) ($data['nickname'] ?? ''),
            'headimgurl' => (string) ($data['avatar'] ?? ''),
            'sex'        => (int) ($data['gender'] ?? 0),
        ];

        [$user, $isNew] = $this->bindWechatUser(
            (int) $account['id'],
            'mini',
            $openid,
            (string) $profile['unionid'],
            $profile,
            $mobile
        );

        if ((int) $user['status'] !== 1) {
            throw new ApiException(403, '账号已被禁用，请联系管理员');
        }
        $user->touchLogin();

        return $this->tokenResponse($user, 'mini', $isNew ? '登录成功' : '登录成功', $isNew);
    }

    /**
     * 刷新会员令牌
     * @return Response
     */
    #[AuthNode(title: '刷新客户端令牌', module: '客户端用户')]
    #[ApiDoc(
        title: '刷新会员令牌',
        group: '客户端登录',
        needToken: false,
        needEncrypt: true,
        param: 'refresh_token:string:是:登录时下发的 refresh_token|platform:string:否:登录端，留空沿用原登录端',
        return: '{"token":{"access_token":"新令牌","refresh_token":"新刷新令牌"},"user":{"id":1}}'
    )]
    public function refresh(): Response
    {
        $data = $this->only(['refresh_token', 'platform']);
        $this->validate(ClientAuthValidate::class, $data, 'refresh');

        $refreshToken = (string) $data['refresh_token'];
        $row          = UserToken::findByRefresh($refreshToken);
        if ($row === null) {
            throw new ApiException(401, 'refresh_token 无效或已过期');
        }
        $user = User::find((int) $row['user_id']);
        if ($user === null || (int) $user['status'] !== 1) {
            throw new ApiException(401, '令牌关联的账号已失效，请重新登录');
        }

        $platform = isset($data['platform']) ? $this->platform($data) : '';
        $token    = UserTokenService::refresh($refreshToken, $platform);

        return $this->apiSuccess(['token' => $token, 'user' => $user->toApi()], '令牌已刷新');
    }

    /**
     * 退出登录
     * @return Response
     */
    #[AuthNode(title: '客户端退出登录', module: '客户端用户')]
    #[ApiDoc(
        title: '退出登录',
        group: '客户端登录',
        param: '无（使用请求头 Authorization: Bearer {token}）',
        return: '{}'
    )]
    public function logout(): Response
    {
        $this->needUserId();
        $token = (string) ($this->apiToken['token'] ?? '');
        UserTokenService::revoke($token);

        return $this->apiSuccess([], '已退出登录');
    }

    // ------------------------------------------------------------------
    // 内部方法
    // ------------------------------------------------------------------

    /**
     * 登录端归一化
     * @param array  $data
     * @param string $default
     * @return string
     */
    protected function platform(array $data, string $default = 'h5'): string
    {
        $platform = strtolower(trim((string) ($data['platform'] ?? '')));
        return in_array($platform, self::PLATFORMS, true) ? $platform : $default;
    }

    /**
     * 签发令牌并组装响应
     * @param User   $user
     * @param string $platform
     * @param string $msg
     * @param bool   $isNew
     * @return Response
     */
    protected function tokenResponse(User $user, string $platform, string $msg, bool $isNew = false): Response
    {
        return $this->apiSuccess([
            'token'  => UserTokenService::issue((int) $user['id'], $platform),
            'user'   => $user->toApi(),
            'is_new' => $isNew,
        ], $msg);
    }

    /**
     * 创建用户（微信/短信场景无密码）
     * @param array $data
     * @return User
     */
    protected function createUser(array $data): User
    {
        return User::create($data + [
            'password'    => '',
            'nickname'    => '',
            'avatar'      => '',
            'mobile'      => '',
            'email'       => '',
            'gender'      => 0,
            'status'      => 1,
            'register_ip' => fa_ip(),
        ]);
    }

    /**
     * 生成唯一用户名
     * @param string $prefix
     * @return string
     */
    protected function uniqueUsername(string $prefix): string
    {
        $prefix = mb_substr($prefix, 0, 40);
        for ($i = 0; $i < 5; $i++) {
            $username = $prefix . ($i === 0 ? '' : '_' . fa_str_random(4, '0123456789'));
            if (User::where('username', '=', $username)->find() === null) {
                return $username;
            }
        }
        return $prefix . '_' . fa_str_random(8);
    }

    /**
     * 微信用户绑定/创建（openid 精确绑定 → unionid 合并 → 手机号合并 → 新建）
     * @param int    $accountId 微信账号ID
     * @param string $platform  mp|mini
     * @param string $openid
     * @param string $unionid
     * @param array  $profile  微信用户资料（nickname/headimgurl/sex）
     * @param string $mobile   可选手机号
     * @return array{0:User,1:bool} 用户与是否新建
     */
    protected function bindWechatUser(int $accountId, string $platform, string $openid, string $unionid, array $profile, string $mobile = ''): array
    {
        $social = UserSocial::findByOpenid($accountId, $openid);
        $user   = $social !== null ? User::find((int) $social['user_id']) : null;

        // unionid 合并：同主体其他应用的绑定用户
        if ($user === null && $unionid !== '') {
            $unionSocial = UserSocial::findByUnionid($unionid);
            if ($unionSocial !== null) {
                $user = User::find((int) $unionSocial['user_id']);
            }
        }
        // 手机号合并：已通过手机号注册的用户
        if ($user === null && $mobile !== '') {
            $user = User::where('mobile', '=', $mobile)->find();
        }

        $nickname = (string) ($profile['nickname'] ?? '');
        $avatar   = (string) ($profile['headimgurl'] ?? ($profile['avatar'] ?? ''));
        $isNew    = false;

        if ($user === null) {
            $user = $this->createUser([
                'username' => $this->uniqueUsername('wx_' . substr(md5($openid . $accountId), 0, 12)),
                'nickname' => $nickname,
                'avatar'   => $avatar,
                'gender'   => (int) ($profile['sex'] ?? ($profile['gender'] ?? 0)),
                'mobile'   => $mobile,
            ]);
            $isNew = true;
        } else {
            // 仅补全空字段，避免覆盖用户在站内维护的资料
            $update = [];
            if ((string) $user['nickname'] === '' && $nickname !== '') {
                $update['nickname'] = $nickname;
            }
            if ((string) $user['avatar'] === '' && $avatar !== '') {
                $update['avatar'] = $avatar;
            }
            if ($mobile !== '' && (string) $user['mobile'] === '') {
                $update['mobile'] = $mobile;
            }
            if ($update !== []) {
                $user->save($update);
            }
        }

        $socialData = [
            'user_id'    => (int) $user['id'],
            'account_id' => $accountId,
            'platform'   => $platform,
            'openid'     => $openid,
            'unionid'    => $unionid,
            'nickname'   => $nickname,
            'avatar'     => $avatar,
        ];
        if ($social === null) {
            UserSocial::create($socialData);
        } else {
            $social->save($socialData);
        }

        return [$user, $isNew];
    }
}