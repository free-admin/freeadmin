<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：敏感词库 + 数据备份记录
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateSensitiveBackupTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('sensitive_word')) {
            $table = $this->table('sensitive_word', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '敏感词库',
            ]);
            $table
                ->addColumn('word', 'string', ['limit' => 100, 'comment' => '敏感词'])
                ->addColumn('replace_with', 'string', ['limit' => 50, 'default' => '***', 'comment' => '替换文本'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 1, 'comment' => '1=启用 0=停用'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
                ->addIndex(['word'], ['name' => 'uk_sensitive_word', 'unique' => true])
                ->create();
        }

        if (!$this->hasTable('backup')) {
            $table = $this->table('backup', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '数据备份记录',
            ]);
            $table
                ->addColumn('filename', 'string', ['limit' => 255, 'comment' => '备份文件名'])
                ->addColumn('size', 'integer', ['signed' => false, 'default' => 0, 'comment' => '文件大小（字节）'])
                ->addColumn('tables', 'integer', ['signed' => false, 'default' => 0, 'comment' => '表数量'])
                ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '操作人'])
                ->addColumn('remark', 'string', ['limit' => 255, 'default' => '', 'comment' => '备注'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addIndex(['filename'], ['name' => 'idx_backup_filename'])
                ->create();
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if ($this->hasTable('backup')) {
            $this->table('backup')->drop()->save();
        }
        if ($this->hasTable('sensitive_word')) {
            $this->table('sensitive_word')->drop()->save();
        }
    }
}