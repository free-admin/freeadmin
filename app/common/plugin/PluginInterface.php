<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件入口接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\plugin;

/**
 * 插件入口类契约
 * 插件 plugin.json 的 entry 指向实现本接口的类（命名空间 FreeAdmin\Plugin\{PascalCode}\）。
 * 运行时在每次请求启动时实例化入口类并调用 register()，插件在此订阅事件。
 */
interface PluginInterface
{
    /**
     * 注册钩子（事件订阅）
     * @param PluginEventBus $bus 事件总线（自动绑定当前插件 code）
     * @return void
     */
    public function register(PluginEventBus $bus): void;
}
