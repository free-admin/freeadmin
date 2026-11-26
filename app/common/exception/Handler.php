<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 全局异常处理
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\exception;

use think\exception\Handle;
use think\exception\HttpException;
use think\facade\Log;
use think\Response;
use Throwable;
use think\App;

/**
 * 全局异常处理
 * 规则：
 * 1) ApiException → 按业务码返回 JSON
 * 2) 其它异常：调试模式返回 code=1 + 真实消息 + 堆栈；生产环境返回 code=500 固定文案并写日志
 * 3) HTTP 异常（404/405 等）：AJAX 返回 JSON，页面请求返回简易错误页
 * 4) 任何情况下不把 PHP 错误直接输出到页面
 */
class Handler extends Handle
{
    /**
     * 渲染异常为响应
     * @param \think\Request $request
     * @param Throwable      $e
     * @return Response
     */
    public function render($request, Throwable $e): Response
    {
        // 1) 业务异常
        if ($e instanceof ApiException) {
            return json([
                'code' => $e->getBusinessCode(),
                'msg'  => $e->getMessage(),
                'data' => $e->getPayload(),
            ])->code($this->httpCode($e->getBusinessCode()));
        }

        // 2) 验证异常（think-orm 之外框架自带的 ValidateException）
        if ($e instanceof \think\exception\ValidateException) {
            return json(['code' => 1, 'msg' => $e->getMessage(), 'data' => []]);
        }

        // 3) HTTP 异常（404 等）
        if ($e instanceof HttpException) {
            $status = $e->getStatusCode();
            if ($this->wantsJson($request)) {
                return json([
                    'code' => $status,
                    'msg'  => $this->httpMessage($status, $e->getMessage()),
                    'data' => [],
                ])->code($status);
            }
            return parent::render($request, $e);
        }

        // 4) 数据库异常在生产环境需要单独提示
        $debug  = (bool) $this->app->config->get('app.show_error_msg', false);
        $isDb   = $e instanceof \think\db\exception\DbException
            || $e instanceof \think\db\exception\PDOException
            || $e instanceof \PDOException;

        if ($debug) {
            return json([
                'code' => 1,
                'msg'  => $e->getMessage(),
                'data' => [
                    'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 40),
                    'file'  => $e->getFile() . ':' . $e->getLine(),
                    'type'  => get_class($e),
                ],
            ])->code(500);
        }

        $msg = $isDb ? '数据库繁忙，请稍后重试' : '系统繁忙，请稍后重试';
        return json(['code' => 500, 'msg' => $msg, 'data' => []])->code(500);
    }

    /**
     * 记录异常日志（生产环境必须落盘，便于排查）
     */
    public function report(Throwable $e): void
    {
        if ($e instanceof ApiException) {
            // 业务异常不写 error 级日志，避免污染
            return;
        }
        parent::report($e);
    }

    /**
     * 是否希望返回 JSON
     */
    protected function wantsJson($request): bool
    {
        return $request->isAjax()
            || fa_is_json_body($request)
            || str_contains($request->header('Accept', ''), 'application/json')
            || strpos($request->pathinfo(), 'api/') === 0;
    }

    /**
     * 业务码 → HTTP 状态码
     */
    protected function httpCode(int $code): int
    {
        return match ($code) {
            401     => 401,
            403     => 403,
            429     => 429,
            500     => 500,
            default => 200,
        };
    }

    /**
     * HTTP 状态文案
     */
    protected function httpMessage(int $status, string $message = ''): string
    {
        if ($message !== '') {
            return $message;
        }
        return match ($status) {
            404     => '请求的页面或资源不存在',
            405     => '请求方法不被允许',
            default => '请求异常',
        };
    }
}
