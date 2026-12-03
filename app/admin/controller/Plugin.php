<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 本地插件管理（安装 / 启停 / 卸载 / 设置 / 插件页面分发）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\Plugin as PluginModel;
use app\common\service\PluginInstaller;
use app\common\service\PluginRuntime;
use think\facade\Log;
use think\Response;

/**
 * 本地插件
 * 插件页面统一入口：/admin/plugin/run?code={code}&page={page}
 * 由插件入口类处理页面请求（返回 Response 或 HTML 字符串）
 */
class Plugin extends BaseAdminController
{
    /**
     * 插件列表
     * @return Response
     */
    #[AuthNode(title: '本地插件', module: '插件市场', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('plugin/index', ['page_title' => '本地插件']);
        }

        [$page, $limit] = $this->pageParam();
        $query = PluginModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('code', 'like', $like)->whereOr('name', 'like', $like);
            });
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['license_text']   = (string) $row['license'] === 'commercial' ? '商业' : '免费';
            $row['source_text']    = (string) $row['source'];
            $row['status_text']    = (int) $row['status'] === 1 ? '启用' : '停用';
            $row['installed_text'] = (int) $row['installed_at'] > 0 ? fa_time($row['installed_at']) : '-';
            $row['has_settings']   = PluginModel::parseJson($row['settings']) !== [] ? 1 : 0;
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 上传安装（本地 zip 包）
     * @return Response
     */
    #[AuthNode(title: '上传安装', module: '插件市场')]
    public function install(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        $zip = $this->uploadZip();
        $row = PluginInstaller::installZip($zip, 'upload');

        return $this->success([
            'code' => $row['code'],
            'name' => $row['name'],
        ], '插件「' . $row['name'] . '」安装成功，请启用后使用');
    }

    /**
     * 上传升级（本地 zip 包）
     * @return Response
     */
    #[AuthNode(title: '上传升级', module: '插件市场')]
    public function upgrade(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        $zip = $this->uploadZip();
        $row = PluginInstaller::upgradeZip($zip, 'upload');

        return $this->success([
            'code' => $row['code'],
            'version' => $row['version'],
        ], '插件「' . $row['name'] . '」已升级到 ' . $row['version']);
    }

    /**
     * 启用/停用
     * @return Response
     */
    #[AuthNode(title: '修改状态', module: '插件市场')]
    public function status(): Response
    {
        // 表格状态开关提交 {ids:[code], status}，也支持直接传 code
        $code = trim((string) $this->request->param('code', ''));
        if ($code === '') {
            $ids  = (array) $this->request->param('ids', []);
            $code = trim((string) ($ids[0] ?? ''));
        }
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($code === '') {
            return $this->error('请选择插件');
        }

        if ($status === 1) {
            PluginInstaller::enable($code);
            return $this->success([], '插件已启用');
        }
        PluginInstaller::disable($code);
        return $this->success([], '插件已停用');
    }

    /**
     * 卸载
     * @return Response
     */
    #[AuthNode(title: '卸载插件', module: '插件市场')]
    public function uninstall(): Response
    {
        $code  = trim((string) $this->request->param('code', ''));
        $purge = (int) $this->request->param('purge', 0) === 1;
        if ($code === '') {
            return $this->error('请选择插件');
        }
        PluginInstaller::uninstall($code, $purge);

        return $this->success([], '插件已卸载' . ($purge ? '（业务数据已清理）' : '（业务数据已保留）'));
    }

    /**
     * 插件设置（按 plugin.json settings schema 自动渲染）
     * @return Response
     */
    #[AuthNode(title: '插件设置', module: '插件市场')]
    public function settings(): Response
    {
        $code = trim((string) $this->request->param('code', ''));
        $row  = PluginModel::where('code', '=', $code)->find();
        if ($row === null) {
            return $this->error('插件不存在');
        }
        $schema = $row->settingSchema();
        if ($schema === []) {
            return $this->error('该插件没有可配置的设置项');
        }

        if (!$this->request->isPost()) {
            return $this->page('plugin/settings', [
                'page_title' => '插件设置 - ' . $row['name'],
                'code'       => $code,
                'schema'     => $schema,
                'values'     => $row->settingValues(),
                'form_url'   => '/admin/plugin/settings',
            ]);
        }

        $values = [];
        foreach ($schema as $key => $item) {
            $type = (string) ($item['type'] ?? 'text');
            $value = $this->request->param((string) $key, $item['default'] ?? '');
            if ($type === 'switch') {
                $value = (int) $value === 1 ? 1 : 0;
            } elseif ($type === 'number') {
                $value = is_numeric($value) ? $value + 0 : ($item['default'] ?? 0);
            }
            $values[(string) $key] = $value;
        }
        $row->save(['settings_values' => json_encode($values, JSON_UNESCAPED_UNICODE)]);

        return $this->success([], '设置已保存');
    }

    /**
     * 插件页面分发（菜单入口）
     * URL：/admin/plugin/run?code={code}&page={page}
     * @return Response
     */
    public function run(): Response
    {
        $code = trim((string) $this->request->param('code', ''));
        $page = trim((string) $this->request->param('page', 'index'));
        $page = $page !== '' ? preg_replace('/[^a-z0-9_]/i', '', $page) : 'index';

        $row = PluginModel::where('code', '=', $code)->where('status', '=', 1)->find();
        if ($row === null) {
            throw new ApiException(404, '插件不存在或未启用');
        }

        // 插件节点权限：超出自身节点范围的操作交由插件内部再校验
        $sign = 'admin/plugin_' . $code . '/' . $page;
        if (!$this->isSuper() && !fa_auth($sign)) {
            throw new ApiException(403, '无操作权限，请联系管理员分配节点：' . $sign);
        }

        $entry = trim((string) $row['entry']);
        $relative = preg_replace('/\.php$/i', '', $entry);
        $relative = preg_replace('#^src/#i', '', $relative);
        $class = 'FreeAdmin\\Plugin\\' . PluginRuntime::pascal($code) . '\\' . str_replace('/', '\\', $relative);

        if (!class_exists($class)) {
            $file = PluginRuntime::directory($code) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $entry);
            if (is_file($file)) {
                require_once $file;
            }
        }
        if (!class_exists($class)) {
            throw new ApiException(500, '插件入口类不存在：' . $class);
        }

        $instance = new $class();
        $method   = 'page' . PluginRuntime::pascal($page);
        if (method_exists($instance, 'page')) {
            $result = $instance->page($page, $this->request->param());
        } elseif (method_exists($instance, $method)) {
            $result = $instance->{$method}($this->request->param());
        } else {
            throw new ApiException(404, '插件未提供页面：' . $page);
        }

        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result)) {
            return Response::create($result, 'html');
        }
        throw new ApiException(500, '插件页面返回类型无效：' . gettype($result));
    }

    /**
     * 接收上传的 zip 包
     * @return string 本地路径
     */
    protected function uploadZip(): string
    {
        $file = $this->request->file('file');
        if ($file === null) {
            throw new ApiException(1, '请选择插件包（zip）');
        }
        $limit = (int) config('plugin.limits.package_size', 50 * 1024 * 1024);
        if ((int) $file->getSize() > $limit) {
            throw new ApiException(1, '插件包超过大小限制（' . round($limit / 1048576) . 'MB）');
        }
        if (strtolower((string) $file->extension()) !== 'zip') {
            throw new ApiException(1, '仅支持 zip 格式插件包');
        }

        $dir = root_path() . 'runtime' . DIRECTORY_SEPARATOR . 'temp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        try {
            $saved = $file->move($dir, 'plugin_upload_' . date('YmdHis') . '_' . mt_rand(1000, 9999) . '.zip');
        } catch (\Throwable $e) {
            Log::error('[plugin] 上传保存失败：' . $e->getMessage());
            throw new ApiException(1, '插件包保存失败：' . $e->getMessage());
        }

        return $saved->getPathname();
    }
}
