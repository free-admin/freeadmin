<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件注册表模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 插件（fa_plugin）
 * JSON 字段：author/price/requires/dependencies/conflicts/hooks/menus/nodes/settings/settings_values
 */
class Plugin extends BaseModel
{
    /** 数据表名 */
    protected $name = 'plugin';

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'           => 'integer',
        'status'       => 'integer',
        'installed_at' => 'integer',
    ];

    /**
     * 解析设置项已保存值
     * @return array
     */
    public function settingValues(): array
    {
        return self::parseJson($this->getData('settings_values'));
    }

    /**
     * 设置项 schema
     * @return array
     */
    public function settingSchema(): array
    {
        return self::parseJson($this->getData('settings'));
    }
}
