<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 客户端用户模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 客户端用户（fa_user）
 * 说明：
 * 1) 密码使用 password_hash(PASSWORD_BCRYPT) 存储，输出时隐藏
 * 2) 登录方式：账号密码 / 手机验证码 / 公众号授权 / 小程序登录
 */
class User extends BaseModel
{
    /** 数据表名（不含前缀） */
    protected $name = 'user';

    /** 输出隐藏字段 */
    protected $hidden = ['password'];

    /** 字段类型 */
    protected $type = [
        'id'              => 'integer',
        'gender'          => 'integer',
        'status'          => 'integer',
        'last_login_time' => 'integer',
        'create_time'     => 'integer',
        'update_time'     => 'integer',
    ];

    /**
     * 密码写入器：统一 bcrypt 加密，cost 10
     * @param mixed $value
     * @return string
     */
    public function setPasswordAttr(mixed $value): string
    {
        $value = (string) $value;
        if ($value === '') {
            return '';
        }
        return password_hash($value, PASSWORD_BCRYPT, ['cost' => 10]);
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
     * 搜索器：用户名/昵称/手机号模糊
     * @param \think\db\Query $query
     * @param mixed           $value
     * @return void
     */
    public function searchKeywordAttr(mixed $query, mixed $value): void
    {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $value) . '%';
        $query->where(function ($q) use ($like) {
            $q->where('username', 'like', $like)
                ->whereOr('nickname', 'like', $like)
                ->whereOr('mobile', 'like', $like);
        });
    }

    /**
     * 搜索器：状态
     */
    public function searchStatusAttr(mixed $query, mixed $value): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('status', '=', (int) $value);
        }
    }

    /**
     * 登录成功后的记录更新
     * @return void
     */
    public function touchLogin(): void
    {
        $this->save([
            'last_login_time' => time(),
            'last_login_ip'   => fa_ip(),
        ]);
    }

    /**
     * 接口输出信息（客户端本人可见，不含密码）
     * @return array
     */
    public function toApi(): array
    {
        return [
            'id'              => (int) $this->id,
            'username'        => (string) $this->username,
            'nickname'        => (string) $this->nickname,
            'avatar'          => (string) $this->avatar,
            'mobile'          => (string) $this->mobile,
            'email'           => (string) $this->email,
            'gender'          => (int) $this->gender,
            'status'          => (int) $this->status,
            'last_login_time' => fa_time($this->getAttr('last_login_time')),
            'create_time'     => fa_time($this->getAttr('create_time')),
        ];
    }
}