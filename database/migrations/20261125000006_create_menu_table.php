<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_menu 菜单表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateMenuTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('menu')) {
            return;
        }

        $table = $this->table('menu', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '菜单表',
        ]);

        $table
            ->addColumn('pid', 'integer', ['signed' => false, 'default' => 0, 'comment' => '上级菜单ID'])
            ->addColumn('app', 'string', ['limit' => 50, 'default' => 'admin', 'comment' => '所属应用'])
            ->addColumn('type', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '0=目录 1=页面菜单 2=按钮'])
            ->addColumn('title', 'string', ['limit' => 50, 'default' => '', 'comment' => '菜单标题'])
            ->addColumn('icon', 'string', ['limit' => 50, 'default' => '', 'comment' => 'Layui 图标类名'])
            ->addColumn('url', 'string', ['limit' => 255, 'default' => '', 'comment' => '地址，如 admin/index/index'])
            ->addColumn('node_sign', 'string', ['limit' => 160, 'default' => '', 'comment' => '绑定的权限节点标识'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=显示 0=隐藏'])
            ->addColumn('target', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '0=当前窗口 1=新窗口'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['pid'], ['name' => 'idx_menu_pid'])
            ->addIndex(['node_sign'], ['name' => 'idx_menu_node_sign'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('menu')->drop()->save();
    }
}
