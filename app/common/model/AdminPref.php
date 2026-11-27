<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员个性化配置模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 管理员个性化配置（fa_admin_pref）
 * 每个管理员一条记录（admin_id 唯一），保存布局、主题、菜单折叠等偏好
 * 说明：该表只有 update_time，无 create_time，基类时间戳约定在此覆盖
 */
class AdminPref extends BaseModel
{
    /** 数据表名 */
    protected $name = 'admin_pref';

    /** 该表无创建时间字段 */
    protected $createTime = false;

    /** 该表无软删除 */
    protected $deleteTime = false;

    /** JSON 字段（基类该属性无类型声明，子类必须保持一致） */
    protected $json = ['extra'];

    /** JSON 读取为数组 */
    protected $jsonAssoc = true;

    /** 字段类型 */
    protected $type = [
        'admin_id'      => 'integer',
        'menu_collapse' => 'integer',
    ];

    /**
     * 按管理员取配置，不存在则创建默认配置
     * @param int $adminId
     * @return static
     */
    public static function findOrCreate(int $adminId): self
    {
        $row = self::where('admin_id', '=', $adminId)->find();
        if ($row === null) {
            $row = new self();
            $row->save([
                'admin_id'      => $adminId,
                'layout'        => (string) config('freeadmin.admin.default_layout', 'side'),
                'theme'         => (string) config('freeadmin.admin.default_theme', 'dark'),
                'sidebar_theme' => (string) config('freeadmin.admin.default_sidebar_theme', 'dark'),
                'menu_collapse' => 0,
                'tab_mode'      => (int) config('freeadmin.admin.default_tab_mode', 1),
                'extra'         => [],
            ]);
        }
        return $row;
    }
}
