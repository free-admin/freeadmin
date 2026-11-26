<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 公共容器绑定定义
// | 由 app/provider.php 引入（多应用模式下公共目录不可直接访问）
// +----------------------------------------------------------------------

declare(strict_types=1);

use app\common\exception\Handler;
use think\exception\Handle;

return [
    // 全局异常处理绑定到 FreeAdmin 自定义 Handler
    Handle::class => Handler::class,
];
