<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_user 客户端用户表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateUserTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('user')) {
            return;
        }

        $table = $this->table('user', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '客户端用户表',
        ]);

        $table
            ->addColumn('username', 'string', ['limit' => 50, 'default' => '', 'comment' => '用户名'])
            ->addColumn('password', 'string', ['limit' => 255, 'default' => '', 'comment' => '密码（bcrypt）'])
            ->addColumn('nickname', 'string', ['limit' => 50, 'default' => '', 'comment' => '昵称'])
            ->addColumn('avatar', 'string', ['limit' => 255, 'default' => '', 'comment' => '头像'])
            ->addColumn('mobile', 'string', ['limit' => 20, 'default' => '', 'comment' => '手机号'])
            ->addColumn('email', 'string', ['limit' => 100, 'default' => '', 'comment' => '邮箱'])
            ->addColumn('gender', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '性别 0未知 1男 2女'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=禁用'])
            ->addColumn('last_login_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '最后登录时间'])
            ->addColumn('last_login_ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '最后登录IP'])
            ->addColumn('register_ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '注册IP'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['username'], ['name' => 'uk_user_username', 'unique' => true])
            ->addIndex(['mobile'], ['name' => 'idx_user_mobile'])
            ->addIndex(['status'], ['name' => 'idx_user_status'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('user')->drop()->save();
    }
}