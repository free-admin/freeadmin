<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_dict_item 字典项表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateDictItemTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('dict_item')) {
            return;
        }

        $table = $this->table('dict_item', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '字典项表',
        ]);

        $table
            ->addColumn('type_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '字典类型ID'])
            ->addColumn('label', 'string', ['limit' => 50, 'default' => '', 'comment' => '显示文本'])
            ->addColumn('value', 'string', ['limit' => 50, 'default' => '', 'comment' => '存储值'])
            ->addColumn('css_class', 'string', ['limit' => 50, 'default' => '', 'comment' => '标签样式类名'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=禁用'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['type_id'], ['name' => 'idx_dict_item_type_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('dict_item')->drop()->save();
    }
}
