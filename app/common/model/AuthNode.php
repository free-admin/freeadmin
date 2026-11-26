<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点模型
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\model;

use app\common\base\BaseModel;

/**
 * 权限节点（fa_auth_node）
 * sign 唯一：strtolower(app/controller/action)
 * 说明：节点不删除源码已消失的记录，只置 status=0（由扫描命令维护）
 */
class AuthNode extends BaseModel
{
    /** 数据表名 */
    protected $name = 'auth_node';

    /** 该表无软删除，覆盖基类约定 */
    protected $deleteTime = false;

    /** 字段类型 */
    protected $type = [
        'id'      => 'integer',
        'is_menu' => 'integer',
        'status'  => 'integer',
    ];

    /**
     * 搜索器：应用
     */
    public function searchAppAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('app', '=', (string) $value);
        }
    }

    /**
     * 搜索器：模块
     */
    public function searchModuleAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('module', '=', (string) $value);
        }
    }

    /**
     * 搜索器：控制器
     */
    public function searchControllerAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $query->where('controller', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%');
        }
    }

    /**
     * 搜索器：关键词（节点名称 / 标识）
     */
    public function searchKeywordAttr($query, mixed $value, mixed $data): void
    {
        if ($value !== '' && $value !== null) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $value) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', $keyword)->whereOr('sign', 'like', $keyword);
            });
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
}
