<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_admin_pref 管理员个性化配置表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateAdminPrefTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('admin_pref')) {
            return;
        }

        $table = $this->table('admin_pref', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '管理员个性化配置表（布局偏好按管理员独立保存）',
        ]);

        $table
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '管理员ID'])
            ->addColumn('layout', 'string', ['limit' => 20, 'default' => 'side', 'comment' => '布局：side/side_top/top/mixed'])
            ->addColumn('theme', 'string', ['limit' => 20, 'default' => 'default', 'comment' => '整体主题'])
            ->addColumn('sidebar_theme', 'string', ['limit' => 20, 'default' => 'dark', 'comment' => '侧边栏主题'])
            ->addColumn('menu_collapse', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '侧边栏是否默认折叠'])
            ->addColumn('tab_mode', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '多标签页开关'])
            ->addColumn('extra', 'json', ['null' => true, 'default' => null, 'comment' => '额外偏好（JSON）'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['admin_id'], ['name' => 'uk_admin_pref_admin_id', 'unique' => true])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('admin_pref')->drop()->save();
    }
}
