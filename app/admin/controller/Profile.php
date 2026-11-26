<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 个人中心控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\ProfileValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\Admin as AdminModel;
use app\common\model\LoginLog;
use app\common\service\AdminService;
use app\common\service\LayoutService;
use app\common\service\RoleService;
use think\facade\Session;
use think\Response;

/**
 * 个人中心
 * 只能操作自己的资料；修改密码后立即失效会话外的展示数据
 */
class Profile extends BaseAdminController
{
    /**
     * 个人资料页
     * @return Response
     */
    #[AuthNode(title: '个人中心', module: '个人配置', menu: true)]
    public function index(): Response
    {
        $admin = AdminModel::find($this->adminId());
        if ($admin === null) {
            throw new ApiException(1, '管理员不存在');
        }
        $row = $admin->toArray();
        unset($row['password'], $row['salt']);
        $row['role_names']       = AdminService::roleNames($this->adminId());
        $row['last_login_text']  = (int) $row['last_login_time'] > 0 ? fa_time($row['last_login_time']) : '从未登录';
        $row['create_text']      = fa_time($row['create_time']);

        $layoutService = new LayoutService($this->app);

        return $this->page('profile/index', [
            'page_title' => '个人中心',
            'row'        => $row,
            'pref'       => $layoutService->current(),
            'layouts'    => $layoutService->options()['layouts'],
            'themes'     => $layoutService->options()['themes'],
        ]);
    }

    /**
     * 保存基本资料
     * @return Response
     */
    #[AuthNode(title: '保存资料', module: '个人配置')]
    public function save(): Response
    {
        $this->validate(ProfileValidate::class, $this->request->post(), 'profile');
        $data = $this->only(['nickname', 'avatar', 'mobile', 'email']);
        if ($data === []) {
            return $this->error('没有需要保存的内容');
        }
        $admin = AdminModel::find($this->adminId());
        if ($admin === null) {
            return $this->error('管理员不存在');
        }
        $admin->save($data);

        // 同步会话内的展示信息
        $session                = (array) fa_admin();
        $session['nickname']    = (string) $admin['nickname'];
        $session['avatar']      = (string) $admin['avatar'];
        Session::set('admin', $session);

        return $this->success([
            'nickname' => (string) $admin['nickname'],
            'avatar'   => (string) $admin['avatar'],
        ], '资料已保存');
    }

    /**
     * 修改自己的密码
     * @return Response
     */
    #[AuthNode(title: '修改密码', module: '个人配置')]
    public function password(): Response
    {
        $this->validate(ProfileValidate::class, $this->request->post(), 'password');
        $old = (string) $this->request->post('old_password', '');
        $new = (string) $this->request->post('password', '');
        $admin = AdminModel::find($this->adminId());
        if ($admin === null) {
            return $this->error('管理员不存在');
        }
        if (!$admin->verifyPassword($old)) {
            return $this->error('原密码不正确');
        }
        if ($old === $new) {
            return $this->error('新密码不能与原密码相同');
        }
        $admin->save(['password' => $new]);

        return $this->success([], '密码已修改，请重新登录');
    }

    /**
     * 我的登录记录
     * @return Response
     */
    #[AuthNode(title: '登录记录', module: '个人配置')]
    public function loginlog(): Response
    {
        [$page, $limit] = $this->pageParam();
        $row   = AdminModel::find($this->adminId());
        $query = LoginLog::where('username', '=', (string) ($row['username'] ?? ''));
        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$item) {
            $item['status_text'] = (int) $item['status'] === 1 ? '成功' : '失败';
            $item['create_text'] = fa_time($item['create_time']);
        }
        unset($item);

        return $this->table($list, $count);
    }

    /**
     * 我的角色与权限节点（只读）
     * @return Response
     */
    #[AuthNode(title: '我的权限', module: '个人配置')]
    public function auth(): Response
    {
        $ids = RoleService::adminRoleIds($this->adminId());

        return $this->success([
            'is_super' => $this->isSuper() ? 1 : 0,
            'roles'    => $ids,
            'role_text' => AdminService::roleNames($this->adminId()),
            'nodes'    => json_decode((new LayoutService($this->app))->authNodeJson(), true),
        ]);
    }
}
