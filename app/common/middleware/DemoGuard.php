<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 演示模式写操作拦截中间件
// | 开启条件：.env [APP] DEMO_MODE = true（对应 config/freeadmin.php 的 demo.enable）
// | 规则：GET/HEAD/OPTIONS 浏览请求放行；其余写方法仅 demo.allow 白名单可提交
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\library\Node;
use Closure;
use think\facade\Config;
use think\Response;

class DemoGuard
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        if (!(bool) Config::get('freeadmin.demo.enable', false)) {
            return $next($request);
        }

        // 浏览类请求一律放行
        if (in_array(strtoupper((string) $request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        // 白名单：登录相关与个人偏好（不触碰业务数据）
        $sign  = Node::locate($request)['sign'];
        $allow = (array) Config::get('freeadmin.demo.allow', []);
        if (in_array($sign, $allow, true)) {
            return $next($request);
        }

        return json([
            'code' => 403,
            'msg'  => '演示模式已开启：仅可浏览，禁止新增 / 修改 / 删除',
            'data' => [],
        ]);
    }
}