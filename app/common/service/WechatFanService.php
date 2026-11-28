<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信粉丝同步服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\library\wechat\OfficialAccountApi;
use app\common\library\wechat\WechatService;
use app\common\model\WechatAccount;
use app\common\model\WechatFans;

/**
 * 公众号粉丝同步
 * 说明：
 * 1) 先分页拉取用户 openid 列表（单次最多 10000），再按 100 一批拉取资料写入 fa_wechat_fans
 * 2) 仅在完整拉取列表后，才把本地仍为「已关注」但微信侧已不存在的粉丝标记为未关注
 * 3) 单次同步有数量上限，避免超大会员量拖垮后台请求
 */
class WechatFanService
{
    /**
     * 同步指定公众号粉丝
     * @param WechatAccount $account  公众号账号（小程序不支持）
     * @param int           $maxUsers 单次最多处理粉丝数
     * @return array{pulled:int,synced:int,unsubscribed:int,complete:bool}
     */
    public static function syncAccount(WechatAccount $account, int $maxUsers = 10000): array
    {
        $maxUsers = max(1, min(100000, $maxUsers));
        $api      = new OfficialAccountApi(WechatService::client($account));

        /** @var array<string,true> $seen 去重集合 */
        $seen     = [];
        $openids  = [];
        $next     = '';
        $complete = false;

        while (count($openids) < $maxUsers) {
            $res  = $api->userList($next);
            $list = (array) ($res['data']['openid'] ?? []);
            $next = (string) ($res['next_openid'] ?? '');

            foreach ($list as $openid) {
                $openid = (string) $openid;
                if ($openid === '' || isset($seen[$openid])) {
                    continue;
                }
                $seen[$openid] = true;
                $openids[]     = $openid;
                if (count($openids) >= $maxUsers) {
                    break;
                }
            }

            // 微信用户列表单次最多返回 10000：不足该值或没有 next_openid 说明已拉完
            if ($next === '' || $list === [] || count($list) < 10000) {
                $complete = true;
                break;
            }
        }

        // 按批拉取粉丝资料并幂等写入本地
        $synced = 0;
        foreach (array_chunk($openids, 100) as $chunk) {
            $result = $api->userInfoBatch($chunk);
            foreach ((array) ($result['user_info_list'] ?? []) as $info) {
                if (!is_array($info) || (string) ($info['openid'] ?? '') === '') {
                    continue;
                }
                WechatFans::upsert((int) $account->id, $info);
                $synced++;
            }
        }

        // 完整拉取后才处理取关：微信侧已不存在的 openid 标记为未关注
        $unsubscribed = 0;
        if ($complete) {
            $local = WechatFans::where('account_id', '=', (int) $account->id)
                ->where('subscribe', '=', 1)
                ->column('openid');
            $diff  = $local === [] ? [] : array_diff($local, $openids);
            foreach (array_chunk($diff, 500) as $chunk) {
                $unsubscribed += WechatFans::where('account_id', '=', (int) $account->id)
                    ->whereIn('openid', $chunk)
                    ->update(['subscribe' => 0, 'update_time' => time()]);
            }
        }

        return [
            'pulled'       => count($openids),
            'synced'       => $synced,
            'unsubscribed' => $unsubscribed,
            'complete'     => $complete,
        ];
    }
}