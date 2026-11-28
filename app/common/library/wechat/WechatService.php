<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信服务入口（按账号构造公众号/小程序接口）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

use app\common\exception\ApiException;
use app\common\model\WechatAccount;

/**
 * 微信服务入口
 * 用法：
 *   $api = WechatService::official();       // 第一个启用的公众号
 *   $api = WechatService::official(3);      // 指定账号ID
 *   $api = WechatService::mini(5);          // 指定小程序账号ID
 */
class WechatService
{
    /**
     * 取启用账号（不存在时抛 ApiException）
     * @param string $type      official|mini
     * @param int    $accountId 0 表示第一个启用的
     * @return WechatAccount
     */
    public static function account(string $type, int $accountId = 0): WechatAccount
    {
        $account = WechatAccount::findEnabled($type, $accountId);
        if ($account === null) {
            $label = $type === WechatAccount::TYPE_MINI ? '小程序' : '公众号';
            throw new ApiException(400, '未配置可用的' . $label . '账号，请先在后台「微信管理」中添加并启用');
        }
        return $account;
    }

    /**
     * 构造接口客户端
     * @param WechatAccount $account
     * @return WechatClient
     */
    public static function client(WechatAccount $account): WechatClient
    {
        $secret = $account->appsecret_plain;
        if ((string) $account->appid === '' || $secret === '') {
            throw new ApiException(400, '微信账号「' . (string) $account->name . '」缺少 AppID 或 AppSecret');
        }
        return new WechatClient((string) $account->appid, $secret);
    }

    /**
     * 公众号接口
     * @param int $accountId 0 表示第一个启用的公众号
     * @return OfficialAccountApi
     */
    public static function official(int $accountId = 0): OfficialAccountApi
    {
        return new OfficialAccountApi(self::client(self::account(WechatAccount::TYPE_OFFICIAL, $accountId)));
    }

    /**
     * 小程序接口
     * @param int $accountId 0 表示第一个启用的小程序
     * @return MiniProgramApi
     */
    public static function mini(int $accountId = 0): MiniProgramApi
    {
        return new MiniProgramApi(self::client(self::account(WechatAccount::TYPE_MINI, $accountId)));
    }
}