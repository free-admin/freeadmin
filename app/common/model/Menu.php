<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 菜单模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 菜单（fa_menu）
 * type：0 目录 / 1 页面菜单 / 2 按钮
 * node_sign：绑定的权限节点标识，用于按角色过滤菜单
 */
class Menu extends BaseModel
{
    /** 数据表名 */
    protected $name = 'menu';

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'     => 'integer',
        'pid'    => 'integer',
        'type'   => 'integer',
        'sort'   => 'integer',
        'status' => 'integer',
        'target' => 'integer',
    ];

    /**
     * 类型文本（读取器与服务层共用，避免两套映射）
     * @param int $type
     * @return string
     */
    public static function typeText(int $type): string
    {
        return match ($type) {
            0       => '目录',
            2       => '按钮',
            default => '菜单',
        };
    }

    /**
     * 类型文本读取器
     * @param mixed $value
     * @param array $data
     * @return string
     */
    public function getTypeTextAttr(mixed $value, array $data): string
    {
        return self::typeText((int) ($data['type'] ?? 0));
    }

    /**
     * 搜索器：所属应用
     */
    public function searchAppAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('app', '=', (string) $value);
        }
    }

    /**
     * 搜索器：菜单名称
     */
    public function searchTitleAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('title', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：状态（0 隐藏 / 1 显示）
     */
    public function searchStatusAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('status', '=', (int) $value);
        }
    }

    /**
     * 搜索器：上级菜单
     */
    public function searchPidAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('pid', '=', (int) $value);
        }
    }
}
