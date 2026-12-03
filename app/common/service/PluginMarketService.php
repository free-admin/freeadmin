<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件市场服务（云服务代理，Token 仅存服务端）
// | 契约：freeadmin_service/docs/openapi.yaml /api/v1/plugins、orders、licenses
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Plugin;

/**
 * 插件市场服务
 * 列表 / 详情 / 下单 / 支付 / 下载 全部由服务端携带云 Token 代发请求，
 * 前端 JS 不接触任何 Token。
 */
class PluginMarketService
{
    /**
     * 市场列表
     * @param array $params category/keyword/page/size
     * @return array{total:int,items:array}
     */
    public static function list(array $params = []): array
    {
        $query = [
            'site_id' => PluginCloudService::siteId(),
            'version' => (string) config('freeadmin.version', '1.0.0'),
        ];
        foreach (['category', 'keyword', 'page', 'size'] as $key) {
            if (isset($params[$key]) && $params[$key] !== '') {
                $query[$key] = $params[$key];
            }
        }
        $data = PluginCloudService::request('GET', '/api/v1/plugins', $query);
        $data = is_array($data) ? $data : [];

        return [
            'total' => (int) ($data['total'] ?? 0),
            'items' => array_values((array) ($data['items'] ?? [])),
        ];
    }

    /**
     * 插件详情
     * @param string $code
     * @return array
     */
    public static function detail(string $code): array
    {
        $data = PluginCloudService::request('GET', '/api/v1/plugins/' . rawurlencode($code), [
            'site_id' => PluginCloudService::siteId(),
            'version' => (string) config('freeadmin.version', '1.0.0'),
        ]);
        return is_array($data) ? $data : [];
    }

    /**
     * 我的授权列表
     * @return array
     */
    public static function licenses(): array
    {
        $data = PluginCloudService::request('GET', '/api/v1/licenses');
        return array_values((array) $data);
    }

    /**
     * 创建插件订单（绑定云账号 + site_id）
     * @param string $code
     * @param string $version
     * @return array
     */
    public static function createOrder(string $code, string $version = ''): array
    {
        $body = [
            'plugin_code' => $code,
            'site_id'     => PluginCloudService::siteId(),
            'site_domain' => PluginCloudService::siteDomain(),
        ];
        if ($version !== '') {
            $body['version'] = $version;
        }
        $data = PluginCloudService::request('POST', '/api/v1/orders', [], $body);
        return is_array($data) ? $data : [];
    }

    /**
     * 发起支付
     * @param string $orderId
     * @param string $channel alipay/wechat
     * @return array
     */
    public static function payOrder(string $orderId, string $channel = 'alipay'): array
    {
        $data = PluginCloudService::request(
            'POST',
            '/api/v1/orders/' . rawurlencode($orderId) . '/pay',
            [],
            ['channel' => $channel]
        );
        return is_array($data) ? $data : [];
    }

    /**
     * 下载插件包到本地临时目录（服务端代发，签名 URL 二次下载）
     * @param string $code
     * @param string $version
     * @return string 本地 zip 路径
     */
    public static function download(string $code, string $version): string
    {
        $query = http_build_query([
            'version' => $version,
            'site_id' => PluginCloudService::siteId(),
        ]);
        $url  = PluginCloudService::serviceUrl() . '/api/v1/plugins/' . rawurlencode($code) . '/download?' . $query;
        $resp = PluginCloudService::http('GET', $url, ['Authorization: Bearer ' . PluginCloudService::bearer()]);

        // 401：刷新后重试一次
        if ($resp['status'] === 401) {
            if (!PluginCloudService::refresh()) {
                throw new ApiException(401, '云登录已失效，请重新登录');
            }
            $resp = PluginCloudService::http('GET', $url, ['Authorization: Bearer ' . PluginCloudService::bearer()]);
        }

        $body = $resp['body'];
        if (in_array($resp['status'], [301, 302, 303, 307, 308], true)) {
            $location = (string) ($resp['headers']['location'] ?? '');
            if ($location === '') {
                throw new ApiException(1, '云服务未返回下载地址');
            }
            // 签名 URL 为对象存储地址，不携带 Authorization，避免泄露 Token
            $fileResp = PluginCloudService::http('GET', $location, [], null, true);
            if ($fileResp['status'] !== 200) {
                throw new ApiException(1, '插件包下载失败（HTTP ' . $fileResp['status'] . '）');
            }
            $body = $fileResp['body'];
        } elseif ($resp['status'] !== 200) {
            throw new ApiException(1, '插件包下载失败（HTTP ' . $resp['status'] . '）');
        }

        if ($body === '' || str_starts_with($body, '{')) {
            // 非 2xx 时云服务返回 JSON 信封，解析出具体错误
            $payload = json_decode($body, true);
            throw new ApiException(1, (string) ($payload['msg'] ?? '插件包下载失败'));
        }

        $limit = (int) config('plugin.limits.package_size', 50 * 1024 * 1024);
        if (strlen($body) > $limit) {
            throw new ApiException(1, '插件包超过大小限制');
        }

        $dir = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'temp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . 'plugin_' . $code . '_' . $version . '_' . date('YmdHis') . '.zip';
        if (file_put_contents($file, $body) === false) {
            throw new ApiException(1, '插件包写入失败，请检查 runtime 目录权限');
        }

        return $file;
    }

    /**
     * 已安装插件 code 列表（前端标记“已安装”）
     * @return array
     */
    public static function installedCodes(): array
    {
        try {
            return Plugin::column('code');
        } catch (\Throwable $e) {
            return [];
        }
    }
}
