<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：插件体系（注册表 / 版本历史 / 迁移记录 / 授权缓存）
// | 契约：freeadmin_service/docs/plugin-spec.md
// +----------------------------------------------------------------------

use think\migration\Migrator;

class CreatePluginTables extends Migrator
{
    /**
     * 建表
     * @return void
     */
    public function up(): void
    {
        if (!$this->hasTable('plugin')) {
            $table = $this->table('plugin', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '插件注册表',
            ]);
            $table
                ->addColumn('code', 'string', ['limit' => 64, 'comment' => '插件唯一标识（小写字母开头）'])
                ->addColumn('name', 'string', ['limit' => 100, 'comment' => '插件名称'])
                ->addColumn('version', 'string', ['limit' => 32, 'comment' => '当前版本'])
                ->addColumn('description', 'string', ['limit' => 500, 'default' => '', 'comment' => '一句话描述'])
                ->addColumn('author', 'string', ['limit' => 500, 'default' => '', 'comment' => '作者信息 JSON {name,url}'])
                ->addColumn('license', 'string', ['limit' => 16, 'default' => 'free', 'comment' => 'free/commercial'])
                ->addColumn('price', 'string', ['limit' => 500, 'default' => '', 'comment' => '定价 JSON {type,amount,currency}'])
                ->addColumn('icon', 'string', ['limit' => 255, 'default' => '', 'comment' => '图标相对路径'])
                ->addColumn('entry', 'string', ['limit' => 255, 'default' => 'src/Plugin.php', 'comment' => '入口类相对路径'])
                ->addColumn('requires', 'string', ['limit' => 500, 'default' => '', 'comment' => '兼容要求 JSON {php,freeadmin_plugin}'])
                ->addColumn('dependencies', 'string', ['limit' => 500, 'default' => '', 'comment' => '依赖插件 JSON'])
                ->addColumn('conflicts', 'string', ['limit' => 500, 'default' => '', 'comment' => '冲突插件 JSON 数组'])
                ->addColumn('hooks', 'string', ['limit' => 1000, 'default' => '', 'comment' => '订阅事件 JSON 数组'])
                ->addColumn('menus', 'text', ['null' => true, 'comment' => '菜单定义 JSON'])
                ->addColumn('nodes', 'text', ['null' => true, 'comment' => '权限节点 JSON 数组'])
                ->addColumn('settings', 'text', ['null' => true, 'comment' => '设置项 schema JSON'])
                ->addColumn('settings_values', 'text', ['null' => true, 'comment' => '设置项已保存值 JSON'])
                ->addColumn('status', 'boolean', ['limit' => 1, 'default' => 0, 'comment' => '1=启用 0=停用'])
                ->addColumn('source', 'string', ['limit' => 16, 'default' => 'market', 'comment' => 'market/market 上传/local'])
                ->addColumn('package_sha256', 'string', ['limit' => 64, 'default' => '', 'comment' => '安装包 sha256'])
                ->addColumn('installed_at', 'integer', ['signed' => false, 'default' => 0, 'comment' => '安装时间'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
                ->addIndex(['code'], ['unique' => true, 'name' => 'uk_plugin_code'])
                ->addIndex(['status'], ['name' => 'idx_plugin_status'])
                ->create();
        }

        if (!$this->hasTable('plugin_version')) {
            $table = $this->table('plugin_version', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '插件版本历史',
            ]);
            $table
                ->addColumn('plugin_code', 'string', ['limit' => 64, 'comment' => '插件标识'])
                ->addColumn('version', 'string', ['limit' => 32, 'comment' => '版本号'])
                ->addColumn('changelog', 'text', ['null' => true, 'comment' => '更新说明 JSON 数组'])
                ->addColumn('package_sha256', 'string', ['limit' => 64, 'default' => '', 'comment' => '安装包 sha256'])
                ->addColumn('package_size', 'integer', ['signed' => false, 'default' => 0, 'comment' => '安装包大小'])
                ->addColumn('source', 'string', ['limit' => 16, 'default' => 'market', 'comment' => '来源'])
                ->addColumn('installed_at', 'integer', ['signed' => false, 'default' => 0, 'comment' => '安装时间'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
                ->addIndex(['plugin_code', 'version'], ['unique' => true, 'name' => 'uk_plugin_version'])
                ->addIndex(['plugin_code'], ['name' => 'idx_plugin_version_code'])
                ->create();
        }

        if (!$this->hasTable('plugin_migration')) {
            $table = $this->table('plugin_migration', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '插件迁移记录',
            ]);
            $table
                ->addColumn('plugin_code', 'string', ['limit' => 64, 'comment' => '插件标识'])
                ->addColumn('migration', 'string', ['limit' => 255, 'comment' => '迁移文件相对路径'])
                ->addColumn('batch', 'integer', ['signed' => false, 'default' => 1, 'comment' => '执行批次'])
                ->addColumn('executed_at', 'integer', ['signed' => false, 'default' => 0, 'comment' => '执行时间'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addIndex(['plugin_code', 'migration'], ['unique' => true, 'name' => 'uk_plugin_migration'])
                ->create();
        }

        if (!$this->hasTable('plugin_license')) {
            $table = $this->table('plugin_license', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_general_ci',
                'signed'    => false,
                'comment'   => '插件本地授权缓存',
            ]);
            $table
                ->addColumn('plugin_code', 'string', ['limit' => 64, 'comment' => '插件标识'])
                ->addColumn('license_key', 'string', ['limit' => 255, 'default' => '', 'comment' => '授权码'])
                ->addColumn('license_type', 'string', ['limit' => 16, 'default' => 'free', 'comment' => 'commercial/trial/free'])
                ->addColumn('site_id', 'string', ['limit' => 64, 'default' => '', 'comment' => '站点标识'])
                ->addColumn('cloud_user_id', 'string', ['limit' => 64, 'default' => '', 'comment' => '云账号 ID'])
                ->addColumn('expires_at', 'integer', ['signed' => false, 'default' => 0, 'comment' => '到期时间（0=永久）'])
                ->addColumn('status', 'string', ['limit' => 16, 'default' => 'active', 'comment' => 'active/expired/revoked'])
                ->addColumn('synced_at', 'integer', ['signed' => false, 'default' => 0, 'comment' => '最近同步时间'])
                ->addColumn('create_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '创建时间'])
                ->addColumn('update_time', 'integer', ['signed' => false, 'null' => true, 'default' => null, 'comment' => '更新时间'])
                ->addIndex(['plugin_code'], ['unique' => true, 'name' => 'uk_plugin_license_code'])
                ->addIndex(['status'], ['name' => 'idx_plugin_license_status'])
                ->create();
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        foreach (['plugin_license', 'plugin_migration', 'plugin_version', 'plugin'] as $name) {
            if ($this->hasTable($name)) {
                $this->table($name)->drop()->save();
            }
        }
    }
}
