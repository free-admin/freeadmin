<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_user_token 客户端用户令牌表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateUserTokenTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('user_token')) {
            return;
        }

        $table = $this->table('user_token', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '客户端用户令牌表',
        ]);

        $table
            ->addColumn('user_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '客户端用户ID'])
            ->addColumn('token', 'string', ['limit' => 128, 'default' => '', 'comment' => '访问令牌'])
            ->addColumn('refresh_token', 'string', ['limit' => 128, 'default' => '', 'comment' => '刷新令牌'])
            ->addColumn('platform', 'string', ['limit' => 20, 'default' => 'h5', 'comment' => '登录端 h5/mp/mini/app/pc'])
            ->addColumn('expire_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '令牌过期时间'])
            ->addColumn('refresh_expire_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '刷新令牌过期时间'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=有效 0=已失效'])
            ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '签发IP'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['token'], ['name' => 'uk_user_token_token', 'unique' => true])
            ->addIndex(['refresh_token'], ['name' => 'idx_user_token_refresh'])
            ->addIndex(['user_id', 'platform'], ['name' => 'idx_user_token_user_platform'])
            ->addIndex(['expire_time'], ['name' => 'idx_user_token_expire_time'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('user_token')->drop()->save();
    }
}