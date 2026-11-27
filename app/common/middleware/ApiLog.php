<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 接口日志中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\service\ApiService;
use app\common\service\LogService;
use Closure;
use think\facade\Config;
use think\Response;

/**
 * API 接口日志
 * 顺序：CrossDomain → ApiLog → ApiCrypt → ApiAuth
 * 规则：
 * 1) 记录全部进入 api 应用的请求（含鉴权失败、签名失败），便于排查联调问题
 * 2) freeadmin.api.log_enable = false 时整体关闭
 * 3) 参数按 freeadmin.log.desensitize 脱敏，client_secret / password 一律不落库
 * 4) 异常请求同样记录（catch 后原样抛出，交给全局异常处理器输出）
 * 5) 实际写库在 HttpEnd 事件里由 ApiService::flush() 批量完成
 */
class ApiLog
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $startAt = microtime(true);

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->push($request, $startAt, $this->codeOf($e), mb_substr($e->getMessage(), 0, 255));
            throw $e;
        }

        [$code, $msg] = $this->parseResponse($response);
        $this->push($request, $startAt, $code, $msg);

        return $response;
    }

    /**
     * 压入一条接口日志
     * @param mixed  $request
     * @param float  $startAt
     * @param int    $code
     * @param string $msg
     * @return void
     */
    protected function push($request, float $startAt, int $code, string $msg): void
    {
        if (!Config::get('freeadmin.api.log_enable', true)) {
            return;
        }

        $token = (array) ($request->apiToken ?? []);

        ApiService::push([
            'client_id'   => (string) ($token['client_id'] ?? $request->header('X-Client-Id', '')),
            'api'         => '/' . ltrim((string) $request->url(), '/'),
            'method'      => strtoupper((string) $request->method()),
            'params'      => LogService::maskParams($this->safeParams($request)),
            'ip'          => (string) $request->ip(),
            'code'        => $code,
            'msg'         => $msg,
            'is_encrypt'  => !empty($request->apiEncrypted) || $request->header('X-Encrypt', '0') === '1' ? 1 : 0,
            'duration'    => (int) round((microtime(true) - $startAt) * 1000),
            'create_time' => time(),
        ]);
    }

    /**
     * 取请求参数（二进制/超长请求体不做解析，避免日志膨胀）
     * @param mixed $request
     * @return array
     */
    protected function safeParams($request): array
    {
        try {
            // 加密报文只记录密文长度，明文与密文原文均不落库
            if (!empty($request->apiEncrypted)) {
                return ['encrypt_len' => strlen((string) ($request->apiRawBody ?? ''))];
            }
            if (fa_is_json_body($request)) {
                $input = json_decode((string) $request->getContent(), true);
                if (is_array($input) && isset($input['encrypt'])) {
                    return ['encrypt_len' => strlen((string) $input['encrypt'])];
                }
            }
            return (array) $request->param();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 异常对象转业务码
     * @param \Throwable $e
     * @return int
     */
    protected function codeOf(\Throwable $e): int
    {
        $code = (int) $e->getCode();
        return $code > 0 ? $code : 1;
    }

    /**
     * 解析响应体里的业务码与提示
     * @param Response $response
     * @return array{0:int,1:string}
     */
    protected function parseResponse(Response $response): array
    {
        try {
            $data = json_decode((string) $response->getContent(), true);
            if (is_array($data)) {
                return [(int) ($data['code'] ?? 0), mb_substr((string) ($data['msg'] ?? ''), 0, 255)];
            }
        } catch (\Throwable $e) {
            // 忽略解析失败
        }
        return [0, ''];
    }
}
