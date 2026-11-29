<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 小程序接口（登录/手机号/订阅消息/小程序码/内容安全/链接）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

/**
 * 小程序接口封装
 * 使用方式：new MiniProgramApi(WechatService::client($account))
 * 说明：call() 可调用任意接口；小程序码接口返回二进制内容
 */
class MiniProgramApi
{
    /** 接口客户端 */
    protected WechatClient $client;

    /**
     * @param WechatClient $client
     */
    public function __construct(WechatClient $client)
    {
        $this->client = $client;
    }

    // ------------------------------------------------------------------
    // 登录与手机号
    // ------------------------------------------------------------------

    /**
     * code 换取会话（登录凭证校验）
     * @param string $code wx.login 获取的 code
     * @return array{openid:string,session_key?:string,unionid?:string}
     */
    public function code2session(string $code): array
    {
        $result = $this->client->getAbsolute('/sns/jscode2session', [
            'appid'      => $this->client->appid(),
            'secret'     => $this->client->secret(),
            'js_code'    => $code,
            'grant_type' => 'authorization_code',
        ]);
        if ((int) ($result['errcode'] ?? 0) !== 0) {
            throw WechatException::fromApi($result);
        }
        return $result;
    }

    /**
     * 获取手机号（button open-type="getPhoneNumber" 返回的 code）
     * @param string $code
     * @return array 含 phone_info.mobile 等
     */
    public function getPhoneNumber(string $code): array
    {
        return $this->client->post('/wxa/business/getuserphonenumber', ['code' => $code]);
    }

    // ------------------------------------------------------------------
    // 订阅消息
    // ------------------------------------------------------------------

    /**
     * 发送订阅消息
     * @param string $openid
     * @param string $templateId
     * @param array  $data     形如 {"thing1":{"value":"xx"}}
     * @param string $page
     * @param string $state    开发者模式 formal/trial/developer
     * @param string $lang
     * @return array
     */
    public function subscribeSend(string $openid, string $templateId, array $data, string $page = '', string $state = 'formal', string $lang = 'zh_CN'): array
    {
        return $this->client->post('/cgi-bin/message/subscribe/send', [
            'touser'            => $openid,
            'template_id'       => $templateId,
            'page'              => $page,
            'data'              => $data,
            'miniprogram_state' => $state,
            'lang'              => $lang,
        ]);
    }

    /**
     * 统一服务消息（公众号模板消息 + 小程序）
     * @param string $openid
     * @param string $weappTemplateId
     * @param array  $data
     * @param string $page
     * @return array
     */
    public function uniformSend(string $openid, string $weappTemplateId, array $data, string $page = ''): array
    {
        return $this->client->post('/cgi-bin/message/wxopen/template/uniform_send', [
            'touser'           => $openid,
            'weapp_template_msg' => [
                'template_id'       => $weappTemplateId,
                'page'              => $page,
                'data'              => $data,
                'miniprogram_state' => 'formal',
                'lang'              => 'zh_CN',
            ],
        ]);
    }

    // ------------------------------------------------------------------
    // 小程序码 / 二维码
    // ------------------------------------------------------------------

    /**
     * 获取小程序码（不限数量，推荐）
     * @param array $params 支持 scene/page/width/auto_color/line_color/is_hyaline
     * @return string 二进制图片内容（失败时返回 JSON 错误体）
     */
    public function wxacodeGetUnlimited(array $params): string
    {
        $payload = [
            'scene'      => mb_substr((string) ($params['scene'] ?? ''), 0, 32),
            'page'       => (string) ($params['page'] ?? ''),
            'width'      => (int) ($params['width'] ?? 430),
            'auto_color' => (bool) ($params['auto_color'] ?? false),
            'line_color' => (array) ($params['line_color'] ?? ['r' => 0, 'g' => 0, 'b' => 0]),
            'is_hyaline' => (bool) ($params['is_hyaline'] ?? false),
        ];
        return $this->client->postRaw('/wxa/getwxacodeunlimit', $payload);
    }

    /**
     * 获取小程序码（有限数量，path 为已发布页面）
     * @param string $path
     * @param int    $width
     * @param bool   $autoColor
     * @return string 二进制图片内容
     */
    public function wxacodeGet(string $path, int $width = 430, bool $autoColor = false): string
    {
        return $this->client->postRaw('/wxa/getwxacode', [
            'path'       => $path,
            'width'      => $width,
            'auto_color' => $autoColor,
            'line_color' => ['r' => 0, 'g' => 0, 'b' => 0],
        ]);
    }

    /**
     * 获取小程序二维码（方形，有限数量）
     * @param string $path
     * @param int    $width
     * @return string 二进制图片内容
     */
    public function createQrcode(string $path, int $width = 430): string
    {
        return $this->client->postRaw('/cgi-bin/wxaapp/createwxaqrcode', ['path' => $path, 'width' => $width]);
    }

    // ------------------------------------------------------------------
    // 内容安全
    // ------------------------------------------------------------------

    /**
     * 文本内容安全检测
     * @param string $content
     * @param int    $scene   1 资料 2 评论 3 论坛 4 社交日志
     * @param string $openid  用户 openid（部分场景必填）
     * @return array
     */
    public function msgSecCheck(string $content, int $scene = 2, string $openid = ''): array
    {
        $payload = ['content' => $content, 'version' => 2, 'scene' => $scene];
        if ($openid !== '') {
            $payload['openid'] = $openid;
        }
        return $this->client->post('/wxa/msg_sec_check', $payload);
    }

    /**
     * 多媒体内容安全检测（异步，结果通过事件推送）
     * @param string $mediaUrl
     * @param int    $mediaType 1 音频 2 图片
     * @param string $openid
     * @return array
     */
    public function mediaCheckAsync(string $mediaUrl, int $mediaType = 2, string $openid = ''): array
    {
        $payload = [
            'media_url'  => $mediaUrl,
            'media_type' => $mediaType,
            'version'    => 2,
            'scene'      => 2,
        ];
        if ($openid !== '') {
            $payload['openid'] = $openid;
        }
        return $this->client->post('/wxa/media_check_async', $payload);
    }

    // ------------------------------------------------------------------
    // 链接 / 跳转
    // ------------------------------------------------------------------

    /**
     * 生成小程序 scheme 码（短信/邮件等外部跳转）
     * @param array $params 支持 jump_wxa{path,query}、expire_type、expire_time 等
     * @return array
     */
    public function generateScheme(array $params): array
    {
        return $this->client->post('/wxa/generatescheme', $params);
    }

    /**
     * 生成 URL Link（浏览器 H5 跳转小程序）
     * @param array $params 支持 path/query/expire_type/expire_time 等
     * @return array
     */
    public function generateUrlLink(array $params): array
    {
        return $this->client->post('/wxa/generate_urllink', $params);
    }

    // ------------------------------------------------------------------
    // 通用
    // ------------------------------------------------------------------

    /**
     * 通用接口调用（覆盖本类未封装的接口，自动追加 access_token）
     * @param string     $path  以 / 开头
     * @param array      $query GET 参数
     * @param array|null $data  POST 数据（null 表示 GET）
     * @return array
     */
    public function call(string $path, array $query = [], ?array $data = null): array
    {
        return $data === null
            ? $this->client->get($path, $query)
            : $this->client->post($path, $data, $query);
    }
}