<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_role_node 角色-节点关联表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateRoleNodeTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('role_node')) {
            return;
        }

        $table = $this->table('role_node', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '角色-权限节点关联表',
        ]);

        $table
            ->addColumn('role_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '角色ID'])
            ->addColumn('node_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '节点ID'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['role_id', 'node_id'], ['name' => 'uk_role_node', 'unique' => true])
            ->addIndex(['node_id'], ['name' => 'idx_role_node_node_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('role_node')->drop()->save();
    }
}
