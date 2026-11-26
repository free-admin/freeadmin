<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_admin 增加部门与单点登录令牌
// +----------------------------------------------------------------------

use think\migration\Migrator;

class AddAdminDeptToken extends Migrator
{
    /**
     * 增加字段
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('admin')) {
            return;
        }

        $table = $this->table('admin');
        if (!$table->hasColumn('dept_id')) {
            $table->addColumn('dept_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '所属部门ID']);
        }
        if (!$table->hasColumn('login_token')) {
            $table->addColumn('login_token', 'string', ['limit' => 64, 'default' => '', 'comment' => '当前会话令牌（同账号踢下线）']);
        }
        $table->update();

        // think-migration 自带 Phinx 版本无 getIndexes()，用 hasIndexByName() 判重
        if (!$this->table('admin')->hasIndexByName('idx_admin_dept_id')) {
            $this->table('admin')->addIndex(['dept_id'], ['name' => 'idx_admin_dept_id'])->update();
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if (!$this->hasTable('admin')) {
            return;
        }
        $table = $this->table('admin');
        if ($table->hasColumn('dept_id')) {
            $table->removeColumn('dept_id');
        }
        if ($table->hasColumn('login_token')) {
            $table->removeColumn('login_token');
        }
        $table->update();
    }
}