<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 公众号接口（覆盖网页授权/用户/标签/模板/菜单/二维码/素材/草稿/发布/客服）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

/**
 * 公众号接口封装
 * 使用方式：new OfficialAccountApi(WechatService::client($account))
 * 说明：所有方法参数与返回字段遵循微信官方文档；call() 可调用任意接口（兜底扩展）
 */
class OfficialAccountApi
{
    /** 网页授权地址 */
    protected const OAUTH_URL = 'https://open.weixin.qq.com/connect/oauth2/authorize';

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
    // 网页授权（公众号授权登录）
    // ------------------------------------------------------------------

    /**
     * 生成网页授权地址
     * @param string $redirectUri 授权后回调地址（完整 http/https）
     * @param string $scope       snsapi_base（静默，仅 openid）| snsapi_userinfo（弹窗，可获用户信息）
     * @param string $state       自定义参数，回调原样带回
     * @return string
     */
    public function oauthUrl(string $redirectUri, string $scope = 'snsapi_userinfo', string $state = ''): string
    {
        $query = [
            'appid'         => $this->client->appid(),
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => $scope,
            'state'         => $state,
        ];
        return self::OAUTH_URL . '?' . http_build_query($query) . '#wechat_redirect';
    }

    /**
     * 用 code 换取网页授权 access_token
     * @param string $code
     * @return array{access_token:string,openid:string,scope:string,unionid?:string}
     */
    public function oauthAccessToken(string $code): array
    {
        $result = $this->client->getAbsolute('/sns/oauth2/access_token', [
            'appid'      => $this->client->appid(),
            'secret'     => $this->client->secret(),
            'code'       => $code,
            'grant_type' => 'authorization_code',
        ]);
        $this->assertOk($result);
        return $result;
    }

    /**
     * 拉取网页授权用户信息（scope=snsapi_userinfo）
     * @param string $accessToken 网页授权 access_token
     * @param string $openid
     * @return array
     */
    public function oauthUserInfo(string $accessToken, string $openid): array
    {
        $result = $this->client->getAbsolute('/sns/userinfo', [
            'access_token' => $accessToken,
            'openid'       => $openid,
            'lang'         => 'zh_CN',
        ]);
        $this->assertOk($result);
        return $result;
    }

