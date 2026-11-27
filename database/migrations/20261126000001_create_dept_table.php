<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_dept 部门表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateDeptTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('dept')) {
            return;
        }

        $table = $this->table('dept', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '部门表',
        ]);

        $table
            ->addColumn('pid', 'integer', ['signed' => false, 'default' => 0, 'comment' => '上级部门ID，0=顶级'])
            ->addColumn('name', 'string', ['limit' => 50, 'comment' => '部门名称'])
            ->addColumn('code', 'string', ['limit' => 50, 'default' => '', 'comment' => '部门编码'])
            ->addColumn('leader', 'string', ['limit' => 50, 'default' => '', 'comment' => '负责人'])
            ->addColumn('phone', 'string', ['limit' => 20, 'default' => '', 'comment' => '联系电话'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序，越大越靠前'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'comment' => '1=启用 0=禁用'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addColumn('delete_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '软删除时间'])
            ->addIndex(['pid'], ['name' => 'idx_dept_pid'])
            ->addIndex(['code'], ['name' => 'idx_dept_code'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('dept')->drop()->save();
    }
}