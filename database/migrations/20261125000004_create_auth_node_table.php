<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_auth_node 权限节点表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateAuthNodeTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('auth_node')) {
            return;
        }

        $table = $this->table('auth_node', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '权限节点表',
        ]);

        $table
            ->addColumn('app', 'string', ['limit' => 50, 'default' => 'admin', 'comment' => '应用名'])
            ->addColumn('controller', 'string', ['limit' => 80, 'default' => '', 'comment' => '控制器（小写下划线，多级用/分隔）'])
            ->addColumn('action', 'string', ['limit' => 80, 'default' => '', 'comment' => '方法（小写下划线）'])
            ->addColumn('sign', 'string', ['limit' => 160, 'default' => '', 'comment' => '唯一标识 app/controller/action'])
            ->addColumn('title', 'string', ['limit' => 100, 'default' => '', 'comment' => '节点名称'])
            ->addColumn('module', 'string', ['limit' => 50, 'default' => '', 'comment' => '模块分组'])
            ->addColumn('is_menu', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '是否绑定菜单'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=已失效'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['sign'], ['name' => 'uk_auth_node_sign', 'unique' => true])
            ->addIndex(['app', 'controller'], ['name' => 'idx_auth_node_app_controller'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('auth_node')->drop()->save();
    }
}
