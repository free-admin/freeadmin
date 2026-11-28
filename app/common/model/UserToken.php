<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户令牌模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 客户端用户令牌（fa_user_token）
 * token 唯一；同一用户同一登录端仅保留一份有效令牌
 */
class UserToken extends BaseModel
{
    /** 数据表名（不含前缀） */
    protected $name = 'user_token';

    /** 字段类型 */
    protected $type = [
        'id'                  => 'integer',
        'user_id'             => 'integer',
        'expire_time'         => 'integer',
        'refresh_expire_time' => 'integer',
        'status'              => 'integer',
        'create_time'         => 'integer',
        'update_time'         => 'integer',
    ];

    /**
     * 按 token 取有效记录（未过期、状态正常）
     * @param string $token
     * @return static|null
     */
    public static function findValid(string $token): ?self
    {
        if ($token === '') {
            return null;
        }
        return self::where('token', '=', $token)
            ->where('status', '=', 1)
            ->where('expire_time', '>', time())
            ->find();
    }

    /**
     * 按 refresh_token 取记录（校验刷新有效期）
     * @param string $refreshToken
     * @return static|null
     */
    public static function findByRefresh(string $refreshToken): ?self
    {
        if ($refreshToken === '') {
            return null;
        }
        return self::where('refresh_token', '=', $refreshToken)
            ->where('status', '=', 1)
            ->where('refresh_expire_time', '>', time())
            ->find();
    }

    /**
     * 失效某用户某登录端的全部令牌（重新登录时保证单端仅一份有效令牌）
     * @param int    $userId
     * @param string $platform
     * @return int
     */
    public static function invalidateByUser(int $userId, string $platform): int
    {
        return self::where('user_id', '=', $userId)
            ->where('platform', '=', $platform)
            ->update(['status' => 0]);
    }
}