<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_role 增加数据权限范围
// +----------------------------------------------------------------------

use think\migration\Migrator;

class AddRoleDataScope extends Migrator
{
    /**
     * 增加字段
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('role')) {
            return;
        }
        $table = $this->table('role');
        if (!$table->hasColumn('data_scope')) {
            $table->addColumn('data_scope', 'smallinteger', ['signed' => false, 'default' => 0, 'comment' => '数据范围 0=全部 1=本部门 2=本部门及下级 3=仅本人 4=自定义']);
        }
        if (!$table->hasColumn('dept_ids')) {
            $table->addColumn('dept_ids', 'string', ['limit' => 1000, 'default' => '', 'comment' => '自定义部门ID，逗号分隔']);
        }
        $table->update();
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
        if ($table->hasColumn('data_scope')) {
            $table->removeColumn('data_scope');
        }
        if ($table->hasColumn('dept_ids')) {
            $table->removeColumn('dept_ids');
        }
        $table->update();
    }
}