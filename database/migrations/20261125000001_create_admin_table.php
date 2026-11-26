<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_admin 管理员表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateAdminTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('admin')) {
            return;
        }

        $table = $this->table('admin', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '管理员表',
        ]);

        $table
            ->addColumn('username', 'string', ['limit' => 50, 'comment' => '登录账号'])
            ->addColumn('nickname', 'string', ['limit' => 50, 'comment' => '昵称'])
            ->addColumn('avatar', 'string', ['limit' => 255, 'default' => '', 'comment' => '头像'])
            ->addColumn('password', 'string', ['limit' => 255, 'comment' => '密码哈希（bcrypt）'])
            ->addColumn('salt', 'string', ['limit' => 32, 'default' => '', 'comment' => '密码盐（兼容保留）'])
            ->addColumn('mobile', 'string', ['limit' => 20, 'default' => '', 'comment' => '手机号'])
            ->addColumn('email', 'string', ['limit' => 100, 'default' => '', 'comment' => '邮箱'])
            ->addColumn('is_super', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '1=超级管理员'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=禁用'])
            ->addColumn('last_login_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '最后登录时间'])
            ->addColumn('last_login_ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '最后登录IP'])
            ->addColumn('login_fail', 'smallinteger', ['signed' => false, 'default' => 0, 'comment' => '连续登录失败次数'])
            ->addColumn('lock_until', 'integer', ['signed' => false, 'default' => 0, 'comment' => '锁定截止时间'])
            ->addColumn('ip_whitelist', 'string', ['limit' => 500, 'default' => '', 'comment' => '登录IP白名单，逗号分隔'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addColumn('delete_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '软删除时间'])
            ->addIndex(['username'], ['name' => 'uk_admin_username', 'unique' => true])
            ->addIndex(['delete_time'], ['name' => 'idx_admin_delete_time'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('admin')->drop()->save();
    }
}
