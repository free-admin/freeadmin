<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 令牌模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 接口令牌（fa_api_token）
 * token 唯一；admin_id 可为 0（纯客户端凭证）
 */
class ApiToken extends BaseModel
{
    /** 数据表名 */
    protected $name = 'api_token';

    /** 无更新时间 */
    protected $updateTime = false;

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'                   => 'integer',
        'admin_id'             => 'integer',
        'expire_time'          => 'integer',
        'refresh_expire_time'  => 'integer',
        'status'               => 'integer',
        'create_time'          => 'integer',
    ];

    /**
     * 按 token 取有效记录（未删除、未过期、状态正常）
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
     * 失效某客户端的全部历史令牌（重新登录时保证同客户端仅一份有效令牌）
     * @param string $clientId
     * @return int
     */
    public static function invalidateByClient(string $clientId): int
    {
        return self::where('client_id', '=', $clientId)->update(['status' => 0]);
    }
}
