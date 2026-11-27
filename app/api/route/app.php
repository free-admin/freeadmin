<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | api 应用路由定义（唯一入口：所有接口必须在此注册）
// | 对外地址：/api/v1/{controller}/{action}
// | 说明：think-multi-app 已把应用名 api 从 pathinfo 中剥离，
// |       因此此处注册的规则不含 api 前缀，形如 v1/auth/login
// |       接口清单与 app\api\support\ApiRoutes 保持单一数据源，文档页共用
// +----------------------------------------------------------------------

declare(strict_types=1);

use app\api\support\ApiRoutes;
use think\facade\Route;

// 未注册地址统一返回 JSON 404，避免输出 HTML 错误页干扰客户端解析
Route::miss(function () {
    return json(['code' => 404, 'msg' => '接口不存在', 'data' => []], 404);
});

foreach (ApiRoutes::all() as $endpoint) {
    Route::rule(
        ApiRoutes::rule($endpoint['name']),
        $endpoint['dispatch'],
        $endpoint['method']
    );
}
