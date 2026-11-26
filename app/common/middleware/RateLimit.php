<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 接口限流中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\library\Node;
use app\common\service\ConfigService;
use Closure;
use think\facade\Cache;
use think\Response;

/**
 * 接口限流（固定窗口计数）
 * 顺序：CrossDomain → ApiLog → RateLimit → ApiCrypt → ApiAuth
 *
 * 规则：
 * 1) fa_config.api_rate_limit = 1 时开启，api_rate_max / api_rate_window 控制阈值
 * 2) 计数键：IP + 接口节点 + 请求方法；窗口内超过阈值返回 429
 * 3) 响应头下发 X-RateLimit-Limit / X-RateLimit-Remaining / Retry-After
 * 4) 缓存异常时放行，避免限流组件本身拖垮接口
 */
class RateLimit
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        if ((string) ConfigService::get('api_rate_limit', '1') !== '1') {
            return $next($request);
        }

        $max    = max(1, (int) ConfigService::get('api_rate_max', '120'));
        $window = max(1, (int) ConfigService::get('api_rate_window', '60'));
        $loc    = Node::locate($request);
        $key    = 'fa_rate:' . md5($request->ip() . '|' . $loc['sign'] . '|' . strtoupper((string) $request->method()));

        try {
            $now  = time();
            $hits = array_values(array_filter((array) Cache::get($key, []), static fn($t) => (int) $t > $now - $window));

            if (count($hits) >= $max) {
                $retry = max(1, $window - ($now - (int) min($hits)));
                return json([
                    'code' => 429,
                    'msg'  => '请求过于频繁，请 ' . $retry . ' 秒后重试',
                    'data' => ['limit' => $max, 'window' => $window, 'retry_after' => $retry],
                ], 429, [
                    'X-RateLimit-Limit'     => $max,
                    'X-RateLimit-Remaining' => 0,
                    'Retry-After'           => $retry,
                ]);
            }

            $hits[] = $now;
            Cache::set($key, $hits, $window);
        } catch (\Throwable $e) {
            // 缓存不可用时放行
            return $next($request);
        }

        return $next($request)->header([
            'X-RateLimit-Limit'     => $max,
            'X-RateLimit-Remaining' => max(0, $max - count($hits)),
            'X-RateLimit-Window'    => $window,
        ]);
    }
}