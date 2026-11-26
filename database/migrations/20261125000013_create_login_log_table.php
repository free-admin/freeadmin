<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_login_log 登录日志表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateLoginLogTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('login_log')) {
            return;
        }

        $table = $this->table('login_log', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '登录日志表',
        ]);

        $table
            ->addColumn('username', 'string', ['limit' => 50, 'default' => '', 'comment' => '登录账号'])
            ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '登录IP'])
            ->addColumn('ua', 'string', ['limit' => 255, 'default' => '', 'comment' => 'User-Agent'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=成功 0=失败'])
            ->addColumn('msg', 'string', ['limit' => 255, 'default' => '', 'comment' => '结果说明'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['create_time'], ['name' => 'idx_login_log_create_time'])
            ->addIndex(['username'], ['name' => 'idx_login_log_username'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('login_log')->drop()->save();
    }
}
