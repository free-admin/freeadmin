<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_trash 回收站表
// +----------------------------------------------------------------------

use Phinx\Db\Adapter\MysqlAdapter;
use think\migration\Migrator;

class CreateTrashTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('trash')) {
            return;
        }

        $table = $this->table('trash', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '回收站表',
        ]);

        $table
            ->addColumn('app', 'string', ['limit' => 50, 'default' => '', 'comment' => '来源应用'])
            ->addColumn('table_name', 'string', ['limit' => 80, 'default' => '', 'comment' => '来源数据表（含前缀）'])
            ->addColumn('pk', 'string', ['limit' => 50, 'default' => '', 'comment' => '主键值'])
            ->addColumn('data', 'text', ['limit' => MysqlAdapter::TEXT_LONG, 'null' => true, 'default' => null, 'comment' => '原始数据JSON'])
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '操作人ID'])
            ->addColumn('admin_name', 'string', ['limit' => 50, 'default' => '', 'comment' => '操作人账号'])
            ->addColumn('is_restored', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '1=已还原'])
            ->addColumn('restore_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '还原时间'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['table_name', 'pk'], ['name' => 'idx_trash_table_pk'])
            ->addIndex(['create_time'], ['name' => 'idx_trash_create_time'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('trash')->drop()->save();
    }
}
