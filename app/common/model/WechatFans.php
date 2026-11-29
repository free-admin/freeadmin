<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信粉丝模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 微信粉丝（fa_wechat_fans）
 * 唯一键：account_id + openid；user_id 关联客户端用户
 */
class WechatFans extends BaseModel
{
    /** 数据表名（不含前缀） */
    protected $name = 'wechat_fans';

    /** 字段类型 */
    protected $type = [
        'id'             => 'integer',
        'account_id'     => 'integer',
        'user_id'        => 'integer',
        'gender'         => 'integer',
        'subscribe'      => 'integer',
        'subscribe_time' => 'integer',
        'create_time'    => 'integer',
        'update_time'    => 'integer',
    ];

    /**
     * 性别文本
     */
    public function getGenderTextAttr(mixed $value, array $data): string
    {
        return [1 => '男', 2 => '女'][(int) ($data['gender'] ?? 0)] ?? '未知';
    }

    /**
     * 关注状态文本
     */
    public function getSubscribeTextAttr(mixed $value, array $data): string
    {
        return (int) ($data['subscribe'] ?? 0) === 1 ? '已关注' : '未关注';
    }

    /**
     * 关注时间文本
     */
    public function getSubscribeTimeTextAttr(mixed $value, array $data): string
    {
        $time = (int) ($data['subscribe_time'] ?? 0);
        return $time > 0 ? fa_time($time) : '-';
    }

    /**
     * 按账号+openid 查粉丝
     * @param int    $accountId
     * @param string $openid
     * @return static|null
     */
    public static function findByOpenid(int $accountId, string $openid): ?self
    {
        if ($accountId <= 0 || $openid === '') {
            return null;
        }
        return self::where('account_id', '=', $accountId)->where('openid', '=', $openid)->find();
    }

    /**
     * 按微信用户信息保存/更新粉丝（幂等）
     * @param int   $accountId
     * @param array $info  微信接口返回的用户信息
     * @return static
     */
    public static function upsert(int $accountId, array $info): self
    {
        $openid = (string) ($info['openid'] ?? '');
        $row    = self::findByOpenid($accountId, $openid);
        $data   = [
            'unionid'        => (string) ($info['unionid'] ?? ''),
            'nickname'       => (string) ($info['nickname'] ?? ''),
            'avatar'         => (string) ($info['headimgurl'] ?? ''),
            'gender'         => (int) ($info['sex'] ?? 0),
            'country'        => (string) ($info['country'] ?? ''),
            'province'       => (string) ($info['province'] ?? ''),
            'city'           => (string) ($info['city'] ?? ''),
            'subscribe'      => (int) ($info['subscribe'] ?? 1) === 1 ? 1 : 0,
            'subscribe_time' => (int) ($info['subscribe_time'] ?? 0),
            'tags'           => implode(',', array_map('intval', (array) ($info['tagid_list'] ?? []))),
            'remark'         => (string) ($info['remark'] ?? ''),
        ];
        if ($row === null) {
            $data['account_id'] = $accountId;
            $data['openid']     = $openid;
            return self::create($data);
        }
        $row->save($data);
        return $row;
    }
}