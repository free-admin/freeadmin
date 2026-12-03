<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件本地授权缓存模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 插件本地授权缓存（fa_plugin_license）
 * 授权真源在云服务端，本地仅缓存校验结果
 */
class PluginLicense extends BaseModel
{
    /** 数据表名 */
    protected $name = 'plugin_license';

    /** 无软删除 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'         => 'integer',
        'expires_at' => 'integer',
        'synced_at'  => 'integer',
    ];
}
