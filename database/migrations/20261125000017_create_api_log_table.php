<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_api_log 接口日志表
// +----------------------------------------------------------------------

use Phinx\Db\Adapter\MysqlAdapter;
use think\migration\Migrator;

class CreateApiLogTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('api_log')) {
            return;
        }

        $table = $this->table('api_log', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'limit'     => MysqlAdapter::INT_BIG,
            'comment'   => 'API 接口日志表',
        ]);

        $table
            ->addColumn('client_id', 'string', ['limit' => 64, 'default' => '', 'comment' => '客户端标识'])
            ->addColumn('api', 'string', ['limit' => 255, 'default' => '', 'comment' => '接口地址'])
            ->addColumn('method', 'string', ['limit' => 10, 'default' => '', 'comment' => '请求方式'])
            ->addColumn('params', 'text', ['limit' => MysqlAdapter::TEXT_LONG, 'null' => true, 'default' => null, 'comment' => '请求参数JSON'])
            ->addColumn('ip', 'string', ['limit' => 64, 'default' => '', 'comment' => '来源IP'])
            ->addColumn('code', 'integer', ['signed' => false, 'default' => 0, 'comment' => '响应业务码'])
            ->addColumn('msg', 'string', ['limit' => 255, 'default' => '', 'comment' => '响应提示'])
            ->addColumn('is_encrypt', 'boolean', ['limit' => 1, 'default' => 0, 'signed' => false, 'comment' => '1=加密请求'])
            ->addColumn('duration', 'integer', ['signed' => false, 'default' => 0, 'comment' => '耗时（毫秒）'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['create_time'], ['name' => 'idx_api_log_create_time'])
            ->addIndex(['client_id'], ['name' => 'idx_api_log_client_id'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('api_log')->drop()->save();
    }
}
