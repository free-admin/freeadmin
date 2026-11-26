<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_log 操作日志表
// +----------------------------------------------------------------------

use Phinx\Db\Adapter\MysqlAdapter;
use think\migration\Migrator;

class CreateLogTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('log')) {
            return;
        }

        $table = $this->table('log', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'limit'     => MysqlAdapter::INT_BIG,
            'comment'   => '后台操作日志表',
        ]);

        $table
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '操作人ID'])
            ->addColumn('admin_name', 'string', ['limit' => 50, 'default' => '', 'comment' => '操作人账号'])
            ->addColumn('app', 'string', ['limit' => 50, 'default' => '', 'comment' => '应用名'])
            ->addColumn('module', 'string', ['limit' => 50, 'default' => '', 'comment' => '模块分组'])
            ->addColumn('title', 'string', ['limit' => 100, 'default' => '', 'comment' => '操作节点名称'])
            ->addColumn('url', 'string', ['limit' => 255, 'default' => '', 'comment' => '请求地址'])
            ->addColumn('method', 'string', ['limit' => 10, 'default' => '', 'comment' => '请求方式'])
            ->addColumn('params', 'text', ['limit' => MysqlAdapter::TEXT_LONG, 'null' => true, 'default' => null, 'comment' => '请求参数JSON（敏感字段已脱敏）'])
            ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '操作IP'])
            ->addColumn('ua', 'string', ['limit' => 255, 'default' => '', 'comment' => 'User-Agent'])
            ->addColumn('code', 'integer', ['signed' => false, 'default' => 0, 'comment' => '响应业务码'])
            ->addColumn('msg', 'string', ['limit' => 255, 'default' => '', 'comment' => '响应提示'])
            ->addColumn('duration', 'integer', ['signed' => false, 'default' => 0, 'comment' => '耗时（毫秒）'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['create_time'], ['name' => 'idx_log_create_time'])
            ->addIndex(['admin_id'], ['name' => 'idx_log_admin_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('log')->drop()->save();
    }
}
