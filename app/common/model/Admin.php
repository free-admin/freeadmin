<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;
use think\model\concern\SoftDelete;

/**
 * 管理员模型（fa_admin）
 * 说明：
 * 1) 密码使用 password_hash(PASSWORD_BCRYPT) 存储，输出时隐藏
 * 2) 软删除同时会由 TrashService 写入回收站记录
 */
class Admin extends BaseModel
{
    use SoftDelete;

    /** 数据表名（不含前缀） */
    protected $name = 'admin';

    /** 输出隐藏字段 */
    protected $hidden = ['password', 'salt'];

    /**
     * 密码写入器：统一 bcrypt 加密，cost 10
     * @param string $value
     * @param array  $data
     * @return string
     */
    public function setPasswordAttr(mixed $value, array $data): string
    {
        if ($value === '' || $value === null) {
            // 留空表示不修改，交由业务层过滤，这里返回占位避免写空
            return (string) ($data['password'] ?? '');
        }
        return password_hash((string) $value, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    /**
     * 校验明文密码是否与存储哈希匹配
     * @param string $plain 待校验明文
     * @return bool
     */
    public function verifyPassword(string $plain): bool
    {
        $hash = (string) ($this->getAttr('password') ?? '');
        if ($hash === '' || $plain === '') {
            return false;
        }
        return password_verify($plain, $hash);
    }

    /**
     * 最后登录时间文本
     * @param mixed $value
     * @param array $data
     * @return string
     */
    public function getLastLoginTimeTextAttr(mixed $value, array $data): string
    {
        return fa_time(($data['last_login_time'] ?? 0));
    }

    /**
     * 锁定剩余分钟数（用于列表展示是否锁定中）
     * @param mixed $value
     * @param array $data
     * @return int
     */
    public function getLockMinutesAttr(mixed $value, array $data): int
    {
        $until = (int) ($data['lock_until'] ?? 0);
        return $until > time() ? (int) ceil(($until - time()) / 60) : 0;
    }

    /**
     * 关联角色（多对多：fa_admin_role）
     * @return \think\model\relation\BelongsToMany
     */
    public function roles(): \think\model\relation\BelongsToMany
    {
        return $this->belongsToMany(Role::class, AdminRole::class, 'role_id', 'admin_id');
    }

    /**
     * 关联个性化配置（一对一）
     * @return \think\model\relation\HasOne
     */
    public function pref(): \think\model\relation\HasOne
    {
        return $this->hasOne(AdminPref::class, 'admin_id');
    }

    /**
     * 搜索器：用户名模糊
     * @param \think\db\Query $query
     * @param mixed           $value
     * @param mixed           $data
     * @return void
     */
    public function searchUsernameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('username', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：昵称模糊
     */
    public function searchNicknameAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('nickname', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：手机号
     */
    public function searchMobileAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('mobile', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：状态
     */
    public function searchStatusAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('status', '=', (int) $value);
        }
    }

    /**
     * 搜索器：创建时间区间（前端传 start_time / end_time 日期字符串）
     */
    public function searchCreateTimeAttr($query, mixed $value, mixed $data): void
    {
        if (!empty($value)) {
            $start = strtotime((string) ($data['start_time'] ?? '') . ' 00:00:00') ?: 0;
            $end   = strtotime((string) ($data['end_time'] ?? '') . ' 23:59:59') ?: time();
            if ($start > 0) {
                $query->whereBetweenTime('create_time', $start, $end);
            }
        }
    }
}