    /**
     * 刷新网页授权 access_token
     * @param string $refreshToken
     * @return array
     */
    public function oauthRefresh(string $refreshToken): array
    {
        $result = $this->client->getAbsolute('/sns/oauth2/refresh_token', [
            'appid'         => $this->client->appid(),
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
        $this->assertOk($result);
        return $result;
    }

    // ------------------------------------------------------------------
    // 用户管理
    // ------------------------------------------------------------------

    /**
     * 获取用户基本信息
     * @param string $openid
     * @return array
     */
    public function userInfo(string $openid): array
    {
        return $this->client->get('/cgi-bin/user/info', ['openid' => $openid, 'lang' => 'zh_CN']);
    }

    /**
     * 批量获取用户信息（最多 100 个）
     * @param array $openids
     * @return array
     */
    public function userInfoBatch(array $openids): array
    {
        $list = [];
        foreach (array_map('strval', $openids) as $openid) {
            $list[] = ['openid' => $openid, 'lang' => 'zh_CN'];
        }
        return $this->client->post('/cgi-bin/user/info/batchget', ['user_list' => $list]);
    }

    /**
     * 获取用户列表（一次最多 10000）
     * @param string $nextOpenid 从上一次拉取的 next_openid 继续
     * @return array{total:int,count:int,data?:array,next_openid:string}
     */
    public function userList(string $nextOpenid = ''): array
    {
        $query = $nextOpenid === '' ? [] : ['next_openid' => $nextOpenid];
        return $this->client->get('/cgi-bin/user/get', $query);
    }

    /**
     * 获取用户总数
     * @return array
     */
    public function userSummary(): array
    {
        return $this->client->get('/datacube/getusersummary', [
            'begin_date' => date('Y-m-d', strtotime('-1 day')),
            'end_date'   => date('Y-m-d', strtotime('-1 day')),
        ]);
    }

    /**
     * 设置用户备注名
     * @param string $openid
     * @param string $remark
     * @return array
     */
    public function userRemark(string $openid, string $remark): array
    {
        return $this->client->post('/cgi-bin/user/info/updateremark', [
            'openid' => $openid,
            'remark' => mb_substr($remark, 0, 30),
        ]);
    }

    /**
     * 获取黑名单列表
     * @param string $beginOpenid
     * @return array
     */
    public function blacklist(string $beginOpenid = ''): array
    {
        return $this->client->post('/cgi-bin/tags/members/getblacklist', $beginOpenid === '' ? [] : ['begin_openid' => $beginOpenid]);
    }

    /**
     * 拉黑用户
     * @param array $openids
     * @return array
     */
    public function blockUsers(array $openids): array
    {
        return $this->client->post('/cgi-bin/tags/members/batchblacklist', ['openid_list' => array_values($openids)]);
    }

    /**
     * 取消拉黑
     * @param array $openids
     * @return array
     */
    public function unblockUsers(array $openids): array
    {
        return $this->client->post('/cgi-bin/tags/members/batchunblacklist', ['openid_list' => array_values($openids)]);
    }

    // ------------------------------------------------------------------
    // 用户标签
    // ------------------------------------------------------------------

    /**
     * 标签列表
     * @return array
     */
    public function tags(): array
    {
        return $this->client->get('/cgi-bin/tags/get');
    }

    /**
     * 创建标签
     * @param string $name
     * @return array
     */
    public function tagCreate(string $name): array
    {
        return $this->client->post('/cgi-bin/tags/create', ['tag' => ['name' => mb_substr($name, 0, 30)]]);
    }

    /**
     * 编辑标签
     * @param int    $tagId
     * @param string $name
     * @return array
     */
    public function tagUpdate(int $tagId, string $name): array
    {
        return $this->client->post('/cgi-bin/tags/update', ['tag' => ['id' => $tagId, 'name' => mb_substr($name, 0, 30)]]);
    }

    /**
     * 删除标签
     * @param int $tagId
     * @return array
     */
    public function tagDelete(int $tagId): array
    {
        return $this->client->post('/cgi-bin/tags/delete', ['tag' => ['id' => $tagId]]);
    }

    /**
     * 获取用户身上的标签
     * @param string $openid
     * @return array
     */
    public function userTags(string $openid): array
    {
        return $this->client->post('/cgi-bin/tags/getidlist', ['openid' => $openid]);
    }

    /**
     * 批量为用户打标签
     * @param array $openids
     * @param int   $tagId
     * @return array
     */
    public function batchTag(array $openids, int $tagId): array
    {
        return $this->client->post('/cgi-bin/tags/members/batchtagging', [
            'openid_list' => array_values($openids),
            'tagid'       => $tagId,
        ]);
    }

    /**
     * 批量为用户取消标签
     * @param array $openids
     * @param int   $tagId
     * @return array
     */
    public function batchUnTag(array $openids, int $tagId): array
    {
        return $this->client->post('/cgi-bin/tags/members/batchuntagging', [
            'openid_list' => array_values($openids),
            'tagid'       => $tagId,
        ]);
    }

    /**
     * 获取标签下粉丝列表
     * @param int    $tagId
     * @param string $nextOpenid
     * @return array
     */
    public function tagUsers(int $tagId, string $nextOpenid = ''): array
    {
        $data = ['tagid' => $tagId];
        if ($nextOpenid !== '') {
            $data['next_openid'] = $nextOpenid;
        }
        return $this->client->post('/cgi-bin/user/tag/get', $data);
    }

    // ------------------------------------------------------------------
    // 模板消息
    // ------------------------------------------------------------------

    /**
     * 获取模板列表（仅公众号，且账号已开通模板消息）
     * @return array
     */
    public function templates(): array
    {
        return $this->client->get('/cgi-bin/template/get_all_private_template');
    }

    /**
     * 发送模板消息
     * @param string $openid
     * @param string $templateId
     * @param string $url
     * @param array  $data      形如 {"first":{"value":"xx","color":"#173177"}}
     * @param array  $miniProgram 可选 {appid,pagepath}
     * @return array
     */
    public function templateSend(string $openid, string $templateId, string $url = '', array $data = [], array $miniProgram = []): array
    {
        $payload = [
            'touser'      => $openid,
            'template_id' => $templateId,
            'url'         => $url,
            'data'        => $data,
        ];
        if ($miniProgram !== []) {
            $payload['miniprogram'] = $miniProgram;
        }
        return $this->client->post('/cgi-bin/message/template/send', $payload);
    }

    // ------------------------------------------------------------------
    // 自定义菜单
    // ------------------------------------------------------------------

    /**
     * 查询当前菜单
     * @return array
     */
    public function menuGet(): array
    {
        return $this->client->get('/cgi-bin/menu/get');
    }

    /**
     * 创建/发布菜单
     * @param array $menu 形如 {"button":[...]}
     * @return array
     */
    public function menuCreate(array $menu): array
    {
        return $this->client->post('/cgi-bin/menu/create', $menu);
    }

    /**
     * 删除菜单
     * @return array
     */
    public function menuDelete(): array
    {
        return $this->client->get('/cgi-bin/menu/delete');
    }

    // ------------------------------------------------------------------
    // 二维码 / 短链接
    // ------------------------------------------------------------------

    /**
     * 生成带参数二维码
     * @param string|int $scene   场景值（字符串 ≤64，数字 ≤100000）
     * @param string     $type    QR_STR_SCENE / QR_SCENE（临时）；QR_LIMIT_STR_SCENE / QR_LIMIT_SCENE（永久）
     * @param int        $expire  临时二维码有效期（秒，最大 2592000）
     * @return array{ticket:string,expire_seconds:int,url:string}
     */
    public function qrcodeCreate(string|int $scene, string $type = 'QR_STR_SCENE', int $expire = 2592000): array
    {
        $isStrScene = str_contains($type, 'STR_SCENE');
        $payload    = [
            'action_name' => $type,
            'action_info' => [
                'scene' => $isStrScene ? ['scene_str' => (string) $scene] : ['scene_id' => (int) $scene],
            ],
        ];
        if (str_starts_with($type, 'QR_') && !str_starts_with($type, 'QR_LIMIT')) {
            $payload['expire_seconds'] = min(2592000, max(60, $expire));
        }
        return $this->client->post('/cgi-bin/qrcode/create', $payload);
    }

    /**
     * 长链接转短链接
     * @param string $longUrl
     * @return array
     */
    public function shortUrl(string $longUrl): array
    {
        return $this->client->post('/cgi-bin/shorturl', [
            'action'   => 'long2short',
            'long_url' => $longUrl,
        ]);
    }

    /**
     * JS-SDK 配置（前端 wx.config 所需签名）
     * @param string $url 当前页面完整 URL（不带 #）
     * @return array{appId:string,timestamp:int,nonceStr:string,signature:string}
     */
    public function jssdkConfig(string $url): array
    {
        $ticket    = $this->client->jssdkTicket();
        $timestamp = time();
        $nonceStr  = fa_str_random(16);
        $signature = sha1('jsapi_ticket=' . $ticket . '&noncestr=' . $nonceStr . '&timestamp=' . $timestamp . '&url=' . $url);
        return [
            'appId'     => $this->client->appid(),
            'timestamp' => $timestamp,
            'nonceStr'  => $nonceStr,
            'signature' => $signature,
        ];
    }

    // ------------------------------------------------------------------
    // 素材管理
    // ------------------------------------------------------------------

    /**
     * 上传临时素材
     * @param string $type     image/voice/video/thumb
     * @param string $filePath 本地文件绝对路径
     * @return array
     */
    public function materialTempAdd(string $type, string $filePath): array
    {
        return $this->client->postFile('/cgi-bin/media/upload', $filePath, $type);
    }

    /**
     * 下载临时素材（返回二进制内容）
     * @param string $mediaId
     * @return string
     */
    public function materialTempGet(string $mediaId): string
    {
        return $this->client->getRaw('/cgi-bin/media/get', ['media_id' => $mediaId]);
    }

    /**
     * 新增永久素材
     * - 图片/语音/缩略图：直接上传文件，$data = ['type' => 'image', 'file' => '/path']
     * - 视频：$data = ['type' => 'video', 'file' => '/path', 'description' => [...]]
     * - 图文：$data = ['type' => 'news', 'articles' => [...]]
     * @param array $data
     * @return array
     */
    public function materialAdd(array $data): array
    {
        $type = (string) ($data['type'] ?? 'image');
        if ($type === 'news') {
            return $this->client->post('/cgi-bin/material/add_news', ['articles' => (array) ($data['articles'] ?? [])]);
        }
        if (isset($data['file'])) {
            return $this->client->postFile('/cgi-bin/material/add_material', (string) $data['file'], $type);
        }
        return $this->client->post('/cgi-bin/material/add_material', $data);
    }

    /**
     * 获取永久素材列表
     * @param string $type   image/voice/video/news
     * @param int    $offset
     * @param int    $count  1-20
     * @return array
     */
    public function materialList(string $type = 'news', int $offset = 0, int $count = 20): array
    {
        return $this->client->post('/cgi-bin/material/batchget_material', [
            'type'   => $type,
            'offset' => $offset,
            'count'  => min(20, max(1, $count)),
        ]);
    }

    /**
     * 获取永久素材（图文返回 JSON 数组；视频等文件返回二进制）
     * @param string $mediaId
     * @return string
     */
    public function materialGet(string $mediaId): string
    {
        return $this->client->postRaw('/cgi-bin/material/get_material', ['media_id' => $mediaId]);
    }

    /**
     * 删除永久素材
     * @param string $mediaId
     * @return array
     */
    public function materialDelete(string $mediaId): array
    {
        return $this->client->post('/cgi-bin/material/del_material', ['media_id' => $mediaId]);
    }

    /**
     * 获取素材总数
     * @return array
     */
    public function materialCount(): array
    {
        return $this->client->get('/cgi-bin/material/get_materialcount');
    }

    // ------------------------------------------------------------------
    // 草稿箱 / 发布
    // ------------------------------------------------------------------

    /**
     * 新建草稿
     * @param array $articles
     * @return array
     */
    public function draftAdd(array $articles): array
    {
        return $this->client->post('/cgi-bin/draft/add', ['articles' => $articles]);
    }

    /**
     * 获取草稿列表
     * @param int $offset
     * @param int $count
     * @param int $noContent 1=不返回正文
     * @return array
     */
    public function draftList(int $offset = 0, int $count = 20, int $noContent = 1): array
    {
        return $this->client->post('/cgi-bin/draft/batchget', [
            'offset'     => $offset,
            'count'      => min(20, max(1, $count)),
            'no_content' => $noContent,
        ]);
    }

    /**
     * 获取草稿详情
     * @param string $mediaId
     * @return array
     */
    public function draftGet(string $mediaId): array
    {
        return $this->client->post('/cgi-bin/draft/get', ['media_id' => $mediaId]);
    }

    /**
     * 删除草稿
     * @param string $mediaId
     * @return array
     */
    public function draftDelete(string $mediaId): array
    {
        return $this->client->post('/cgi-bin/draft/delete', ['media_id' => $mediaId]);
    }

    /**
     * 发布草稿
     * @param string $mediaId
     * @return array
     */
    public function freepublishSubmit(string $mediaId): array
    {
        return $this->client->post('/cgi-bin/freepublish/submit', ['media_id' => $mediaId]);
    }

    /**
     * 查询发布状态
     * @param string $publishId
     * @return array
     */
    public function freepublishGet(string $publishId): array
    {
        return $this->client->post('/cgi-bin/freepublish/get', ['publish_id' => $publishId]);
    }

    /**
     * 删除已发布文章
     * @param string $articleId
     * @return array
     */
    public function freepublishDelete(string $articleId): array
    {
        return $this->client->post('/cgi-bin/freepublish/delete', ['article_id' => $articleId]);
    }

    // ------------------------------------------------------------------
    // 客服消息
    // ------------------------------------------------------------------

    /**
     * 发送客服消息
     * @param string $openid
     * @param string $type    text/image/voice/video/music/news/mpnews/card/miniprogram
     * @param array  $payload 对应类型的消息体，如 ['content' => '你好']
     * @return array
     */
    public function kfSend(string $openid, string $type, array $payload): array
    {
        return $this->client->post('/cgi-bin/message/custom/send', array_merge([
            'touser'  => $openid,
            'msgtype' => $type,
            $type     => $payload,
        ]));
    }

    /**
     * 群发消息（按用户标签或全部）
     * @param string $type    text/image/news/mpnews...
     * @param array  $payload 消息体，如 ['content' => '你好']
     * @param int    $tagId   0 表示全部用户
     * @return array
     */
    public function massSend(string $type, array $payload, int $tagId = 0): array
    {
        $filter = $tagId > 0 ? ['is_to_all' => false, 'tag_id' => $tagId] : ['is_to_all' => true];
        return $this->client->post('/cgi-bin/message/mass/sendall', [
            'filter'  => $filter,
            'msgtype' => $type,
            $type     => $payload,
        ]);
    }

    // ------------------------------------------------------------------
    // 通用
    // ------------------------------------------------------------------

    /**
     * 通用接口调用（覆盖本类未封装的接口，自动追加 access_token）
     * @param string     $path  以 / 开头，如 /cgi-bin/user/get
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

    /**
     * errcode 校验（OAuth 等 absolute 接口不经过 client 断言）
     * @param array $result
     * @return void
     */
    protected function assertOk(array $result): void
    {
        if ((int) ($result['errcode'] ?? 0) !== 0) {
            throw WechatException::fromApi($result);
        }
    }
}