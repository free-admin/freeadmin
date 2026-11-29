<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_wechat_account 公众号/小程序账号表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateWechatAccountTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('wechat_account')) {
            return;
        }

        $table = $this->table('wechat_account', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '公众号/小程序账号表',
        ]);

        $table
            ->addColumn('name', 'string', ['limit' => 100, 'default' => '', 'comment' => '账号名称'])
            ->addColumn('type', 'string', ['limit' => 20, 'default' => 'official', 'comment' => '账号类型 official=公众号 mini=小程序'])
            ->addColumn('account_type', 'string', ['limit' => 20, 'default' => 'service', 'comment' => '形态 subscribe=订阅号 service=服务号 mini=小程序'])
            ->addColumn('verify_type', 'string', ['limit' => 20, 'default' => 'personal', 'comment' => '主体类型 personal=个人 enterprise=企业 government=政府 media=媒体 organization=组织 other=其他'])
            ->addColumn('appid', 'string', ['limit' => 64, 'default' => '', 'comment' => 'AppID'])
            ->addColumn('appsecret', 'string', ['limit' => 255, 'default' => '', 'comment' => 'AppSecret（AES 加密存储）'])
            ->addColumn('token', 'string', ['limit' => 64, 'default' => '', 'comment' => '服务器配置 Token'])
            ->addColumn('aes_key', 'string', ['limit' => 64, 'default' => '', 'comment' => '消息加解密 EncodingAESKey（43位）'])
            ->addColumn('original_id', 'string', ['limit' => 64, 'default' => '', 'comment' => '原始ID gh_xxx'])
            ->addColumn('qrcode', 'string', ['limit' => 255, 'default' => '', 'comment' => '账号二维码图片'])
            ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
            ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'signed' => false, 'comment' => '1=启用 0=停用'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['appid'], ['name' => 'uk_wechat_account_appid', 'unique' => true])
            ->addIndex(['type'], ['name' => 'idx_wechat_account_type'])
            ->addIndex(['status'], ['name' => 'idx_wechat_account_status'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('wechat_account')->drop()->save();
    }
}