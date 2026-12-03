<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 应用基础服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app;

use think\Service;

/**
 * 应用基础服务
 * 职责：
 * 1) 启动时确保必要目录存在（runtime、public/storage/uploads）
 * 2) 统一注册 freeadmin:xxx 系统命令
 */
class AppService extends Service
{
    /**
     * 注册阶段：绑定命令
     * @return void
     */
    public function register(): void
    {
        $this->commands([
            \app\common\command\Install::class,
            \app\common\command\ScanNode::class,
            \app\common\command\MenuSync::class,
            \app\common\command\RegionImport::class,
            \app\common\command\CrontabRun::class,
        ]);
    }

    /**
     * 启动阶段：准备运行期目录 + 启动插件运行时
     * @return void
     */
    public function boot(): void
    {
        $this->ensureDirectory();
        // 插件运行时：加载启用插件、注册自动加载与事件订阅（无插件时零成本）
        \app\common\service\PluginRuntime::boot();
    }

    /**
     * 确保运行期目录存在，避免首次上传/日志写入失败
     * @return void
     */
    protected function ensureDirectory(): void
    {
        $dirs = [
            $this->app->getRuntimePath(),
            $this->app->getRootPath() . 'public' . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
            $this->app->getRootPath() . 'database' . DIRECTORY_SEPARATOR . 'migrations',
            $this->app->getRootPath() . 'plugins',
        ];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
    }
}
