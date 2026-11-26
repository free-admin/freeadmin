<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 表单令牌与防重复提交中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\exception\ApiException;
use Closure;
use think\facade\Config;
use think\facade\Session;
use think\Response;

/**
 * 表单令牌校验（CSRF + 防重复提交）
 * 规则：
 * 1) 会话内维护一个 __token__，页面渲染时输出到隐藏域，AJAX 通过
 *    请求头 X-CSRF-TOKEN 或字段 __token__ 携带
 * 2) 仅对写操作（POST/PUT/DELETE）校验，GET 直接放行
 * 3) API 应用不校验令牌（由签名机制代替）
 * 4) 同一表单在 freeadmin.form_token.duplicate_period 秒内重复提交相同参数将被拒绝
 */
class FormToken
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $config = Config::get('freeadmin.form_token');
        // 未开启或非写请求，直接放行并确保令牌存在
        if (empty($config['enable'])) {
            $this->issue();
            return $next($request);
        }

        $method = strtoupper($request->method());
        if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
            $this->issue();
            return $next($request);
        }

        // API 应用使用签名校验，跳过表单令牌
        $appName = (string) app()->http->getName();
        if ($appName === 'api') {
            return $next($request);
        }

        $field = (string) ($config['field'] ?? '__token__');
        $token = (string) ($request->header('X-CSRF-TOKEN') ?: $request->param($field, ''));
        $live  = (string) Session::get('__token__', '');

        if ($live === '' || $token === '' || !hash_equals($live, $token)) {
            throw new ApiException(419, '表单令牌已失效，请刷新页面后重新提交');
        }

        // 防重复提交：相同 URL + 相同参数在短时间内只允许一次
        $period = (int) ($config['duplicate_period'] ?? 3);
        if ($period > 0) {
            $fingerprint = 'fa_submit_' . md5($request->url() . '|' . serialize(
                // 排除令牌字段本身
                array_diff_key($request->param(), [$field => ''])
            ));
            $last = Session::get($fingerprint, 0);
            if ($last > 0 && (time() - $last) < $period) {
                throw new ApiException(1, '请勿重复提交表单');
            }
            Session::set($fingerprint, time());
        }

        return $next($request);
    }

    /**
     * 签发令牌（会话内唯一，供视图与 AJAX 使用）
     * @return void
     */
    protected function issue(): void
    {
        if (!Session::has('__token__')) {
            Session::set('__token__', bin2hex(random_bytes(16)));
        }
    }
}
