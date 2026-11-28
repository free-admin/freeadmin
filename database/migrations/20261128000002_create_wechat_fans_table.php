<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_wechat_fans 微信粉丝表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateWechatFansTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('wechat_fans')) {
            return;
        }

        $table = $this->table('wechat_fans', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '微信粉丝表',
        ]);

        $table
            ->addColumn('account_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '所属账号ID'])
            ->addColumn('openid', 'string', ['limit' => 64, 'default' => '', 'comment' => 'OpenID'])
            ->addColumn('unionid', 'string', ['limit' => 64, 'default' => '', 'comment' => 'UnionID'])
            ->addColumn('user_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '绑定的客户端用户ID'])
            ->addColumn('nickname', 'string', ['limit' => 100, 'default' => '', 'comment' => '昵称'])
            ->addColumn('avatar', 'string', ['limit' => 255, 'default' => '', 'comment' => '头像'])
            ->addColumn('gender', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '性别 0未知 1男 2女'])
            ->addColumn('country', 'string', ['limit' => 50, 'default' => '', 'comment' => '国家'])
            ->addColumn('province', 'string', ['limit' => 50, 'default' => '', 'comment' => '省份'])
            ->addColumn('city', 'string', ['limit' => 50, 'default' => '', 'comment' => '城市'])
            ->addColumn('subscribe', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '关注状态 1=已关注 0=未关注'])
            ->addColumn('subscribe_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '关注时间'])
            ->addColumn('tags', 'string', ['limit' => 500, 'default' => '', 'comment' => '标签ID列表（逗号分隔）'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['account_id', 'openid'], ['name' => 'uk_wechat_fans_account_openid', 'unique' => true])
            ->addIndex(['unionid'], ['name' => 'idx_wechat_fans_unionid'])
            ->addIndex(['user_id'], ['name' => 'idx_wechat_fans_user_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('wechat_fans')->drop()->save();
    }
}