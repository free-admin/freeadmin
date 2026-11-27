<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_role 角色表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateRoleTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('role')) {
            return;
        }

        $table = $this->table('role', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '角色表',
        ]);

        $table
            ->addColumn('pid', 'integer', ['signed' => false, 'default' => 0, 'comment' => '上级角色（支持角色分组层级）'])
            ->addColumn('name', 'string', ['limit' => 50, 'comment' => '角色名称'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=禁用'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addColumn('delete_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '软删除时间'])
            ->addIndex(['pid'], ['name' => 'idx_role_pid'])
            ->addIndex(['delete_time'], ['name' => 'idx_role_delete_time'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('role')->drop()->save();
    }
}
