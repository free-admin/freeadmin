<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信公众号服务器回调（接入验证 / 消息解密 / 粉丝同步）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\library\wechat\WechatException;
use app\common\library\wechat\WechatServerCrypto;
use app\common\library\wechat\WechatService;
use app\common\model\WechatAccount;
use app\common\model\WechatFans;
use think\Response;

/**
 * 公众号服务器回调
 * 路由：/api/v1/wechatserver/serve?account_id=1
 * 说明：
 * 1) 该接口在 crypt_whitelist 与 auth_whitelist 中（微信服务器无法使用我方 AES 与签名）
 * 2) GET 用于公众号后台「服务器配置」接入验证，原样返回 echostr
 * 3) POST 处理关注/取关/扫码事件并同步粉丝，未匹配消息统一回复 success
 */
class WechatServer extends BaseApiController
{
    /**
     * 接收微信服务器推送
     * @return Response
     */
    #[AuthNode(title: '公众号服务器回调', module: '微信管理')]
    #[ApiDoc(
        title: '公众号服务器回调',
        group: '微信回调',
        needToken: false,
        needEncrypt: false,
        method: 'GET,POST',
        param: 'account_id:int:否:公众号账号ID（URL 参数）|signature:string:是:微信签名|timestamp:string:是:时间戳|nonce:string:是:随机串|echostr:string:否:接入验证回显|encrypt_type:string:否:aes 表示安全模式|msg_signature:string:否:安全模式消息签名',
        return: 'GET 返回 echostr；POST 返回 success 或加密 XML'
    )]
    public function serve(): Response
    {
        $accountId = (int) $this->request->get('account_id', 0);
        $account   = WechatAccount::findEnabled(WechatAccount::TYPE_OFFICIAL, $accountId);
        if ($account === null) {
            return Response::create('wechat account not configured', 'html', 404);
        }

        try {
            $crypto    = WechatServerCrypto::fromAccount($account);
            $query     = (array) $this->request->get();
            $signature = (string) ($query['signature'] ?? '');
            $timestamp = (string) ($query['timestamp'] ?? '');
            $nonce     = (string) ($query['nonce'] ?? '');

            if (!$crypto->checkSignature($signature, $timestamp, $nonce)) {
                return Response::create('invalid signature', 'html', 403);
            }

            // 接入验证
            if ($this->request->isGet()) {
                return Response::create((string) ($query['echostr'] ?? ''), 'html');
            }

            $encryptType = strtolower((string) ($query['encrypt_type'] ?? ''));
            $xml         = (string) $this->request->getContent();
            if ($encryptType === 'aes') {
                $message = $crypto->decryptXml((string) ($query['msg_signature'] ?? ''), $timestamp, $nonce, $xml);
            } else {
                $message = WechatServerCrypto::parseXml($xml);
            }

            $this->syncFans($account, $message);

            // 当前不主动回复消息，直接返回 success（微信要求 5 秒内响应）
            return Response::create('success', 'html');
        } catch (WechatException $e) {
            return Response::create('wechat error: ' . $e->getMessage(), 'html', 500);
        } catch (\Throwable $e) {
            try {
                \think\facade\Log::error('[freeadmin] wechat server error: ' . $e->getMessage());
            } catch (\Throwable) {
            }
            return Response::create('server error', 'html', 500);
        }
    }

    /**
     * 关注/取关/扫码事件同步粉丝
     * @param WechatAccount $account
     * @param array         $message
     * @return void
     */
    protected function syncFans(WechatAccount $account, array $message): void
    {
        $openid = (string) ($message['FromUserName'] ?? '');
        $event  = strtolower((string) ($message['Event'] ?? ''));
        if ($openid === '' || $event === '') {
            return;
        }

        if ($event === 'unsubscribe') {
            $fans = WechatFans::findByOpenid((int) $account['id'], $openid);
            if ($fans !== null) {
                $fans->save(['subscribe' => 0]);
            }
            return;
        }

        if (!in_array($event, ['subscribe', 'scan'], true)) {
            return;
        }

        $info = [
            'openid'         => $openid,
            'subscribe'      => 1,
            'subscribe_time' => (int) ($message['CreateTime'] ?? time()),
        ];
        // 拉取微信侧用户资料补全昵称头像（失败时仅记录 openid）
        try {
            $userInfo = WechatService::official((int) $account['id'])->userInfo($openid);
            if ((int) ($userInfo['subscribe'] ?? 0) === 1) {
                $info = array_merge($info, $userInfo);
            }
        } catch (\Throwable) {
        }
        WechatFans::upsert((int) $account['id'], $info);
    }
}