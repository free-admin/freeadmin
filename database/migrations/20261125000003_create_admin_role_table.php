<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_admin_role 管理员-角色关联表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateAdminRoleTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('admin_role')) {
            return;
        }

        $table = $this->table('admin_role', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '管理员-角色关联表',
        ]);

        $table
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '管理员ID'])
            ->addColumn('role_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '角色ID'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['admin_id', 'role_id'], ['name' => 'uk_admin_role', 'unique' => true])
            ->addIndex(['role_id'], ['name' => 'idx_admin_role_role_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('admin_role')->drop()->save();
    }
}
