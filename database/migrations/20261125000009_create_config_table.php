<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_config 配置项表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateConfigTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('config')) {
            return;
        }

        $table = $this->table('config', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '系统配置项表',
        ]);

        $table
            ->addColumn('group_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '分组ID'])
            ->addColumn('code', 'string', ['limit' => 80, 'default' => '', 'comment' => '配置标识'])
            ->addColumn('title', 'string', ['limit' => 80, 'default' => '', 'comment' => '配置名称'])
            ->addColumn('type', 'string', ['limit' => 20, 'default' => 'text', 'comment' => 'text/textarea/number/switch/select/image/file'])
            ->addColumn('value', 'text', ['null' => true, 'default' => null, 'comment' => '配置值'])
            ->addColumn('options', 'text', ['null' => true, 'default' => null, 'comment' => '选项JSON，select 类型使用'])
            ->addColumn('tip', 'string', ['limit' => 255, 'default' => '', 'comment' => '填写提示'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['code'], ['name' => 'uk_config_code', 'unique' => true])
            ->addIndex(['group_id'], ['name' => 'idx_config_group_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('config')->drop()->save();
    }
}
