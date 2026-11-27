<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：短信发送日志 + 邮件发送日志
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateSmsMailLogTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('sms_log')) {
            $table = $this->table('sms_log', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '短信发送日志',
            ]);
            $table
                ->addColumn('mobile', 'string', ['limit' => 20, 'comment' => '手机号'])
                ->addColumn('driver', 'string', ['limit' => 20, 'default' => '', 'comment' => '驱动 log/aliyun/custom'])
                ->addColumn('scene', 'string', ['limit' => 50, 'default' => '', 'comment' => '业务场景/模板标识'])
                ->addColumn('params', 'text', ['null' => true, 'comment' => '模板参数 JSON'])
                ->addColumn('content', 'string', ['limit' => 500, 'default' => '', 'comment' => '发送内容或摘要'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 0, 'comment' => '1=成功 0=失败'])
                ->addColumn('result', 'string', ['limit' => 500, 'default' => '', 'comment' => '网关返回/错误信息'])
                ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '操作人'])
                ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '来源IP'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addIndex(['mobile'], ['name' => 'idx_sms_log_mobile'])
                ->addIndex(['create_time'], ['name' => 'idx_sms_log_time'])
                ->create();
        }

        if (!$this->hasTable('mail_log')) {
            $table = $this->table('mail_log', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '邮件发送日志',
            ]);
            $table
                ->addColumn('to_addr', 'string', ['limit' => 255, 'comment' => '收件人'])
                ->addColumn('subject', 'string', ['limit' => 255, 'default' => '', 'comment' => '主题'])
                ->addColumn('scene', 'string', ['limit' => 50, 'default' => '', 'comment' => '业务场景'])
                ->addColumn('content', 'text', ['null' => true, 'comment' => '正文（HTML）'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 0, 'comment' => '1=成功 0=失败'])
                ->addColumn('error', 'string', ['limit' => 500, 'default' => '', 'comment' => '失败原因'])
                ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '操作人'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addIndex(['to_addr'], ['name' => 'idx_mail_log_to'])
                ->addIndex(['create_time'], ['name' => 'idx_mail_log_time'])
                ->create();
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if ($this->hasTable('sms_log')) {
            $this->table('sms_log')->drop()->save();
        }
        if ($this->hasTable('mail_log')) {
            $this->table('mail_log')->drop()->save();
        }
    }
}