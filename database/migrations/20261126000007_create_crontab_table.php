<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：定时任务 + 执行日志
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateCrontabTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('crontab')) {
            $table = $this->table('crontab', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '定时任务表',
            ]);
            $table
                ->addColumn('name', 'string', ['limit' => 50, 'comment' => '任务名称'])
                ->addColumn('task', 'string', ['limit' => 500, 'comment' => '执行目标：命令 或 类@方法'])
                ->addColumn('cron', 'string', ['limit' => 100, 'default' => '* * * * *', 'comment' => 'cron 表达式'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'comment' => '1=启用 0=停用'])
                ->addColumn('last_run', 'integer', ['signed' => false, 'default' => 0, 'comment' => '上次执行时间'])
                ->addColumn('next_run', 'integer', ['signed' => false, 'default' => 0, 'comment' => '下次执行时间'])
                ->addColumn('run_count', 'integer', ['signed' => false, 'default' => 0, 'comment' => '执行次数'])
                ->addColumn('fail_count', 'integer', ['signed' => false, 'default' => 0, 'comment' => '失败次数'])
                ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
                ->addIndex(['status'], ['name' => 'idx_crontab_status'])
                ->create();
        }

        if (!$this->hasTable('crontab_log')) {
            $table = $this->table('crontab_log', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '定时任务执行日志',
            ]);
            $table
                ->addColumn('crontab_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '任务ID'])
                ->addColumn('start_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '开始时间'])
                ->addColumn('end_time', 'integer', ['signed' => false, 'default' => 0, 'comment' => '结束时间'])
                ->addColumn('duration', 'integer', ['signed' => false, 'default' => 0, 'comment' => '耗时毫秒'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 0, 'comment' => '1=成功 0=失败'])
                ->addColumn('output', 'text', ['null' => true, 'comment' => '输出/错误信息'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addIndex(['crontab_id'], ['name' => 'idx_crontab_log_task'])
                ->create();
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if ($this->hasTable('crontab_log')) {
            $this->table('crontab_log')->drop()->save();
        }
        if ($this->hasTable('crontab')) {
            $this->table('crontab')->drop()->save();
        }
    }
}