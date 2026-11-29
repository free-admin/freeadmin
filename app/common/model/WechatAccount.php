<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 公众号/小程序账号模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 公众号/小程序账号（fa_wechat_account）
 * AppSecret 使用 AES 加密存储（fa_encrypt），输出时隐藏
 */
class WechatAccount extends BaseModel
{
    /** 账号类型：公众号 */
    public const TYPE_OFFICIAL = 'official';

    /** 账号类型：小程序 */
    public const TYPE_MINI = 'mini';

    /** 主体类型映射 */
    public const VERIFY_TYPES = [
        'personal'     => '个人',
        'enterprise'   => '企业',
        'government'   => '政府',
        'media'        => '媒体',
        'organization' => '组织',
        'other'        => '其他',
    ];

    /** 形态映射 */
    public const ACCOUNT_TYPES = [
        'subscribe' => '订阅号',
        'service'   => '服务号',
        'mini'      => '小程序',
    ];

    /** 数据表名（不含前缀） */
    protected $name = 'wechat_account';

    /** 输出隐藏字段 */
    protected $hidden = ['appsecret'];

    /** 字段类型 */
    protected $type = [
        'id'          => 'integer',
        'status'      => 'integer',
        'create_time' => 'integer',
        'update_time' => 'integer',
    ];

    /**
     * AppSecret 写入：非空时 AES 加密（留空表示不修改，由控制器过滤）
     * @param mixed $value
     * @return string
     */
    public function setAppsecretAttr(mixed $value): string
    {
        $value = trim((string) $value);
        return $value === '' ? '' : fa_encrypt($value);
    }

    /**
     * AppSecret 明文读取（供微信接口调用，禁止输出到页面）
     * @return string
     */
    public function getAppsecretPlainAttr(): string
    {
        $cipher = (string) ($this->getAttr('appsecret') ?? '');
        if ($cipher === '') {
            return '';
        }
        try {
            return fa_decrypt($cipher);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * 类型文本
     */
    public function getTypeTextAttr(mixed $value, array $data): string
    {
        return ($data['type'] ?? '') === self::TYPE_MINI ? '小程序' : '公众号';
    }

    /**
     * 主体类型文本
     */
    public function getVerifyTypeTextAttr(mixed $value, array $data): string
    {
        $key = (string) ($data['verify_type'] ?? '');
        return self::VERIFY_TYPES[$key] ?? '其他';
    }

    /**
     * 形态文本
     */
    public function getAccountTypeTextAttr(mixed $value, array $data): string
    {
        $key = (string) ($data['account_type'] ?? '');
        return self::ACCOUNT_TYPES[$key] ?? $key;
    }

    /**
     * 搜索器：名称/AppID 模糊
     */
    public function searchKeywordAttr(mixed $query, mixed $value): void
    {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $value) . '%';
        $query->where(function ($q) use ($like) {
            $q->where('name', 'like', $like)->whereOr('appid', 'like', $like);
        });
    }

    /**
     * 搜索器：类型
     */
    public function searchTypeAttr(mixed $query, mixed $value): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('type', '=', (string) $value);
        }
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
     * 取启用账号；$type 为空表示不限
     * @param string|null $type official|mini
     * @param int         $accountId 指定账号 ID（0 表示取第一个启用的）
     * @return static|null
     */
    public static function findEnabled(?string $type = null, int $accountId = 0): ?self
    {
        $query = self::where('status', '=', 1);
        if ($type !== null && $type !== '') {
            $query->where('type', '=', $type);
        }
        if ($accountId > 0) {
            $query->where('id', '=', $accountId);
        }
        return $query->order('id asc')->find();
    }

    /**
     * 生成给客户端使用的公开信息（不含密钥）
     * @return array
     */
    public function publicInfo(): array
    {
        return [
            'id'           => (int) $this->id,
            'name'         => (string) $this->name,
            'type'         => (string) $this->type,
            'account_type' => (string) $this->account_type,
            'verify_type'  => (string) $this->verify_type,
            'appid'        => (string) $this->appid,
        ];
    }
}