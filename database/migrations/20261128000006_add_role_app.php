<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_role 增加所属应用（角色按应用隔离）
// +----------------------------------------------------------------------

use think\migration\Migrator;

class AddRoleApp extends Migrator
{
    /**
     * 增加 app 字段与索引
     * 默认 admin：历史角色全部归属总后台应用
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('role')) {
            return;
        }
        $table = $this->table('role');
        if ($table->hasColumn('app')) {
            return;
        }
        $table
            ->addColumn('app', 'string', [
                'limit'   => 50,
                'default' => 'admin',
                'comment' => '所属应用（角色按应用隔离，默认总后台）',
                'after'   => 'pid',
            ])
            ->addIndex(['app'], ['name' => 'idx_role_app'])
            ->update();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if (!$this->hasTable('role')) {
            return;
        }
        $table = $this->table('role');
        if (!$table->hasColumn('app')) {
            return;
        }
        $table->removeColumn('app')->removeIndexByName('idx_role_app')->update();
    }
}