<?php
// +----------------------------------------------------------------------
// | FreeAdmin 安装状态检查中间件（全局）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\service\InstallService;
use Closure;
use think\facade\Config;
use think\Response;

/**
 * 未安装自动跳转安装向导
 * 规则：
 * 1) 已安装（runtime/install.lock 存在，或数据库探测到超级管理员）时直接放行
 * 2) 未安装时，仅放行安装应用与 OPTIONS 预检，其余请求跳转 /install
 * 3) AJAX / JSON 请求返回 code=4001 与安装地址，由前端自行跳转
 * 4) config('freeadmin.install.enable') 为 false 时不再拦截（用于关闭在线安装入口）
 * 注意：本中间件在多应用解析之前执行，应用名由 pathinfo 首段推导
 */
class InstallCheck
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        if (!Config::get('freeadmin.install.enable', true) || InstallService::installed()) {
            return $next($request);
        }

        if ($request->method(true) === 'OPTIONS' || in_array($this->currentApp($request), $this->allowApps(), true)) {
            return $next($request);
        }

        $url = $this->installUrl($request);

        if ($this->isJsonWant($request)) {
            return json([
                'code' => 4001,
                'msg'  => '系统尚未安装，请先完成安装向导',
                'data' => ['url' => $url],
            ]);
        }

        return redirect($url);
    }

    /**
     * 免拦截的应用名
     * @return array<int,string>
     */
    protected function allowApps(): array
    {
        $apps = (array) Config::get('freeadmin.install.allow_apps', ['install']);
        return array_map(static fn($app): string => strtolower((string) $app), $apps);
    }

    /**
     * 当前请求所属应用（多应用尚未解析，取 pathinfo 首段）
     * @param \think\Request $request
     * @return string
     */
    protected function currentApp($request): string
    {
        $path = trim((string) $request->pathinfo(), '/');
        if ($path === '') {
            return '';
        }
        $seg = explode('/', $path);
        return strtolower($seg[0]);
    }

    /**
     * 安装向导地址（兼容子目录部署）
     * @param \think\Request $request
     * @return string
     */
    protected function installUrl($request): string
    {
        $base = rtrim(str_replace('\\', '/', (string) $request->root()), '/');
        $path = (string) Config::get('freeadmin.install.url', '/install');

        return $base . '/' . ltrim($path, '/');
    }

    /**
     * 是否期望 JSON 响应（AJAX / JSON 报文 / Accept: json）
     * @param \think\Request $request
     * @return bool
     */
    protected function isJsonWant($request): bool
    {
        return $request->isAjax()
            || fa_is_json_body($request)
            || str_contains((string) $request->header('accept', ''), 'application/json');
    }
}
