<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户第三方绑定模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 客户端用户第三方绑定（fa_user_social）
 * 唯一键：account_id + openid；unionid 用于同主体多应用之间合并用户
 */
class UserSocial extends BaseModel
{
    /** 数据表名（不含前缀） */
    protected $name = 'user_social';

    /** 字段类型 */
    protected $type = [
        'id'         => 'integer',
        'user_id'    => 'integer',
        'account_id' => 'integer',
        'create_time' => 'integer',
        'update_time' => 'integer',
    ];

    /**
     * 按微信账号+openid 查绑定
     * @param int    $accountId
     * @param string $openid
     * @return static|null
     */
    public static function findByOpenid(int $accountId, string $openid): ?self
    {
        if ($accountId <= 0 || $openid === '') {
            return null;
        }
        return self::where('account_id', '=', $accountId)
            ->where('openid', '=', $openid)
            ->find();
    }

    /**
     * 按 unionid 查绑定（同主体多应用共享用户）
     * @param string $unionid
     * @return static|null
     */
    public static function findByUnionid(string $unionid): ?self
    {
        if ($unionid === '') {
            return null;
        }
        return self::where('unionid', '=', $unionid)->find();
    }
}