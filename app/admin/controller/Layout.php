<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 布局设置控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\LayoutService;
use think\Response;

/**
 * 布局切换
 * 配置独立存放于 fa_admin_pref，每个管理员互不影响，保存后持久生效
 */
class Layout extends BaseAdminController
{
    /**
     * 布局设置页
     * @return Response
     */
    #[AuthNode(title: '布局设置', module: '个人配置', menu: true)]
    public function index(): Response
    {
        $layout = new LayoutService($this->app);

        return $this->page('layout/index', [
            'page_title' => '布局设置',
            'pref'       => $layout->current(),
            'options'    => $layout->options(),
        ]);
    }

    /**
     * 读取当前布局配置（前端布局初始化调用）
     * @return Response
     */
    #[AuthNode(title: '布局配置读取', module: '个人配置')]
    public function config(): Response
    {
        $layout = new LayoutService($this->app);

        return $this->success($layout->current());
    }

    /**
     * 保存布局偏好
     * @return Response
     */
    #[AuthNode(title: '保存布局', module: '个人配置')]
    public function save(): Response
    {
        $data = $this->only(['layout', 'theme', 'sidebar_theme', 'menu_collapse', 'tab_mode', 'tab_max', 'tab_radius', 'tab_icon']);
        if ($data === []) {
            return $this->error('没有需要保存的配置');
        }
        $layout = new LayoutService($this->app);
        $pref   = $layout->save($this->adminId(), $data);

        return $this->success($pref, '布局已切换，正在刷新界面');
    }
}
