<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 应用控制器基类
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\base;

use app\common\exception\ApiException;
use app\common\library\Encrypt;
use app\common\library\Node;
use app\common\service\NodeService;
use think\App;
use think\facade\Db;
use think\Response;

/**
 * API 应用基类
 * 与后台完全隔离：不读 Session，登录态由 Token 中间件写入 request->apiUser
 * 支持两种返回模式：
 *   明文：{"code":0,"msg":"","data":{}}
 *   加密：{"code":0,"msg":"","encrypt":"base64密文"}（请求头 X-Encrypt: 1 时）
 */
abstract class BaseApiController
{
    /** @var App */
    protected App $app;

    /** @var \think\Request */
    protected $request;

    /** 当前 Token 关联的客户端标识 */
    protected string $clientId = '';

    /** 当前 Token 关联的管理员 ID（0 表示纯客户端 Token） */
    protected int $apiAdminId = 0;

    /** 当前 Token 关联的客户端用户 ID（0 表示非会员 Token） */
    protected int $apiUserId = 0;

    /** Token 记录（fa_api_token 或 fa_user_token 行） */
    protected array $apiToken = [];

    /** 当前应用 view 目录（API 文档页使用，绝不使用公共 view 目录） */
    protected string $viewPath = '';

    public function __construct(App $app)
    {
        $this->app     = $app;
        $this->request = $app->request;
        // Token 中间件解析结果
        $this->apiToken = (array) ($app->request->apiToken ?? []);
        $this->clientId = (string) ($this->apiToken['client_id'] ?? $app->request->header('X-Client-Id', ''));
        $this->apiAdminId = (int) ($this->apiToken['admin_id'] ?? 0);
        $this->apiUserId  = (int) ($this->apiToken['user_id'] ?? 0);
        $this->viewPath   = $app->getAppPath() . 'view' . DIRECTORY_SEPARATOR;

        $this->initialize();
    }

    protected function initialize(): void
    {
    }

    // ------------------------------------------------------------------
    // 视图（仅在线接口文档页使用）
    // ------------------------------------------------------------------

    /**
     * 渲染应用内模板（完整 HTML，不套后台布局）
     * @param string $template 相对当前应用 view 目录，如 doc/index
     * @param array  $vars
     * @return Response
     */
    protected function view(string $template, array $vars = []): Response
    {
        $file = $this->viewPath . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, trim($template, '/')) . '.html';
        if (!is_file($file)) {
            throw new ApiException(500, '模板不存在：' . $template);
        }
        return Response::create($file, 'view')->assign($vars);
    }

    // ------------------------------------------------------------------
    // 返回封装
    // ------------------------------------------------------------------

    /**
     * 成功返回（自动按请求头决定是否加密）
     * @param mixed  $data
     * @param string $msg
     * @return Response
     */
    protected function apiSuccess(mixed $data = [], string $msg = ''): Response
    {
        return $this->respond(0, $msg, $data);
    }

    /**
     * 失败返回（失败信息一律明文，便于客户端处理）
     * @param string $msg
     * @param int    $code
     * @param mixed  $data
     * @return Response
     */
    protected function apiError(string $msg = '请求失败', int $code = 1, mixed $data = []): Response
    {
        return $this->respond($code, $msg, $data, false);
    }

    /**
     * 统一输出
     * @param int    $code
     * @param string $msg
     * @param mixed  $data
     * @param bool   $allowEncrypt 是否允许加密（错误时不加密）
     * @return Response
     */
    protected function respond(int $code, string $msg, mixed $data, bool $allowEncrypt = true): Response
    {
        // 加密开关：请求头 X-Encrypt=1 且配置开启
        $needEncrypt = $allowEncrypt
            && $this->request->header('X-Encrypt', '0') === '1'
            && (bool) config('freeadmin.api.enable_crypt');

        if ($needEncrypt) {
            $body = [
                'code'    => $code,
                'msg'     => $msg,
                'encrypt' => Encrypt::encrypt(is_array($data) ? $data : ['data' => $data]),
            ];
        } else {
            $body = [
                'code' => $code,
                'msg'  => $msg,
                'data' => $data,
            ];
        }

        return json($body);
    }

    /**
     * 分页列表返回
     * @param array $list
     * @param int   $count
     * @return Response
     */
    protected function apiTable(array $list, int $count): Response
    {
        return $this->apiSuccess(['list' => $list, 'count' => $count, 'page' => $this->pageParam()[0], 'limit' => $this->pageParam()[1]]);
    }

    // ------------------------------------------------------------------
    // 参数
    // ------------------------------------------------------------------

    /**
     * 分页参数
     * @return array{0:int,1:int}
     */
    protected function pageParam(): array
    {
        $page  = max(1, (int) $this->request->param('page', 1));
        $limit = min(100, max(1, (int) $this->request->param('limit', 20)));
        return [$page, $limit];
    }

    /**
     * 白名单取参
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
     * 取客户端标识
     * @return string
     */
    protected function clientId(): string
    {
        return $this->clientId;
    }

    /**
     * 要求登录（Token 已解析出 admin_id），否则 401
     * @return int
     */
    protected function needAdminId(): int
    {
        if ($this->apiAdminId <= 0) {
            throw new ApiException(401, '该接口需要绑定管理员身份的 Token');
        }
        return $this->apiAdminId;
    }

    /**
     * 要求客户端用户登录（Token 已解析出 user_id），否则 401
     * @return int
     */
    protected function needUserId(): int
    {
        if ($this->apiUserId <= 0) {
            throw new ApiException(401, '该接口需要客户端用户登录令牌');
        }
        return $this->apiUserId;
    }

    /**
     * API 节点与后台 RBAC 打通（需求文档 8.1）
     * 令牌未绑定管理员时按客户端凭证放行；绑定管理员时校验其角色是否拥有该节点
     * @param string $sign 形如 api/user/list
     * @return void
     */
    protected function needNode(string $sign = ''): void
    {
        // 纯客户端令牌（未绑定管理员）已由 ApiAuth 校验客户端凭证，此处直接放行
        if ($this->apiAdminId <= 0) {
            return;
        }
        $sign = strtolower(trim($sign, '/'));
        if ($sign === '') {
            $sign = Node::current($this->request);
        }
        if ($sign === '' || NodeService::adminHasNode($this->apiAdminId, $sign)) {
            return;
        }
        throw new ApiException(403, '无接口访问权限：' . $sign);
    }

    /**
     * 事务包装
     * @param callable $callback
     * @return mixed
     */
    protected function transaction(callable $callback): mixed
    {
        return Db::transaction($callback);
    }

    /**
     * 执行验证器
     * @param string $class
     * @param array  $data
     * @param string $scene
     * @return void
     */
    protected function validate(string $class, array $data, string $scene = ''): void
    {
        if (!class_exists($class)) {
            throw new ApiException(500, '验证器不存在：' . $class);
        }
        $validator = new $class();
        if (method_exists($validator, 'setDb')) {
            $validator->setDb($this->app->db);
        }
        if ($scene !== '') {
            $validator->scene($scene);
        }
        if (!$validator->check($data)) {
            throw new ApiException(422, (string) $validator->getError());
        }
    }
}
