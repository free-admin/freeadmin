<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_region 省市区数据表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateRegionTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('region')) {
            return;
        }

        $table = $this->table('region', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '省市区数据表',
        ]);

        $table
            ->addColumn('pid', 'integer', ['signed' => false, 'default' => 0, 'comment' => '父级ID，0=省级'])
            ->addColumn('name', 'string', ['limit' => 50, 'comment' => '名称'])
            ->addColumn('code', 'string', ['limit' => 20, 'default' => '', 'comment' => '行政区划编码'])
            ->addColumn('level', 'boolean', ['limit' => 1, 'default' => 1, 'comment' => '1=省 2=市 3=区县'])
            ->addColumn('sort', 'integer', ['signed' => false, 'default' => 0, 'comment' => '排序'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'comment' => '1=启用 0=禁用'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['pid'], ['name' => 'idx_region_pid'])
            ->addIndex(['code'], ['name' => 'uk_region_code', 'unique' => true])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('region')->drop()->save();
    }
}