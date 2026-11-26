<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_config_group 配置分组表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateConfigGroupTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('config_group')) {
            return;
        }

        $table = $this->table('config_group', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '系统配置分组表',
        ]);

        $table
            ->addColumn('name', 'string', ['limit' => 50, 'default' => '', 'comment' => '分组名称'])
            ->addColumn('code', 'string', ['limit' => 50, 'default' => '', 'comment' => '分组标识'])
            ->addColumn('icon', 'string', ['limit' => 50, 'default' => '', 'comment' => 'Layui 图标类名'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['code'], ['name' => 'uk_config_group_code', 'unique' => true])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('config_group')->drop()->save();
    }
}
