<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：fa_upload 上传记录表
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreateUploadTable extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('upload')) {
            return;
        }

        $table = $this->table('upload', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_general_ci',
            'signed'    => false,
            'comment'   => '上传记录表',
        ]);

        $table
            ->addColumn('admin_id', 'integer', ['signed' => false, 'default' => 0, 'comment' => '上传人ID'])
            ->addColumn('app', 'string', ['limit' => 50, 'default' => '', 'comment' => '所属应用'])
            ->addColumn('module', 'string', ['limit' => 50, 'default' => '', 'comment' => '业务模块'])
            ->addColumn('origin_name', 'string', ['limit' => 255, 'default' => '', 'comment' => '原始文件名'])
            ->addColumn('save_name', 'string', ['limit' => 255, 'default' => '', 'comment' => '存储文件名'])
            ->addColumn('path', 'string', ['limit' => 255, 'default' => '', 'comment' => '相对路径'])
            ->addColumn('url', 'string', ['limit' => 500, 'default' => '', 'comment' => '访问地址'])
            ->addColumn('ext', 'string', ['limit' => 20, 'default' => '', 'comment' => '扩展名'])
            ->addColumn('size', 'integer', ['signed' => false, 'default' => 0, 'comment' => '文件大小（字节）'])
            ->addColumn('mime', 'string', ['limit' => 100, 'default' => '', 'comment' => 'MIME 类型'])
            ->addColumn('md5', 'string', ['limit' => 32, 'default' => '', 'comment' => '文件MD5'])
            ->addColumn('storage', 'string', ['limit' => 20, 'default' => 'local', 'comment' => '存储方式：local / oss'])
            ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
            ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
            ->addIndex(['admin_id'], ['name' => 'idx_upload_admin_id'])
            ->addIndex(['md5'], ['name' => 'idx_upload_md5'])
            ->create();
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        $this->table('upload')->drop()->save();
    }
}
