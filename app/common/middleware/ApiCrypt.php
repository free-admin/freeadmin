<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 加解密与签名校验中间件
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\middleware;

use app\common\exception\ApiException;
use app\common\library\Encrypt;
use app\common\library\crypt\Sign;
use app\common\library\Node;
use Closure;
use think\facade\Config;
use think\Response;

/**
 * API 请求解密 / 响应加密 / 签名与防重放
 * 顺序约定：CrossDomain → ApiCrypt → ApiAuth
 *
 * 请求侧：
 *   1) Content-Type 含 json 且报文体形如 {"encrypt":"..."} 时，
 *      AES 解密后替换请求参数，业务层拿到的始终是明文数组
 *   2) 非白名单接口必须携带 X-Client-Id / X-Timestamp / X-Nonce / X-Sign，
 *      签名串为 METHOD + LF + PATH + LF + TIMESTAMP + LF + NONCE + LF + BODY_MD5
 *
 * 响应侧：
 *   请求头 X-Encrypt = 1 时，最终 data 用 AES 加密为外层 encrypt 字段
 */
class ApiCrypt
{
    /**
     * @param \think\Request $request
     * @param Closure        $next
     * @return Response
     */
    public function handle($request, Closure $next): Response
    {
        $config = (array) Config::get('freeadmin.api');

        // 先固化原始请求体：签名必须基于客户端实际发送的报文（密文）计算
        $rawBody = (string) $request->getContent();
        // 供接口日志识别密文报文（解密后 getContent() 已是明文）
        $request->apiRawBody = $rawBody;

        // 加密总开关关闭：仅允许白名单接口与调试 IP 走明文
        $loc     = Node::locate($request);
        // 多级目录控制器（如 v2/User.php）统一转成 v2/user，与白名单书写习惯一致
        $sign    = str_replace('.', '/', $loc['controller']) . '/' . $loc['action'];
        $isWhite = Node::inAllow($sign, array_map('strtolower', (array) ($config['crypt_whitelist'] ?? [])));

        if (!empty($config['enable_crypt'])) {
            // 1) 请求体解密
            $this->decryptRequest($request, $isWhite);
            // 2) 签名校验（白名单接口跳过，便于登录前联调与文档读取）
            if (!$isWhite) {
                $this->verifySign($request, $rawBody);
            }
        } else {
            // 关闭加密时，禁止非白名单来源使用加密报文体，避免静默失败
            $this->rejectEncrypt($request, $isWhite);
        }

        /** @var Response $response */
        $response = $next($request);

        // 3) 响应加密（白名单接口不加密，保证登录/文档可直连调试）
        if (!empty($config['enable_crypt']) && !$isWhite && $request->header('X-Encrypt', '0') === '1') {
            return $this->encryptResponse($response);
        }

        return $response;
    }

    /**
     * 解密请求体并替换参数
     * @param \think\Request $request
     * @param bool           $isWhite
     * @return void
     */
    protected function decryptRequest($request, bool $isWhite): void
    {
        // 只能按 Content-Type 判定报文格式（isJson() 取的是 Accept 头）
        if (!fa_is_json_body($request)) {
            return;
        }

        $raw   = (string) $request->getContent();
        $input = json_decode($raw, true);
        if (!is_array($input)) {
            return;
        }

        // 仅当报文体是 {"encrypt":"..."} 结构时才解密
        if (!isset($input['encrypt']) || !is_string($input['encrypt']) || $input['encrypt'] === '') {
            // 明文 JSON：非白名单接口在开启加密模式下禁止直连（调试 IP 例外）
            if (!$isWhite && !$this->allowDebugIp($request)) {
                throw new ApiException(1, '该接口要求使用加密报文（{"encrypt":"..."}）');
            }
            return;
        }

        try {
            $plain = Encrypt::decryptToArray($input['encrypt']);
        } catch (\Throwable $e) {
            throw new ApiException(400, '报文解密失败：' . $e->getMessage());
        }

        // 解密后的明文重新接管请求体：withInput 会同步刷新 post / put，
        // 使控制器里的 param() 直接取到明文参数
        $request->withInput((string) json_encode($plain, JSON_UNESCAPED_UNICODE));
        // param() 内部有合并缓存，若前置环节已触发过取参，需重置后才会重新合并明文参数
        $request->setRoute([]);
        // 标记本次请求为加密请求，供接口日志记录
        $request->apiEncrypted = true;
    }

    /**
     * 校验签名（含时间戳与 nonce 防重放）
     * @param \think\Request $request
     * @param string         $rawBody 解密前固化的原始请求体
     * @return void
     */
    protected function verifySign($request, string $rawBody = ''): void
    {
        $clientId  = (string) $request->header('X-Client-Id', '');
        $timestamp = (int) $request->header('X-Timestamp', '');
        $nonce     = (string) $request->header('X-Nonce', '');
        $sign      = (string) $request->header('X-Sign', '');

        if ($clientId === '' || $sign === '' || $nonce === '' || $timestamp <= 0) {
            throw new ApiException(403, '缺少签名参数：X-Client-Id / X-Timestamp / X-Nonce / X-Sign');
        }

        // 客户端密钥必须存在（配置在 freeadmin.api.clients 或 fa_config）
        if (!\app\common\service\ApiService::clientExists($clientId)) {
            throw new ApiException(403, '客户端标识未注册');
        }

        $path = '/' . ltrim((string) $request->url(), '/');
        $path = (string) explode('?', $path)[0];
        $body = $request->isGet() ? '' : $rawBody;

        [$ok, $err] = Sign::verify($request->method(), $path, $timestamp, $nonce, $sign, $body);
        if (!$ok) {
            throw new ApiException(403, $err);
        }
    }

    /**
     * 关闭加密模式时，拦截非白名单的加密报文
     * @param \think\Request $request
     * @param bool           $isWhite
     * @return void
     */
    protected function rejectEncrypt($request, bool $isWhite): void
    {
        if ($isWhite || !fa_is_json_body($request)) {
            return;
        }
        $input = json_decode((string) $request->getContent(), true);
        if (is_array($input) && isset($input['encrypt'])) {
            throw new ApiException(1, '接口加密已关闭，请勿发送加密报文');
        }
    }

    /**
     * 响应体加密
     * @param Response $response
     * @return Response
     */
    protected function encryptResponse(Response $response): Response
    {
        $content = json_decode((string) $response->getContent(), true);
        if (!is_array($content) || !array_key_exists('data', $content)) {
            return $response;
        }

        $body = [
            'code'    => (int) ($content['code'] ?? 0),
            'msg'     => (string) ($content['msg'] ?? ''),
            'encrypt' => Encrypt::encrypt(is_array($content['data']) ? $content['data'] : ['data' => $content['data']]),
        ];
        // 注意：json() 第 3 参为响应头数组；json_encode 标志由 Json 响应默认携带（JSON_UNESCAPED_UNICODE）
        return json($body, $response->getCode());
    }

    /**
     * 明文调试白名单 IP（需同时开启 freeadmin.api.debug_plain）
     * @param \think\Request $request
     * @return bool
     */
    protected function allowDebugIp($request): bool
    {
        if (!Config::get('freeadmin.api.debug_plain', false)) {
            return false;
        }
        $ips = array_filter(array_map('trim', explode(',', (string) Config::get('freeadmin.api.ip_whitelist', '127.0.0.1,::1'))));
        return in_array((string) $request->ip(), $ips, true);
    }
}
