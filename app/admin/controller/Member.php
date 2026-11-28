<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端会员管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\User as UserModel;
use app\common\model\UserSocial;
use app\common\model\UserToken;
use app\common\model\WechatAccount as WechatAccountModel;
use app\common\model\WechatFans;
use think\Response;

/**
 * 客户端会员管理
 * 说明：
 * 1) 会员来自客户端 API 注册 / 手机验证码 / 公众号授权 / 小程序登录
 * 2) 禁用会员、重置密码会立即失效该会员已签发的全部访问令牌
 */
class Member extends BaseAdminController
{
    /**
     * 会员列表
     * @return Response
     */
    #[AuthNode(title: '会员管理', module: '微信管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('member/index', [
                'page_title' => '会员管理',
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query = UserModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('username', 'like', $like)
                    ->whereOr('nickname', 'like', $like)
                    ->whereOr('mobile', 'like', $like);
            });
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();

        // 社交绑定（公众号/小程序）
        $ids     = array_column($list, 'id');
        $socials = $ids === [] ? [] : UserSocial::whereIn('user_id', $ids)
            ->field('user_id,account_id,platform')
            ->select()
            ->toArray();
        $accountIds  = array_values(array_unique(array_map('intval', array_column($socials, 'account_id'))));
        $accounts    = $accountIds === [] ? [] : WechatAccountModel::whereIn('id', $accountIds)->column('name', 'id');
        $socialMap   = [];
        foreach ($socials as $social) {
            $label = match ((string) $social['platform']) {
                'mp'   => '公众号',
                'mini' => '小程序',
                default => (string) $social['platform'],
            };
            $accountName = (string) ($accounts[$social['account_id']] ?? '');
            $socialMap[(int) $social['user_id']][] = $label . ($accountName !== '' ? '（' . $accountName . '）' : '');
        }

        foreach ($list as &$row) {
            $row['gender_text']     = [1 => '男', 2 => '女'][(int) $row['gender']] ?? '未知';
            $row['social_text']     = implode('、', $socialMap[(int) $row['id']] ?? []);
            $row['social_count']    = count($socialMap[(int) $row['id']] ?? []);
            $row['last_login_text'] = (int) $row['last_login_time'] > 0 ? fa_time($row['last_login_time']) : '-';
            $row['create_text']     = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 编辑会员
     * @return Response
     */
    #[AuthNode(title: '编辑会员', module: '微信管理')]
    public function edit(): Response
    {
        $id   = (int) $this->request->param('id', 0);
        $user = UserModel::find($id);
        if ($user === null) {
            return $this->error('会员不存在');
        }

        if (!$this->request->isPost()) {
            $socials = UserSocial::where('user_id', '=', $id)->select()->toArray();
            foreach ($socials as &$social) {
                $social['platform_text'] = match ((string) $social['platform']) {
                    'mp'   => '公众号',
                    'mini' => '小程序',
                    default => (string) $social['platform'],
                };
            }
            unset($social);

            return $this->page('member/edit', [
                'page_title' => '编辑会员',
                'form_url'   => '/admin/member/edit',
                'row'        => $user->toArray(),
                'socials'    => $socials,
            ]);
        }

        $data = $this->only(['id', 'nickname', 'mobile', 'email', 'gender', 'status', 'password']);

        $nickname = mb_substr(trim((string) ($data['nickname'] ?? '')), 0, 50);
        $mobile   = trim((string) ($data['mobile'] ?? ''));
        if ($mobile !== '' && !preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            throw new ApiException(1, '请填写正确的手机号');
        }
        if ($mobile !== '') {
            $exists = UserModel::where('mobile', '=', $mobile)->where('id', '<>', $id)->count();
            if ($exists > 0) {
                throw new ApiException(1, '该手机号已被其他会员绑定');
            }
        }

        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '') {
            if (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new ApiException(1, '请填写正确的邮箱地址');
            }
        }

        $gender = (int) ($data['gender'] ?? 0);
        if (!in_array($gender, [0, 1, 2], true)) {
            $gender = 0;
        }
        $status = (int) ($data['status'] ?? 0) === 1 ? 1 : 0;

        $password = trim((string) ($data['password'] ?? ''));
        if ($password !== '' && (strlen($password) < 6 || strlen($password) > 64)) {
            throw new ApiException(1, '密码长度需为 6-64 位');
        }

        $save = [
            'nickname' => $nickname,
            'mobile'   => $mobile,
            'email'    => $email,
            'gender'   => $gender,
            'status'   => $status,
        ];
        if ($password !== '') {
            $save['password'] = $password;
        }
        $user->save($save);

        // 禁用或改密后立即失效全部访问令牌
        if ($status === 0 || $password !== '') {
            UserToken::where('user_id', '=', $id)->update(['status' => 0, 'update_time' => time()]);
        }

        return $this->success([], '会员资料已保存' . ($status === 0 || $password !== '' ? '，登录令牌已失效' : ''));
    }

    /**
     * 启用/禁用会员（禁用后令牌立即失效）
     * @return Response
     */
    #[AuthNode(title: '修改状态', module: '微信管理')]
    public function status(): Response
    {
        $ids = $this->parseIds(100);
        if ($ids === []) {
            return $this->error('请选择要操作的会员');
        }
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        $count  = UserModel::whereIn('id', $ids)->update([
            'status'      => $status,
            'update_time' => time(),
        ]);
        if ($status === 0) {
            UserToken::whereIn('user_id', $ids)->update(['status' => 0, 'update_time' => time()]);
        }

        return $this->success(['count' => $count], $status === 1 ? '已启用 ' . $count . ' 个会员' : '已禁用 ' . $count . ' 个会员，其登录令牌已失效');
    }

    /**
     * 重置密码（成功后强制该会员重新登录）
     * @return Response
     */
    #[AuthNode(title: '重置密码', module: '微信管理')]
    public function reset_pwd(): Response
    {
        $id       = (int) $this->request->param('id', 0);
        $password = (string) $this->request->param('password', '');
        if (strlen($password) < 6 || strlen($password) > 64) {
            return $this->error('密码长度需为 6-64 位');
        }

        $user = UserModel::find($id);
        if ($user === null) {
            return $this->error('会员不存在');
        }

        $user->save(['password' => $password]);
        UserToken::where('user_id', '=', $id)->update(['status' => 0, 'update_time' => time()]);

        return $this->success([], '密码已重置，该会员所有登录令牌已失效');
    }

    /**
     * 删除会员（同时清理绑定与令牌，粉丝记录保留但解除关联）
     * @return Response
     */
    #[AuthNode(title: '删除会员', module: '微信管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds(50);
        if ($ids === []) {
            return $this->error('请选择要删除的会员');
        }

        $count = $this->transaction(function () use ($ids) {
            $count = UserModel::whereIn('id', $ids)->delete();
            UserSocial::whereIn('user_id', $ids)->delete();
            UserToken::whereIn('user_id', $ids)->delete();
            WechatFans::whereIn('user_id', $ids)->update(['user_id' => 0, 'update_time' => time()]);
            return $count;
        });

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个会员');
    }

    /**
     * 会员登录令牌（列表页 / 分页数据）
     * @return Response
     */
    #[AuthNode(title: '登录令牌', module: '微信管理')]
    public function tokens(): Response
    {
        $userId = (int) ($this->request->param('user_id') ?: $this->request->param('id', 0));
        $user   = UserModel::find($userId);
        if ($user === null) {
            return $this->error('会员不存在');
        }

        if (!$this->request->isAjax()) {
            return $this->page('member/tokens', [
                'page_title' => '登录令牌 - ' . ((string) $user->nickname !== '' ? (string) $user->nickname : (string) $user->username),
                'row'        => $user->toArray(),
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query  = UserToken::where('user_id', '=', $userId);
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }
        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        $now   = time();

        foreach ($list as &$row) {
            $row['platform_text'] = match ((string) $row['platform']) {
                'h5'   => 'H5',
                'mp'   => '公众号',
                'mini' => '小程序',
                'app'  => 'APP',
                'pc'   => 'PC',
                default => (string) $row['platform'],
            };
            $row['status_text']        = (int) $row['status'] === 1 ? '有效' : '已失效';
            $row['expire_text']        = (int) $row['expire_time'] > 0 ? fa_time($row['expire_time']) : '-';
            $row['refresh_expire_text'] = (int) $row['refresh_expire_time'] > 0 ? fa_time($row['refresh_expire_time']) : '-';
            $row['expired']            = (int) $row['expire_time'] <= $now ? 1 : 0;
            $row['create_text']        = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 强制下线（失效选中令牌）
     * @return Response
     */
    #[AuthNode(title: '强制下线', module: '微信管理')]
    public function revoke(): Response
    {
        $ids = $this->parseIds(100);
        if ($ids === []) {
            return $this->error('请选择要下线的令牌');
        }
        $count = UserToken::whereIn('id', $ids)->update(['status' => 0, 'update_time' => time()]);

        return $this->success(['count' => $count], '已下线 ' . $count . ' 个令牌');
    }
}