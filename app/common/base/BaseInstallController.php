<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 安装应用控制器基类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\base;

use app\common\exception\ApiException;
use app\common\service\InstallService;
use think\App;
use think\facade\App as AppFacade;
use think\facade\Session;
use think\Response;
use think\Validate;

/**
 * 安装向导基类
 * 与后台/接口基类完全隔离：系统尚未安装，数据库、配置表、权限节点都不可用，
 * 因此这里禁止出现任何依赖 fa_ 数据表与 fa_config() 的逻辑。
 * 职责：
 * 1) 独立渲染安装页（完整 HTML 文档，不套后台布局）
 * 2) 统一 JSON 返回格式（code/msg/data）
 * 3) 向导令牌：会话级一次性令牌，防止安装接口被外部直接调用
 */
abstract class BaseInstallController
{
    /** @var App */
    protected App $app;

    /** @var \think\Request */
    protected $request;

    /** 视图根目录（app/install/view） */
    protected string $viewPath = '';

    /** 会话令牌键名 */
    protected const TOKEN_KEY = '__install_token__';

    public function __construct(App $app)
    {
        $this->app      = $app;
        $this->request  = $app->request;
        $this->viewPath = $app->getAppPath() . 'view' . DIRECTORY_SEPARATOR;
    }

    // ------------------------------------------------------------------
    // 视图
    // ------------------------------------------------------------------

    /**
     * 渲染完整 HTML 页面（安装向导不依赖任何后台模板）
     * @param string $template 相对 app/install/view 的模板名，如 index/index
     * @param array  $vars     模板变量
     * @return Response
     */
    protected function page(string $template, array $vars = []): Response
    {
        $file = $this->viewPath . $template . '.html';
        if (!is_file($file)) {
            throw new ApiException(500, '安装页模板缺失：install/view/' . $template . '.html');
        }
        return Response::create($file, 'view')->assign(array_merge($this->pageVars(), $vars));
    }

    /**
     * 页面公共变量
     * @return array
     */
    protected function pageVars(): array
    {
        // 不用 request->root()：部分 Nginx 配置下会把 /install 误判为入口目录，
        // 导致接口地址变成 /install/install/xxx（见 InstallService::sitePrefix）
        $base = InstallService::sitePrefix($this->request);

        return [
            'site_name'    => 'FreeAdmin',
            'version'      => (string) config('freeadmin.version'),
            'framework'    => AppFacade::version(),
            'php_version'  => PHP_VERSION,
            'token'        => $this->token(),
            'base_url'     => $base,
            'static_base'  => $base . '/static',
            'install_url'  => InstallService::installUrl($this->request),
        ];
    }

    // ------------------------------------------------------------------
    // JSON 返回
    // ------------------------------------------------------------------

    /**
     * 成功返回
     * @param mixed  $data
     * @param string $msg
     * @return Response
     */
    protected function success(mixed $data = [], string $msg = '操作成功'): Response
    {
        return json(['code' => 0, 'msg' => $msg, 'data' => $data]);
    }

    /**
     * 失败返回
     * @param string $msg
     * @param int    $code
     * @param mixed  $data
     * @return Response
     */
    protected function error(string $msg = '操作失败', int $code = 1, mixed $data = []): Response
    {
        return json(['code' => $code, 'msg' => $msg, 'data' => $data]);
    }

    // ------------------------------------------------------------------
    // 令牌
    // ------------------------------------------------------------------

    /**
     * 获取（必要时生成）向导令牌
     * @return string
     */
    protected function token(): string
    {
        $stored = Session::get(self::TOKEN_KEY);
        if (is_array($stored) && (string) ($stored['value'] ?? '') !== '') {
            return (string) $stored['value'];
        }

        $token = fa_str_random(32);
        Session::set(self::TOKEN_KEY, ['value' => $token, 'time' => time()]);
        return $token;
    }

    /**
     * 校验向导令牌，失败抛 403
     * @return void
     */
    protected function checkToken(): void
    {
        $stored = Session::get(self::TOKEN_KEY);
        $value  = is_array($stored) ? (string) ($stored['value'] ?? '') : '';
        $time   = is_array($stored) ? (int) ($stored['time'] ?? 0) : 0;
        $expire = (int) config('freeadmin.install.token_expire', 7200);

        if ($value === '' || $value !== (string) $this->request->param('__token__', '')) {
            throw new ApiException(403, '安装令牌无效，请刷新页面后重试');
        }
        if ($expire > 0 && $time > 0 && time() - $time > $expire) {
            Session::delete(self::TOKEN_KEY);
            throw new ApiException(403, '安装页面已超时，请刷新页面后重试');
        }
    }

    /**
     * 作废向导令牌（安装成功后调用）
     * @return void
     */
    protected function destroyToken(): void
    {
        Session::delete(self::TOKEN_KEY);
    }

    /**
     * 白名单方式接收参数
     * @param array $fields
     * @return array
     */
    protected function only(array $fields): array
    {
        $data = [];
        foreach ($fields as $field) {
            $value = $this->request->param($field, null);
            if ($value !== null) {
                $data[$field] = is_array($value) ? $value : trim((string) $value);
            }
        }
        return $data;
    }

    /**
     * 执行验证器（不注入 Db，安装阶段数据库尚不可用）
     * @param string $class 验证器类名
     * @param array  $data  待验证数据
     * @param string $scene 场景
     * @return void 失败抛出 ApiException(422)
     */
    protected function validate(string $class, array $data, string $scene = ''): void
    {
        if (!class_exists($class)) {
            throw new ApiException(500, '验证器不存在：' . $class);
        }
        /** @var Validate $validator */
        $validator = new $class();
        if ($scene !== '') {
            $validator->scene($scene);
        }
        if (!$validator->check($data)) {
            throw new ApiException(422, (string) $validator->getError());
        }
    }
}
