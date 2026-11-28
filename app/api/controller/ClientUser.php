<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户信息接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\api\validate\ClientAuthValidate;
use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\exception\ApiException;
use app\common\model\User;
use app\common\model\UserSocial;
use app\common\service\SmsCodeService;
use think\Response;

/**
 * 客户端用户信息
 * 路由前缀：/api/v1/clientuser/{action}
 * 说明：均要求会员 Token（ApiAuth 解析 fa_user_token 后写入 request 上下文）
 */
class ClientUser extends BaseApiController
{
    /**
     * 当前用户信息
     * @return Response
     */
    #[AuthNode(title: '客户端用户信息', module: '客户端用户')]
    #[ApiDoc(
        title: '当前用户信息',
        group: '客户端用户',
        param: '无（使用请求头 Authorization: Bearer {token}）',
        return: '{"user":{"id":1,"username":"demo","nickname":"演示","mobile":""},"socials":[{"account_id":1,"platform":"mp","openid":"oX..."}]}'
    )]
    public function info(): Response
    {
        $user = $this->currentUser();

        $socials = [];
        $rows    = UserSocial::where('user_id', '=', (int) $user['id'])
            ->field('account_id,platform,openid,nickname,avatar')
            ->order('id asc')
            ->select();
        foreach ($rows as $row) {
            $socials[] = [
                'account_id' => (int) $row['account_id'],
                'platform'   => (string) $row['platform'],
                'openid'     => (string) $row['openid'],
                'nickname'   => (string) $row['nickname'],
                'avatar'     => (string) $row['avatar'],
            ];
        }

        return $this->apiSuccess(['user' => $user->toApi(), 'socials' => $socials]);
    }

    /**
     * 修改资料
     * @return Response
     */
    #[AuthNode(title: '客户端修改资料', module: '客户端用户')]
    #[ApiDoc(
        title: '修改个人资料',
        group: '客户端用户',
        param: 'nickname:string:否:昵称|avatar:string:否:头像地址|email:string:否:邮箱|gender:int:否:性别 0未知 1男 2女',
        return: '{"user":{"id":1,"nickname":"新昵称"}}'
    )]
    public function update(): Response
    {
        $data = $this->only(['nickname', 'avatar', 'email', 'gender']);
        $this->validate(ClientAuthValidate::class, $data, 'update');
        if ($data === []) {
            throw new ApiException(422, '没有需要修改的内容');
        }

        $user = $this->currentUser();
        $user->save($data);

        return $this->apiSuccess(['user' => $user->toApi()], '资料已更新');
    }

    /**
     * 绑定手机号（短信验证码校验）
     * @return Response
     */
    #[AuthNode(title: '客户端绑定手机号', module: '客户端用户')]
    #[ApiDoc(
        title: '绑定手机号',
        group: '客户端用户',
        param: 'mobile:string:是:手机号|code:string:是:短信验证码',
        return: '{"user":{"id":1,"mobile":"13800000000"}}'
    )]
    public function bindMobile(): Response
    {
        $data = $this->only(['mobile', 'code']);
        $this->validate(ClientAuthValidate::class, $data, 'bind_mobile');

        $mobile = (string) $data['mobile'];
        $user   = $this->currentUser();

        if (!SmsCodeService::verify($mobile, (string) $data['code'])) {
            throw new ApiException(422, '验证码不正确或已过期');
        }
        $exists = User::where('mobile', '=', $mobile)
            ->where('id', '<>', (int) $user['id'])
            ->find();
        if ($exists !== null) {
            throw new ApiException(422, '该手机号已被其他账号绑定');
        }

        $user->save(['mobile' => $mobile]);
        return $this->apiSuccess(['user' => $user->toApi()], '手机号已绑定');
    }

    /**
     * 当前登录用户（不存在或禁用时抛 401）
     * @return User
     */
    protected function currentUser(): User
    {
        $user = User::find($this->needUserId());
        if ($user === null || (int) $user['status'] !== 1) {
            throw new ApiException(401, '账号已失效，请重新登录');
        }
        return $user;
    }
}