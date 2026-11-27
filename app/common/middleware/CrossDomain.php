<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 跨域中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use Closure;
use think\facade\Config;
use think\Response;

/**
 * 跨域处理（API 专用，放在中间件链首位）
 * 规则：
 * 1) OPTIONS 预检直接返回 204 与允许头信息
 * 2) 允许来源从 config('freeadmin.api.allow_origin') 读取，支持通配 *，
 *    多个来源用逗号分隔；命中时回显具体 Origin，避免带凭证场景下使用 *
 * 3) 暴露加密相关响应头，方便客户端读取 X-Encrypt、X-Sign
 */
class CrossDomain
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $allowOrigin = $this->allowOrigin($request);

        if ($request->method(true) === 'OPTIONS') {
            return Response::create()->code(204)->header($this->headers($allowOrigin));
        }

        /** @var Response $response */
        $response = $next($request);
        return $response->header($this->headers($allowOrigin));
    }

    /**
     * 组装跨域响应头
     * @param string $origin
     * @return array
     */
    protected function headers(string $origin): array
    {
        return [
            'Access-Control-Allow-Origin'      => $origin,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods'     => 'GET,POST,PUT,PATCH,DELETE,OPTIONS',
            'Access-Control-Allow-Headers'     => 'Authorization,Content-Type,X-Requested-With,X-Client-Id,X-Timestamp,X-Nonce,X-Sign,X-Encrypt,X-CSRF-TOKEN',
            'Access-Control-Expose-Headers'    => 'X-Encrypt,X-Sign,X-Token',
            'Access-Control-Max-Age'           => '1728000',
        ];
    }

    /**
     * 计算实际回显的 Origin
     * @param \think\Request $request
     * @return string
     */
    protected function allowOrigin($request): string
    {
        $config  = (string) Config::get('freeadmin.api.allow_origin', '*');
        $request = (string) $request->header('origin', '');

        if ($config === '*' || $config === '') {
            // 未限制来源时回显请求 Origin，兼容携带凭证的浏览器要求
            return $request !== '' ? $request : '*';
        }

        $list = array_filter(array_map('trim', explode(',', $config)));
        foreach ($list as $rule) {
            if ($rule === $request) {
                return $request;
            }
            // 支持 *.example.com 形式
            if (str_starts_with($rule, '*.')) {
                $suffix = substr($rule, 1); // .example.com
                $host   = (string) parse_url($request, PHP_URL_HOST);
                if ($host !== '' && str_ends_with('.' . $host, $suffix)) {
                    return $request;
                }
            }
        }

        // 不在白名单内时回显第一个允许来源，保持响应头合法
        return $list[0] ?? '*';
    }
}
