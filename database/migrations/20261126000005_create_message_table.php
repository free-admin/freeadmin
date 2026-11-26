<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_message 站内消息表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateMessageTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('message')) {
            return;
        }

        $table = $this->table('message', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '站内消息表',
        ]);

        $table
            ->addColumn('sender_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '发送人ID，0=系统'])
            ->addColumn('receiver_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '接收人ID'])
            ->addColumn('title', 'string', ['limit' => 100, 'comment' => '标题'])
            ->addColumn('content', 'text', ['comment' => '内容（Markdown）'])
            ->addColumn('type', 'smallinteger', ['signed' => false, 'default' => 1, 'comment' => '1=系统 2=公告 3=任务'])
            ->addColumn('is_read', 'boolean', ['limit' => 1, 'default' => 0, 'comment' => '1=已读'])
            ->addColumn('read_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '阅读时间'])
            ->addColumn('link', 'string', ['limit' => 255, 'default' => '', 'comment' => '跳转地址'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addColumn('delete_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '软删除时间'])
            ->addIndex(['receiver_id', 'is_read'], ['name' => 'idx_message_receiver_read'])
            ->addIndex(['sender_id'], ['name' => 'idx_message_sender'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('message')->drop()->save();
    }
}