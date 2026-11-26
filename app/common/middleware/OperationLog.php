<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 操作日志中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\library\Node;
use app\common\service\LogService;
use Closure;
use think\facade\Config;
use think\facade\Session;
use think\Response;

/**
 * 操作日志记录
 * 规则：
 * 1) 仅记录 freeadmin.log.method 指定的请求方式（默认 POST/PUT/DELETE）
 * 2) 仅记录后台与业务应用（api 应用由 ApiService 单独记录接口日志）
 * 3) 命中 freeadmin.log.exclude 的节点不记录（登录、验证码、上传、日志列表）
 * 4) 参数中的敏感字段脱敏为 ***
 * 5) 日志写入在响应发送后（HttpEnd 事件）统一落库，不阻塞主流程
 */
class OperationLog
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $startAt = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        // 配置关闭时直接返回
        if (!Config::get('freeadmin.log.enable', true)) {
            return $response;
        }

        $method = strtoupper($request->method());
        $apps   = (array) Config::get('freeadmin.log.apps', ['admin']);
        $appName = (string) app()->http->getName();

        // 仅记录指定应用与请求方式
        if (!in_array($appName, $apps, true) || !in_array($method, (array) Config::get('freeadmin.log.method', ['POST', 'PUT', 'DELETE']), true)) {
            return $response;
        }

        $loc  = Node::locate($request);
        $sign = $loc['sign'];
        if (Node::inAllow($sign, (array) Config::get('freeadmin.log.exclude', []))) {
            return $response;
        }

        // 解析响应体，取业务码与提示（响应内容只读一次）
        [$code, $msg] = $this->parseResponse($response);

        LogService::push([
            'admin_id'    => (int) Session::get('admin.id', 0),
            'admin_name'  => (string) Session::get('admin.username', 'guest'),
            'app'         => $appName,
            'controller'  => $loc['controller'],
            'module'      => Node::parse($sign)[1] ?? '',
            'title'       => LogService::nodeTitle($sign),
            'url'         => '/' . ltrim((string) $request->url(), '/'),
            'method'      => $method,
            'params'      => LogService::maskParams($request->param()),
            'ip'          => (string) $request->ip(),
            'ua'          => mb_substr((string) $request->header('user-agent', ''), 0, 255),
            'code'        => $code,
            'msg'         => mb_substr($msg, 0, 255),
            'duration'    => (int) round((microtime(true) - $startAt) * 1000),
            'create_time' => time(),
        ]);

        return $response;
    }

    /**
     * 从响应对象中解析业务码与提示信息
     * @param Response $response
     * @return array{0:int,1:string}
     */
    protected function parseResponse(Response $response): array
    {
        try {
            // getData() 对 json 响应返回已编码字符串，这里统一解码
            $content = $response->getContent();
            $data    = json_decode((string) $content, true);
            if (is_array($data)) {
                return [(int) ($data['code'] ?? 0), (string) ($data['msg'] ?? '')];
            }
        } catch (\Throwable $e) {
            // 解析失败不影响主流程，按成功记录
        }
        return [0, ''];
    }
}
