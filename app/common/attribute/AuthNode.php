<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点注解（PHP8 Attribute）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\attribute;

use Attribute;

/**
 * 权限节点注解
 * 标注在控制器 public 方法上，供 freeadmin:node 扫描写入 fa_auth_node，
 * 同时供 Permission 权限中间件校验使用。
 *
 * 用法：
 *   #[AuthNode(title: '管理员列表', module: 'system')]
 *   public function index() {}
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class AuthNode
{
    /**
     * @param string $title  节点名称（日志与权限树展示）
     * @param string $module 所属模块分组，如 system / monitor
     * @param string $app    所属应用，留空则取当前应用名
     * @param bool   $menu   是否为菜单类节点（扫描时可自动同步菜单）
     */
    public function __construct(
        public string $title = '',
        public string $module = '',
        public string $app = '',
        public bool $menu = false,
    ) {
    }
}
