<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 插件事件总线（按插件绑定来源）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\plugin;

use app\common\service\PluginRuntime;

/**
 * 插件事件总线
 * 插件入口类通过本对象订阅事件，监听器自动标记所属插件，
 * 是否允许订阅由 PluginRuntime 按「核心事件白名单 + plugin.json hooks 声明」校验。
 */
class PluginEventBus
{
    /** 当前插件 code */
    protected string $pluginCode;

    /**
     * @param string $pluginCode
     */
    public function __construct(string $pluginCode)
    {
        $this->pluginCode = $pluginCode;
    }

    /**
     * 订阅事件
     * @param string   $event    事件名，如 admin.login.after
     * @param callable $listener 监听器
     * @return void
     */
    public function listen(string $event, callable $listener): void
    {
        PluginRuntime::listen($this->pluginCode, $event, $listener);
    }

    /**
     * 当前插件 code
     * @return string
     */
    public function pluginCode(): string
    {
        return $this->pluginCode;
    }
}
