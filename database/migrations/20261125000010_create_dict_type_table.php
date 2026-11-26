<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_dict_type 字典类型表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateDictTypeTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('dict_type')) {
            return;
        }

        $table = $this->table('dict_type', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '字典类型表',
        ]);

        $table
            ->addColumn('name', 'string', ['limit' => 50, 'default' => '', 'comment' => '字典名称'])
            ->addColumn('code', 'string', ['limit' => 50, 'default' => '', 'comment' => '字典标识'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=禁用'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['code'], ['name' => 'uk_dict_type_code', 'unique' => true])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('dict_type')->drop()->save();
    }
}
