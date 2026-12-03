<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 云账号（OAuth 授权码 + PKCE / 密码直连 / 退出 / 刷新）
// | 契约：redirect_uri = https://{站点域名}/admin/plugin/oauth/callback
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\PluginCloudService;
use think\Response;

/**
 * 云账号
 * 主方式：OAuth 授权码 + PKCE；备选：账号密码直连（特殊环境）
 * Token 仅存服务端（fa_config 加密），前端 JS 不接触
 */
class PluginCloud extends BaseAdminController
{
    /**
     * 云账号状态页
     * @return Response
     */
    #[AuthNode(title: '云账号', module: '插件市场', menu: true)]
    public function index(): Response
    {
        return $this->page('plugin_cloud/index', [
            'page_title'   => '云账号',
            'logged_in'    => PluginCloudService::isLoggedIn() ? 1 : 0,
            'profile'      => PluginCloudService::profile(),
            'site_id'      => PluginCloudService::siteId(),
            'site_domain'  => PluginCloudService::siteDomain(),
            'redirect_uri' => PluginCloudService::redirectUri(),
            'service_url'  => (string) config('plugin.service_url', ''),
        ]);
    }

    /**
     * 当前状态（JSON）
     * @return Response
     */
    #[AuthNode(title: '云账号状态', module: '插件市场')]
    public function status(): Response
    {
        return $this->success([
            'logged_in'    => PluginCloudService::isLoggedIn(),
            'profile'      => PluginCloudService::profile(),
            'site_id'      => PluginCloudService::siteId(),
            'site_domain'  => PluginCloudService::siteDomain(),
            'redirect_uri' => PluginCloudService::redirectUri(),
        ]);
    }

    /**
     * 发起 OAuth 云登录（浏览器跳转 / AJAX 返回地址）
     * @return Response
     */
    #[AuthNode(title: '云登录', module: '插件市场')]
    public function login(): Response
    {
        $url = PluginCloudService::authorizeUrl();
        if ($this->request->isAjax()) {
            return $this->success(['url' => $url]);
        }
        return redirect($url);
    }

    /**
     * OAuth 回调（路由：admin/plugin/oauth/callback → PluginCloud/oauth）
     * @return Response
     */
    public function oauth(): Response
    {
        $code  = trim((string) $this->request->param('code', ''));
        $state = trim((string) $this->request->param('state', ''));
        try {
            if ($code === '') {
                $error = trim((string) $this->request->param('error', ''));
                throw new \app\common\exception\ApiException(1, $error !== '' ? '授权失败：' . $error : '未收到授权码');
            }
            $profile = PluginCloudService::handleOAuth($code, $state);
            return $this->fetch('plugin_cloud/result', [
                'success'  => 1,
                'message'  => '云登录成功' . (!empty($profile['nickname']) ? '：' . $profile['nickname'] : ''),
                'redirect' => '/admin/plugin_cloud/index',
            ]);
        } catch (\Throwable $e) {
            return $this->fetch('plugin_cloud/result', [
                'success'  => 0,
                'message'  => $e->getMessage(),
                'redirect' => '/admin/plugin_cloud/index',
            ]);
        }
    }

    /**
     * 账号密码直连登录（备选方式）
     * @return Response
     */
    #[AuthNode(title: '密码登录', module: '插件市场')]
    public function password(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        $username = trim((string) $this->request->param('username', ''));
        $password = (string) $this->request->param('password', '');
        if ($username === '' || $password === '') {
            return $this->error('请输入云账号与密码');
        }
        $profile = PluginCloudService::passwordLogin($username, $password);

        return $this->success($profile, '云登录成功');
    }

    /**
     * 退出云登录
     * @return Response
     */
    #[AuthNode(title: '退出云登录', module: '插件市场')]
    public function logout(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        PluginCloudService::logout();

        return $this->success([], '已退出云账号');
    }

    /**
     * 刷新 Token / 同步用户信息
     * @return Response
     */
    #[AuthNode(title: '刷新云登录', module: '插件市场')]
    public function refresh(): Response
    {
        if (!PluginCloudService::isLoggedIn()) {
            return $this->error('请先登录云账号', 401);
        }
        PluginCloudService::refresh();
        $profile = PluginCloudService::syncProfile();

        return $this->success($profile, '已刷新云账号信息');
    }
}
