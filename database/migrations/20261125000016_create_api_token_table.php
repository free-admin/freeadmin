<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_api_token 接口令牌表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateApiTokenTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('api_token')) {
            return;
        }

        $table = $this->table('api_token', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => 'API 令牌表',
        ]);

        $table
            ->addColumn('client_id', 'string', ['limit' => 64, 'default' => '', 'comment' => '客户端标识'])
            ->addColumn('token', 'string', ['limit' => 128, 'default' => '', 'comment' => '访问令牌'])
            ->addColumn('refresh_token', 'string', ['limit' => 128, 'default' => '', 'comment' => '刷新令牌'])
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '关联管理员ID'])
            ->addColumn('expire_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '令牌过期时间'])
            ->addColumn('refresh_expire_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '刷新令牌过期时间'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=有效 0=已失效'])
            ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '签发IP'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['token'], ['name' => 'uk_api_token_token', 'unique' => true])
            ->addIndex(['client_id'], ['name' => 'idx_api_token_client_id'])
            ->addIndex(['expire_time'], ['name' => 'idx_api_token_expire_time'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('api_token')->drop()->save();
    }
}
