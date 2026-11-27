<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | install 应用中间件
// | 系统安装阶段数据库、配置表、权限节点均不可用，
// | 因此这里刻意不注册 AdminAuth / Permission / FormToken / OperationLog，
// | 仅保留全局中间件（InstallCheck + SessionInit）。
// +----------------------------------------------------------------------

declare(strict_types=1);

return [];
