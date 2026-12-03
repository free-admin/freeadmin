<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 后台登录控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\LoginValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Captcha;
use app\common\service\AdminService;
use app\common\service\ConfigService;
use app\common\service\LoginThemeService;
use think\facade\Session;
use think\Response;

/**
 * 登录控制器
 * 安全：图形验证码 + 连续失败锁定 + IP 白名单 + 会话防固定
 * 本控制器全部方法位于 freeadmin.permission.allow 白名单，无需分配节点
 */
class Login extends BaseAdminController
{
    /**
     * 登录页
     * 风格由 .env 的 [ADMIN] LOGIN_STYLE 指定，开启预览时可用 ?style=xxx 临时切换
     * @return Response
     */
    #[AuthNode(title: '登录页', module: '登录')]
    public function index(): Response
    {
        // 已登录直接进后台，避免重复登录
        if (!empty($this->admin)) {
            return redirect((string) config('freeadmin.admin.home_url', '/admin/index/index'));
        }

        $site    = [
            'site_name' => (string) fa_config('site_name', 'FreeAdmin'),
            'site_desc' => (string) fa_config('site_desc', '多应用架构后台快速开发框架'),
            'version'   => (string) config('freeadmin.version'),
        ];
        $style    = LoginThemeService::current((string) $this->request->param('style', ''));
        $material = LoginThemeService::material($style, $site);

        // 每种风格一份独立模板：app/admin/view/login/{style}.html
        // 模板自带全部样式与交互，不依赖公共 CSS，风格之间互不影响
        return Response::create($this->viewPath . LoginThemeService::template($style) . '.html', 'view')->assign([
            'style'        => $style,
            'style_name'   => $material['name'],
            'login_layout' => $material['layout'],
            'm_badge'      => $material['badge'],
            'm_headline'   => $material['headline'],
            'm_slogan'     => $material['slogan'],
            'm_desc'       => $material['desc'],
            'm_features'   => $material['features'],
            'm_metrics'    => $material['metrics'],
            'm_title'      => $material['title'],
            'm_sub'        => $material['sub'],
            'm_notice'     => $material['notice'],
            'm_copy'       => $material['copyright'],
            'site_name'    => $site['site_name'],
            'site_initial' => mb_substr($site['site_name'], 0, 1),
            'site_logo'    => fa_config('site_logo', ''),
            'site_desc'    => $site['site_desc'],
            'site_icp'     => fa_config('site_icp', ''),
            'need_captcha' => (int) fa_config('login_captcha', 1) === 1,
            'csrf_token'   => (string) Session::get('__token__', ''),
            'version'      => $site['version'],
        ]);
    }

    /**
     * 图形验证码（返回 base64，前端直接赋给 img.src）
     * @return Response
     */
    #[AuthNode(title: '图形验证码', module: '登录')]
    public function captcha(): Response
    {
        if ((int) fa_config('login_captcha', 1) !== 1) {
            return $this->success(['need_captcha' => 0, 'image' => '']);
        }
        $data = Captcha::create(4);

        return $this->success([
            'need_captcha' => 1,
            'image'        => $data['image'],
        ]);
    }

    /**
     * 执行登录
     * @return Response
     */
    #[AuthNode(title: '账号登录', module: '登录')]
    public function dologin(): Response
    {
        $data = $this->only(['username', 'password', 'captcha']);
        $this->validate(LoginValidate::class, [
            'username' => (string) ($data['username'] ?? ''),
            'password' => (string) ($data['password'] ?? ''),
            'captcha'  => (string) ($data['captcha'] ?? ''),
        ], 'login');

        $admin = AdminService::login(
            (string) $data['username'],
            (string) $data['password'],
            (string) ($data['captcha'] ?? '')
        );

        // 插件钩子：登录成功后（admin.login.after）
        \app\common\service\PluginRuntime::dispatch('admin.login.after', $admin);

        return $this->success([
            'nickname' => $admin['nickname'],
            'url'      => (string) config('freeadmin.admin.home_url', '/admin/index/index'),
        ], '登录成功');
    }

    /**
     * 退出登录
     * @return Response
     */
    #[AuthNode(title: '退出登录', module: '登录')]
    public function logout(): Response
    {
        $admin = $this->admin;
        AdminService::logout();

        // 插件钩子：退出登录后（admin.logout.after）
        \app\common\service\PluginRuntime::dispatch('admin.logout.after', $admin);

        if ($this->request->isAjax()) {
            return $this->success(['url' => (string) config('freeadmin.admin.login_url')], '已退出登录');
        }
        return redirect((string) config('freeadmin.admin.login_url'));
    }

    /**
     * 锁屏页
     * @return Response
     */
    #[AuthNode(title: '锁屏', module: '登录')]
    public function lock(): Response
    {
        if (empty($this->admin)) {
            return redirect((string) config('freeadmin.admin.login_url'));
        }
        Session::set('admin_lock', 1);

        return Response::create($this->viewPath . 'login/lock.html', 'view')->assign([
            'admin'      => $this->admin,
            'site_name'  => fa_config('site_name', 'FreeAdmin'),
            'csrf_token' => (string) Session::get('__token__', ''),
        ]);
    }

    /**
     * 解锁屏幕（校验当前账号密码）
     * @return Response
     */
    #[AuthNode(title: '解锁屏幕', module: '登录')]
    public function unlock(): Response
    {
        if (empty($this->admin)) {
            return $this->error('登录状态已失效，请重新登录', 401);
        }
        $password = (string) $this->request->param('password', '');
        if ($password === '') {
            return $this->error('请输入密码');
        }

        $admin = \app\common\model\Admin::find($this->adminId());
        if ($admin === null || !$admin->verifyPassword($password)) {
            return $this->error('密码错误，解锁失败');
        }

        Session::set('admin_lock', 0);
        return $this->success([], '已解锁');
    }
}
