<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 后台框架与首页控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\LayoutService;
use app\common\service\LogService;
use app\common\service\SystemService;
use think\facade\Session;
use think\Response;

/**
 * 后台框架控制器
 * index 输出布局框架页，console 输出控制台内容页（iframe 加载）
 */
class Index extends BaseAdminController
{
    /**
     * 后台框架页（布局由当前管理员个性化配置决定）
     * @return Response
     */
    #[AuthNode(title: '后台框架', module: '框架', menu: true)]
    public function index(): Response
    {
        return $this->render('index/index', [
            'page_title' => '管理后台',
            'welcome'    => '/admin/index/console',
        ]);
    }

    /**
     * 控制台（欢迎页，独立页面，供 iframe 加载）
     * @return Response
     */
    #[AuthNode(title: '控制台', module: '框架', menu: true)]
    public function console(): Response
    {
        $logs = SystemService::recentLogs(8);
        foreach ($logs as &$log) {
            $log['create_text'] = $log['create_time'] ? fa_time($log['create_time']) : '-';
        }
        unset($log);

        return $this->page('index/console', [
            'page_title' => '控制台',
            'stats'      => SystemService::stats(),
            'env'        => SystemService::env(),
            'logs'       => $logs,
            'pref'       => (new LayoutService($this->app))->current(),
        ]);
    }

    /**
     * 修改密码页（弹层 iframe 加载）
     * @return Response
     */
    #[AuthNode(title: '修改密码', module: '框架')]
    public function changepwd(): Response
    {
        return $this->page('index/changepwd', [
            'page_title' => '修改密码',
        ]);
    }

    /**
     * 当前登录管理员的权限节点集合（前端 FA.auth 兜底刷新用）
     * @return Response
     */
    #[AuthNode(title: '节点集合', module: '框架')]
    public function nodes(): Response
    {
        $layout = new LayoutService($this->app);

        return $this->success([
            'nodes' => json_decode($layout->authNodeJson(), true),
            'pref'  => $layout->current(),
        ]);
    }

    /**
     * 清理后台缓存（配置/菜单/节点/字典）
     * @return Response
     */
    #[AuthNode(title: '清理缓存', module: '框架')]
    public function clear(): Response
    {
        \app\common\service\ConfigService::clearCache();
        \app\common\service\NodeService::clearCache();
        \app\common\service\DictService::clearCache();
        \app\common\service\MenuService::all();
        Session::delete('fa_menu_cache_time');

        return $this->success([], '缓存已清理');
    }
}
