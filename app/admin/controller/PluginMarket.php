<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件市场（列表 / 详情 / 下单支付 / 下载安装）
// | 云接口由服务端代理调用，前端不接触 Token
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\Plugin as PluginModel;
use app\common\service\PluginCloudService;
use app\common\service\PluginInstaller;
use app\common\service\PluginMarketService;
use think\Response;

/**
 * 插件市场
 * 前置条件：已登录云账号（未登录时前端引导到「云账号」页）
 */
class PluginMarket extends BaseAdminController
{
    /**
     * 市场首页
     * @return Response
     */
    #[AuthNode(title: '插件市场', module: '插件市场', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('plugin_market/index', [
                'page_title' => '插件市场',
                'logged_in'  => PluginCloudService::isLoggedIn() ? 1 : 0,
            ]);
        }

        if (!PluginCloudService::isLoggedIn()) {
            return $this->error('请先登录云账号', 401, ['login_url' => '/admin/plugin_cloud/index']);
        }

        [$page, $limit] = $this->pageParam();
        $data = PluginMarketService::list([
            'category' => trim((string) $this->request->param('category', '')),
            'keyword'  => trim((string) $this->request->param('keyword', '')),
            'page'     => $page,
            'size'     => $limit,
        ]);

        $installed = PluginMarketService::installedCodes();
        foreach ($data['items'] as &$item) {
            $price = (array) ($item['price'] ?? []);
            $item['price_text']  = (string) ($item['license'] ?? 'free') === 'free'
                ? '免费'
                : (string) ($price['currency'] ?? 'CNY') . ' ' . (string) ($price['amount'] ?? '0');
            $item['license_text'] = (string) ($item['license'] ?? 'free') === 'commercial' ? '商业' : '免费';
            $item['installed']    = in_array((string) ($item['code'] ?? ''), $installed, true) ? 1 : 0;
            $item['licensed_text'] = !empty($item['licensed']) ? '已授权' : '未授权';
        }
        unset($item);

        return $this->table($data['items'], $data['total']);
    }

    /**
     * 插件详情（含版本列表与授权状态）
     * @return Response
     */
    #[AuthNode(title: '插件详情', module: '插件市场')]
    public function detail(): Response
    {
        $code = trim((string) $this->request->param('code', ''));
        if ($code === '') {
            return $this->error('缺少插件标识');
        }
        $detail = PluginMarketService::detail($code);
        $detail['installed'] = PluginModel::where('code', '=', $code)->count() > 0 ? 1 : 0;

        return $this->success($detail);
    }

    /**
     * 创建订单（商业插件）
     * @return Response
     */
    #[AuthNode(title: '创建订单', module: '插件市场')]
    public function order(): Response
    {
        $code    = trim((string) $this->request->param('code', ''));
        $version = trim((string) $this->request->param('version', ''));
        if ($code === '') {
            return $this->error('缺少插件标识');
        }
        $order = PluginMarketService::createOrder($code, $version);

        return $this->success($order, '订单已创建，请完成支付');
    }

    /**
     * 发起支付
     * @return Response
     */
    #[AuthNode(title: '发起支付', module: '插件市场')]
    public function pay(): Response
    {
        $orderId = trim((string) $this->request->param('order_id', ''));
        $channel = trim((string) $this->request->param('channel', 'alipay'));
        if ($orderId === '') {
            return $this->error('缺少订单号');
        }
        $pay = PluginMarketService::payOrder($orderId, $channel);

        return $this->success($pay, '支付参数已生成');
    }

    /**
     * 下载并安装/升级插件
     * @return Response
     */
    #[AuthNode(title: '安装插件', module: '插件市场')]
    public function install(): Response
    {
        $code    = trim((string) $this->request->param('code', ''));
        $version = trim((string) $this->request->param('version', ''));
        if ($code === '') {
            return $this->error('缺少插件标识');
        }

        $detail  = PluginMarketService::detail($code);
        $version = $version !== '' ? $version : (string) ($detail['latest_version'] ?? '');
        if ($version === '') {
            return $this->error('未获取到可用版本');
        }

        $license = (string) ($detail['license'] ?? 'free');
        if ($license !== 'free' && empty($detail['licensed'])) {
            return $this->error('该插件为商业插件且当前站点未授权，请先购买');
        }

        $zip = PluginMarketService::download($code, $version);

        // 校验包完整性（sha256 为服务端签名发布的一部分）
        $expect = '';
        foreach ((array) ($detail['versions'] ?? []) as $item) {
            if ((string) ($item['version'] ?? '') === $version) {
                $expect = (string) ($item['package']['sha256'] ?? '');
                break;
            }
        }
        if ($expect !== '' && hash_file('sha256', $zip) !== $expect) {
            @unlink($zip);
            throw new ApiException(1, '插件包校验失败（sha256 不匹配），已终止安装');
        }

        $installed = PluginModel::where('code', '=', $code)->find() !== null;
        $row = $installed
            ? PluginInstaller::upgradeZip($zip, 'market')
            : PluginInstaller::installZip($zip, 'market');

        // 记录本地授权缓存
        $this->saveLicense($code, $detail);

        return $this->success([
            'code'    => $row['code'],
            'version' => $row['version'],
            'upgrade' => $installed ? 1 : 0,
        ], $installed ? '插件已升级到 ' . $row['version'] : '插件安装成功，请启用后使用');
    }

    /**
     * 我的授权
     * @return Response
     */
    #[AuthNode(title: '我的授权', module: '插件市场')]
    public function licenses(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('plugin_market/licenses', ['page_title' => '我的授权']);
        }
        $list = PluginMarketService::licenses();
        foreach ($list as &$row) {
            $row['type_text']   = (string) ($row['type'] ?? '');
            $row['status_text'] = (string) ($row['status'] ?? '');
            $row['expires_text'] = !empty($row['expires_at']) ? (string) $row['expires_at'] : '永久';
        }
        unset($row);

        return $this->table($list, count($list));
    }

    /**
     * 写入本地授权缓存
     * @param string $code
     * @param array  $detail
     * @return void
     */
    protected function saveLicense(string $code, array $detail): void
    {
        $license = (array) ($detail['license_info'] ?? []);
        \app\common\model\PluginLicense::where('plugin_code', '=', $code)->delete();
        \app\common\model\PluginLicense::create([
            'plugin_code'   => $code,
            'license_key'   => (string) ($license['id'] ?? ''),
            'license_type'  => (string) ($license['type'] ?? ($detail['license'] ?? 'free')),
            'site_id'       => PluginCloudService::siteId(),
            'cloud_user_id' => (string) (PluginCloudService::profile()['id'] ?? ''),
            'expires_at'    => !empty($license['expires_at']) ? strtotime((string) $license['expires_at']) ?: 0 : 0,
            'status'        => !empty($detail['licensed']) ? 'active' : 'active',
            'synced_at'     => time(),
        ]);
    }
}
