<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_user_social 客户端用户第三方绑定表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateUserSocialTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('user_social')) {
            return;
        }

        $table = $this->table('user_social', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '客户端用户第三方绑定表',
        ]);

        $table
            ->addColumn('user_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '客户端用户ID'])
            ->addColumn('account_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '微信账号ID'])
            ->addColumn('platform', 'string', ['limit' => 20, 'default' => 'mp', 'comment' => '平台 mp=公众号 mini=小程序'])
            ->addColumn('openid', 'string', ['limit' => 64, 'default' => '', 'comment' => 'OpenID'])
            ->addColumn('unionid', 'string', ['limit' => 64, 'default' => '', 'comment' => 'UnionID'])
            ->addColumn('nickname', 'string', ['limit' => 100, 'default' => '', 'comment' => '昵称快照'])
            ->addColumn('avatar', 'string', ['limit' => 255, 'default' => '', 'comment' => '头像快照'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['account_id', 'openid'], ['name' => 'uk_user_social_account_openid', 'unique' => true])
            ->addIndex(['user_id'], ['name' => 'idx_user_social_user_id'])
            ->addIndex(['unionid'], ['name' => 'idx_user_social_unionid'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('user_social')->drop()->save();
    }
}