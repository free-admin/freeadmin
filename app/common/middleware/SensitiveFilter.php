<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 敏感词过滤中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\exception\ApiException;
use app\common\library\Node;
use app\common\service\SensitiveService;
use Closure;
use think\Response;

/**
 * 提交内容敏感词过滤
 * 顺序：admin（FormToken 之后）/ api（ApiCrypt 之后，拿到明文参数）
 *
 * 规则：
 * 1) 仅扫描 POST / PUT / PATCH / DELETE 的请求参数，GET 查询不受影响
 * 2) 词库管理自身、登录、配置、上传等控制器跳过（否则无法维护词库）
 * 3) block 模式：命中即抛 422；replace 模式：替换后回写请求参数
 * 4) 密码 / 令牌 / 文件等字段不参与检测
 */
class SensitiveFilter
{
    /** 跳过的控制器（小写） */
    protected const SKIP_CONTROLLERS = ['sensitive', 'login', 'auth', 'config', 'upload', 'install', 'doc'];

    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        if (!$this->shouldScan($request)) {
            return $next($request);
        }

        try {
            $post = (array) $request->post();
            if ($post === []) {
                return $next($request);
            }

            if (SensitiveService::mode() === 'replace') {
                $clean = SensitiveService::filterArray($post);
                if ($clean !== $post) {
                    $request->withPost($clean);
                    if (fa_is_json_body($request)) {
                        $request->withInput((string) json_encode($clean, JSON_UNESCAPED_UNICODE));
                    }
                    // 让 param() 重新合并参数（前置中间件可能已触发过取参缓存）
                    $request->setRoute([]);
                }
            } else {
                $hit = SensitiveService::scanArray($post);
                if ($hit !== '') {
                    throw new ApiException(422, '提交内容包含敏感词「' . $hit . '」，请修改后重试');
                }
            }
        } catch (ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // 词库不可用时不阻断业务
        }

        return $next($request);
    }

    /**
     * 是否需要扫描本次请求
     * @param mixed $request
     * @return bool
     */
    protected function shouldScan($request): bool
    {
        $method = strtoupper((string) $request->method());
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        $loc = Node::locate($request);
        return !in_array(strtolower($loc['controller']), self::SKIP_CONTROLLERS, true);
    }
}