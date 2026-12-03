<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 迁移：菜单与权限节点增加插件来源标记
// | 用途：插件安装时写入的菜单/节点带 plugin_code，升级与卸载时精确清理
// +----------------------------------------------------------------------

use think\migration\Migrator;

class AddPluginCodeToMenuNode extends Migrator
{
    /**
     * 增加列
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('menu')) {
            $table = $this->table('menu');
            if (!$table->hasColumn('plugin_code')) {
                $table
                    ->addColumn('plugin_code', 'string', ['limit' => 64, 'default' => '', 'after' => 'status', 'comment' => '插件来源标识'])
                    ->addIndex(['plugin_code'], ['name' => 'idx_menu_plugin_code'])
                    ->update();
            }
        }

        if ($this->hasTable('auth_node')) {
            $table = $this->table('auth_node');
            if (!$table->hasColumn('plugin_code')) {
                $table
                    ->addColumn('plugin_code', 'string', ['limit' => 64, 'default' => '', 'after' => 'status', 'comment' => '插件来源标识'])
                    ->addIndex(['plugin_code'], ['name' => 'idx_auth_node_plugin_code'])
                    ->update();
            }
        }
    }

    /**
     * 回滚
     * @return void
     */
    public function down(): void
    {
        if ($this->hasTable('menu')) {
            $table = $this->table('menu');
            if ($table->hasColumn('plugin_code')) {
                $table->removeColumn('plugin_code')->update();
            }
        }

        if ($this->hasTable('auth_node')) {
            $table = $this->table('auth_node');
            if ($table->hasColumn('plugin_code')) {
                $table->removeColumn('plugin_code')->update();
            }
        }
    }
}
