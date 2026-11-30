<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 在线接口文档
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\api\support\ApiRoutes;
use app\common\attribute\ApiDoc as ApiDocAttr;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\exception\ApiException;
use app\common\library\Encrypt;
use app\common\library\crypt\Sign;
use app\common\library\Node;
use app\common\model\AuthNode as AuthNodeModel;
use app\common\service\ApiService;
use think\Request;
use think\Response;

/**
 * 接口文档
 * index  渲染应用内文档页 app/api/view/doc.html
 * data   反射 app/api/controller 下的 public 方法，输出接口元数据
 * debug  在线调试（仅 APP_DEBUG=true 且来源 IP 在 api.ip_whitelist 内开放）
 *
 * 安全：文档与调试输出中永不出现 aes_key / sign_secret / client_secret 原文
 */
class Doc extends BaseApiController
{
    /**
     * 接口文档页面
     * @return Response
     */
    #[AuthNode(title: '接口文档页面', module: '接口文档')]
    #[ApiDoc(title: '接口文档页面', group: '接口文档', needToken: false, param: '无', return: 'HTML 页面')]
    public function index(): Response
    {
        $versions = [];
        $default  = ApiRoutes::defaultVersion();
        $current  = $this->currentVersion();
        foreach (ApiRoutes::versions() as $version => $prefix) {
            $versions[] = [
                'version' => $version,
                'prefix'  => $prefix,
                'default' => $version === $default ? 1 : 0,
                'current' => $version === $current ? 1 : 0,
            ];
        }

        return $this->view('doc', [
            'site_name' => (string) fa_config('site_name', 'FreeAdmin'),
            'version'   => (string) config('freeadmin.version'),
            'data_url'  => ApiRoutes::url($current . '/doc/data'),
            'debug_url' => ApiRoutes::url($current . '/doc/debug'),
            'prefix'    => ApiRoutes::prefix($current),
            'versions'  => json_encode($versions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'current_version' => $current,
            'debug_on'  => $this->debugAllowed(),
        ]);
    }

    /**
     * 当前文档页所属版本（/api/v2/doc/index → v2，未带版本段时取默认版本）
     * @return string
     */
    protected function currentVersion(): string
    {
        $segments = array_values(array_filter(explode('/', strtolower(trim((string) $this->request->pathinfo(), '/')))));
        $versions = ApiRoutes::versions();
        if ($segments !== [] && isset($versions[$segments[0]])) {
            return $segments[0];
        }
        return ApiRoutes::defaultVersion();
    }

    /**
     * 全部接口元数据（供文档页渲染与 Markdown 导出）
     * @return Response
     */
    #[AuthNode(title: '接口元数据', module: '接口文档')]
    #[ApiDoc(
        title: '接口元数据',
        group: '接口文档',
        needToken: false,
        param: 'app:string:否:保留字段，暂无用途',
        return: '{"meta":{...},"headers":[...],"groups":[{"name":"鉴权","items":[...]}]}'
    )]
    public function data(): Response
    {
        $version = strtolower(trim((string) $this->request->param('version', '')));
        $groups  = $this->collect();
        if ($version !== '') {
            // 按版本过滤文档条目（v1 的 name 不带版本段，v2+ 带版本段）
            foreach ($groups as &$group) {
                $group['items'] = array_values(array_filter((array) ($group['items'] ?? []), static function (array $item) use ($version): bool {
                    return ($item['version'] ?? '') === $version;
                }));
            }
            unset($group);
            $groups = array_values(array_filter($groups, static function (array $group): bool {
                return ($group['items'] ?? []) !== [];
            }));
        }

        return $this->apiSuccess([
            'meta'    => $this->meta(),
            'headers' => $this->headerSpec(),
            'groups'  => $groups,
        ]);
    }

    /**
     * 在线调试
     * @return Response
     */
    #[AuthNode(title: '接口在线调试', module: '接口文档')]
    #[ApiDoc(
        title: '接口在线调试',
        group: '接口文档',
        needToken: false,
        param: 'api:string:是:接口地址，如 /api/v1/user/list|params:json:否:请求参数 JSON|token:string:否:访问令牌|client_id:string:否:客户端标识，默认取配置首个|encrypt:int:否:1 表示按加密报文预览',
        return: '{"request":{...},"response":{"http_code":200,"body":{...}}}'
    )]
    public function debug(): Response
    {
        if (!$this->debugAllowed()) {
            throw new ApiException(403, '在线调试仅在开发环境开放（需 APP_DEBUG=true 且来源 IP 在 freeadmin.api.ip_whitelist 中）');
        }

        $api     = (string) $this->request->param('api', '');
        $route   = ApiRoutes::find($api);
        if ($route === null) {
            throw new ApiException(404, '接口未在 app/api/route/app.php 注册：' . $api);
        }

        $params  = $this->parseParam($this->request->param('params', ''));
        $token   = (string) $this->request->param('token', '');
        $clientId = (string) $this->request->param('client_id', '');
        if ($clientId === '') {
            $clients    = ApiService::clients();
            $clientId   = (string) ($clients[0]['client_id'] ?? '');
        }
        $encrypt = (int) $this->request->param('encrypt', 0) === 1;

        $preview = $this->preview($route, $params, $token, $clientId, $encrypt);

        return $this->apiSuccess([
            'request'  => $preview,
            'response' => $this->dispatch($route, $params, $token, $preview),
        ], '调试完成');
    }

    // ------------------------------------------------------------------
    // 文档数据
    // ------------------------------------------------------------------

    /**
     * 全局说明
     * @return array
     */
    protected function meta(): array
    {
        $clients = [];
        foreach (ApiService::clients() as $client) {
            $clients[] = [
                'client_id' => (string) $client['client_id'],
                'remark'    => (string) $client['remark'],
            ];
        }

        $versions = [];
        foreach (ApiRoutes::versions() as $version => $prefix) {
            $versions[] = [
                'version'  => $version,
                'prefix'   => $prefix,
                'base_url' => $this->request->domain() . $prefix,
                'default'  => $version === ApiRoutes::defaultVersion() ? 1 : 0,
            ];
        }

        return [
            'base_url'      => $this->request->domain() . (string) config('freeadmin.api.prefix', '/api/v1'),
            'prefix'        => (string) config('freeadmin.api.prefix', '/api/v1'),
            'default_version' => ApiRoutes::defaultVersion(),
            'versions'      => $versions,
            'encrypt_enable' => (bool) config('freeadmin.api.enable_crypt'),
            'token_expire'  => (int) config('freeadmin.api.token_expire'),
            'refresh_expire' => (int) config('freeadmin.api.refresh_expire'),
            'sign_expire'   => (int) config('freeadmin.api.sign_expire'),
            'nonce_expire'  => (int) config('freeadmin.api.nonce_expire'),
            'bind_ip'       => (bool) config('freeadmin.api.bind_ip'),
            'debug_enable'  => $this->debugAllowed(),
            'clients'       => $clients,
            'crypt_white'   => (array) config('freeadmin.api.crypt_whitelist'),
            'auth_white'    => (array) config('freeadmin.api.auth_whitelist'),
            'crypto'        => [
                'cipher'        => Encrypt::CIPHER,
                'body_format'   => '{"encrypt":"base64(随机IV(16字节) + 密文)"}',
                'sign_algo'     => 'HMAC-SHA256',
                'sign_string'   => "METHOD\\nPATH\\nTIMESTAMP\\nNONCE\\nMD5(BODY)",
                'sign_headers'  => 'X-Client-Id, X-Timestamp, X-Nonce, X-Sign',
                'replay'        => 'timestamp 偏差 ≤ ' . (int) config('freeadmin.api.sign_expire')
                    . ' 秒，nonce ' . (int) config('freeadmin.api.nonce_expire') . ' 秒内不可重复',
            ],
        ];
    }

    /**
     * 请求头说明（文档页展示）
     * @return array<int,array{name:string,required:string,desc:string}>
     */
    protected function headerSpec(): array
    {
        return [
            ['name' => 'Authorization', 'required' => '是', 'desc' => 'Bearer {access_token}，白名单接口可省略'],
            ['name' => 'Content-Type', 'required' => '是', 'desc' => 'application/json'],
            ['name' => 'X-Client-Id', 'required' => '是', 'desc' => '客户端标识，用于签名与日志'],
            ['name' => 'X-Timestamp', 'required' => '是', 'desc' => '秒级时间戳，与服务器时差不得超过 ' . (int) config('freeadmin.api.sign_expire') . ' 秒'],
            ['name' => 'X-Nonce', 'required' => '是', 'desc' => '不少于 8 位的随机串，有效期内不可重复'],
            ['name' => 'X-Sign', 'required' => '是', 'desc' => 'HMAC-SHA256 签名（小写十六进制）'],
            ['name' => 'X-Encrypt', 'required' => '否', 'desc' => '置 1 时响应体的 data 会被加密为 encrypt 字段'],
        ];
    }

    /**
     * 反射收集全部接口（默认版本扫 controller 顶层，v2+ 扫描 controller/{版本} 子目录）
     * @return array<int,array{name:string,items:array}>
     */
    protected function collect(): array
    {
        $default = ApiRoutes::defaultVersion();
        $groups  = [];
        foreach (ApiRoutes::versionDirs() as $version => $dir) {
            $namespace = 'app\\api\\controller' . ($version === $default ? '' : '\\' . $version);
            foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
                $class = $namespace . '\\' . basename((string) $file, '.php');
                if (!class_exists($class)) {
                    continue;
                }
                $ref = new \ReflectionClass($class);
                if ($ref->isAbstract() || !$ref->isSubclassOf(BaseApiController::class)) {
                    continue;
                }

                foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getDeclaringClass()->getName() !== $ref->getName()
                        || str_starts_with($method->getName(), '__')) {
                        continue;
                    }
                    $prefix = $version !== $default ? $version . '/' : '';
                    $action = Node::normalize($method->getName());
                    $short  = $ref->getShortName();
                    $name   = $prefix . ApiRoutes::controller($short) . '/' . $action;
                    $route  = ApiRoutes::find($name);
                    if ($route === null) {
                        // 内置接口（ClientAuth 等）使用合并小写名字，回退匹配
                        $name  = $prefix . strtolower($short) . '/' . $action;
                        $route = ApiRoutes::find($name);
                    }
                    if ($route === null) {
                        // 未在路由注册的 public 方法不对外提供，自然不进文档
                        continue;
                    }
                    $item = $this->item($method, $route, $name);
                    $groups[$item['group']][] = $item;
                }
            }
        }

        $out = [];
        foreach ($groups as $groupName => $items) {
            $out[] = ['name' => (string) $groupName, 'items' => $items];
        }
        return $out;
    }

    /**
     * 单个接口条目
     * @param \ReflectionMethod $method
     * @param array             $route ApiRoutes 条目
     * @param string            $name  controller/action
     * @return array
     */
    protected function item(\ReflectionMethod $method, array $route, string $name): array
    {
        $attr  = $this->attribute($method);
        $block = $this->parseDocblock($method);

        // 注解可能缺省（未标 #[ApiDoc] 的对外方法），一律回落到方法注释
        $title      = (string) ($attr?->title ?: ($block['title'] !== '' ? $block['title'] : $route['desc']));
        $paramSpec  = (string) ($attr?->param ?? '');
        $returnSpec = (string) ($attr?->return ?? '');
        $param      = $paramSpec !== '' ? $this->parseParamSpec($paramSpec) : $block['params'];
        $return     = $returnSpec !== '' ? $this->decodeReturn($returnSpec) : $block['return'];

        return [
            'name'         => $name,
            'version'      => (string) ($route['version'] ?? ApiRoutes::versionOf($name)),
            'sign'         => ApiRoutes::sign($name),
            'path'         => ApiRoutes::url($name),
            'method'       => $route['method'],
            'title'        => $title,
            'group'        => $attr !== null && $attr->group !== '' ? $attr->group : '默认分组',
            'need_token'   => $attr === null ? true : $attr->needToken,
            'need_encrypt' => $attr === null ? false : $attr->needEncrypt,
            'params'       => $param,
            'response'     => $return,
            'node'         => $this->nodeTitle($name),
        ];
    }

    /**
     * 取方法上的 ApiDoc 注解
     * @param \ReflectionMethod $method
     * @return ApiDocAttr|null
     */
    protected function attribute(\ReflectionMethod $method): ?ApiDocAttr
    {
        $attrs = $method->getAttributes(ApiDocAttr::class);
        if ($attrs === []) {
            return null;
        }
        try {
            return $attrs[0]->newInstance();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 解析 #[ApiDoc] 的 param 文本
     * 格式：字段名:类型:是否必填:说明，多个用 | 分隔
     * @param string $text
     * @return array<int,array{name:string,type:string,required:string,desc:string}>
     */
    protected function parseParamSpec(string $text): array
    {
        if (trim($text) === '' || str_starts_with(trim($text), '无')) {
            return [];
        }
        $list = [];
        foreach (explode('|', $text) as $row) {
            $row = trim($row);
            if ($row === '') {
                continue;
            }
            $cols  = array_map('trim', explode(':', $row, 4));
            $list[] = [
                'name'     => $cols[0] ?? '',
                'type'     => $cols[1] ?? 'string',
                'required' => $cols[2] ?? '否',
                'desc'     => $cols[3] ?? '',
            ];
        }
        return $list;
    }

    /**
     * 返回示例（JSON 字符串转结构，非法 JSON 时原样输出文本）
     * @param string $text
     * @return mixed
     */
    protected function decodeReturn(string $text): mixed
    {
        $json = json_decode($text, true);
        return json_last_error() === JSON_ERROR_NONE ? $json : $text;
    }

    /**
     * 回落到方法注释解析（@title/@param/@return）
     * @param \ReflectionMethod $method
     * @return array{title:string,params:array,return:string}
     */
    protected function parseDocblock(\ReflectionMethod $method): array
    {
        $title  = '';
        $params = [];
        $return = '';

        foreach (preg_split('/\r?\n/', (string) $method->getDocComment()) as $line) {
            $line = trim($line, " \t\0\x0B/*");
            if ($line === '') {
                continue;
            }
            if (preg_match('/^@param\s+(\S+)\s+\$?(\w+)\s*(.*)$/u', $line, $m) === 1) {
                $params[] = [
                    'name'     => $m[2],
                    'type'     => str_contains($m[1], '|') ? 'mixed' : $m[1],
                    'required' => '否',
                    'desc'     => trim($m[3], " -"),
                ];
                continue;
            }
            if (preg_match('/^@return\s+(\S+)\s*(.*)$/u', $line, $m) === 1) {
                $return = trim($m[1] . ' ' . $m[2]);
                continue;
            }
            if (str_starts_with($line, '@')) {
                continue;
            }
            if ($title === '' && !str_starts_with($line, 'FreeAdmin')) {
                $title = $line;
            }
        }

        return ['title' => $title, 'params' => $params, 'return' => $return];
    }

    /**
     * 对应的权限节点标题（体现 API 与 RBAC 打通）
     * @param string $name
     * @return string
     */
    protected function nodeTitle(string $name): string
    {
        $sign = ApiRoutes::sign($name);
        $row  = AuthNodeModel::where('sign', '=', $sign)->field('id,title,app,status')->find();
        if ($row === null) {
            return '未注册（请执行 php think freeadmin:node）';
        }
        return (string) $row['title'] . ((int) $row['status'] === 1 ? '' : '（已禁用）');
    }

    // ------------------------------------------------------------------
    // 在线调试
    // ------------------------------------------------------------------

    /**
     * 调试是否可用
     * @return bool
     */
    protected function debugAllowed(): bool
    {
        if (!$this->app->isDebug()) {
            return false;
        }
        if (!config('freeadmin.api.debug_enable')) {
            return false;
        }
        $ips = array_filter(array_map('trim', explode(',', (string) config('freeadmin.api.ip_whitelist', '127.0.0.1,::1'))));
        return $ips === [] ? false : in_array((string) $this->request->ip(), $ips, true);
    }

    /**
     * 组装客户端应当发送的真实请求（含签名），供复制联调
     * @param array  $route
     * @param array  $params
     * @param string $token
     * @param string $clientId
     * @param bool   $encrypt
     * @return array
     */
    protected function preview(array $route, array $params, string $token, string $clientId, bool $encrypt): array
    {
        $path   = ApiRoutes::url($route['name']);
        $method = $route['method'];
        $body   = $encrypt ? (string) json_encode(['encrypt' => $this->safeEncrypt($params)], JSON_UNESCAPED_UNICODE)
            : ($method === 'GET' ? '' : (string) json_encode($params, JSON_UNESCAPED_UNICODE));
        $query  = $method === 'GET' && $params !== [] ? '?' . http_build_query($params) : '';

        $timestamp = time();
        $nonce     = bin2hex(random_bytes(8));
        $sign      = '';
        $signError = '';
        try {
            // 签名基于完整路径（与 ApiCrypt 一致，GET 不签 body）
            $sign = Sign::make($method, $path, $timestamp, $nonce, $method === 'GET' ? '' : $body);
        } catch (\Throwable $e) {
            $signError = $e->getMessage();
        }

        $headers = [
            'Content-Type' => 'application/json',
            'X-Client-Id'  => $clientId,
            'X-Timestamp'  => (string) $timestamp,
            'X-Nonce'      => $nonce,
            'X-Sign'       => $sign,
        ];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return [
            'method'      => $method,
            'url'         => $this->request->domain() . $path . $query,
            'path'        => $path,
            'headers'     => $headers,
            'body'        => $body,
            'sign_string' => Sign::build($method, $path, $timestamp, $nonce, $method === 'GET' ? '' : $body),
            'sign_error'  => $signError,
            'curl'        => $this->curl($method, $path, $headers, $body),
        ];
    }

    /**
     * 生成可复制的 curl 命令
     * @param string $method
     * @param string $path
     * @param array  $headers
     * @param string $body
     * @return string
     */
    protected function curl(string $method, string $path, array $headers, string $body): string
    {
        $parts = ['curl -X ' . $method . ' "' . $this->request->domain() . $path . '"'];
        foreach ($headers as $key => $value) {
            $parts[] = "  -H '" . $key . ': ' . $value . "'";
        }
        if ($body !== '') {
            $parts[] = "  -d '" . str_replace("'", "'\\''", $body) . "'";
        }
        return implode(" \\\n", $parts);
    }

    /**
     * 转发执行目标接口
     * 做法：构造独立 Request 注入容器，实例化目标控制器并调用方法，
     *       结束后恢复原请求对象，避免影响本次调试请求的日志与响应
     * @param array  $route
     * @param array  $params
     * @param string $token
     * @param array  $preview
     * @return array
     */
    protected function dispatch(array $route, array $params, string $token, array $preview): array
    {
        [$controller, $action] = explode('/', $route['dispatch'] . '/index');

        $inner = new Request();
        $inner->withServer($_SERVER);
        $inner->withHeader($this->innerHeaders($preview, $token));
        $inner->setMethod($route['method']);
        $inner->setUrl(ApiRoutes::url($route['name']));
        $inner->setPathinfo(ApiRoutes::rule($route['name']));
        $inner->setController($controller);
        $inner->setAction(strtolower($action));

        if ($route['method'] === 'GET') {
            $inner->withGet($params);
            $inner->withInput('');
        } else {
            $inner->withPost($params);
            $inner->withInput((string) json_encode($params, JSON_UNESCAPED_UNICODE));
        }

        if ($token !== '') {
            $inner->apiToken = ApiService::parseToken($token);
        }

        $origin = $this->request;
        $this->app->instance('request', $inner);

        try {
            $class    = 'app\\api\\controller\\' . str_replace('.', '\\', $controller);
            $instance = $this->app->make($class);
            if (!method_exists($instance, $action)) {
                throw new ApiException(404, '方法不存在：' . $route['dispatch']);
            }
            $result = $instance->{$action}();
            $body   = $result instanceof Response ? $result->getContent() : (string) $result;
            $decoded = json_decode($body, true);

            return [
                'http_code' => $result instanceof Response ? $result->getCode() : 200,
                'raw'       => $body,
                'body'      => json_last_error() === JSON_ERROR_NONE ? $decoded : $body,
            ];
        } catch (\Throwable $e) {
            if ($e instanceof ApiException) {
                return [
                    'http_code' => 200,
                    'raw'       => '',
                    'body'      => ['code' => (int) $e->getCode(), 'msg' => $e->getMessage(), 'data' => []],
                ];
            }
            return [
                'http_code' => 500,
                'raw'       => '',
                'body'      => ['code' => 500, 'msg' => '调试执行异常：' . $e->getMessage(), 'data' => []],
            ];
        } finally {
            $this->app->instance('request', $origin);
        }
    }

    /**
     * 内部转发使用的请求头
     * @param array  $preview
     * @param string $token
     * @return array
     */
    protected function innerHeaders(array $preview, string $token): array
    {
        $headers = [
            'content-type' => 'application/json',
            'x-client-id'  => (string) $preview['headers']['X-Client-Id'],
        ];
        if ($token !== '') {
            $headers['authorization'] = 'Bearer ' . $token;
        }
        if ($this->request->header('x-encrypt', '0') === '1') {
            $headers['x-encrypt'] = '1';
        }
        return $headers;
    }

    /**
     * 加密参数（密钥未配置时降级为明文，不影响文档预览）
     * @param array $params
     * @return string
     */
    protected function safeEncrypt(array $params): string
    {
        try {
            return Encrypt::encrypt($params);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 参数入参兼容数组与 JSON 字符串
     * @param mixed $value
     * @return array
     */
    protected function parseParam(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return [];
        }
        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            throw new ApiException(422, 'params 必须是合法的 JSON 对象');
        }
        return $decoded;
    }
}
