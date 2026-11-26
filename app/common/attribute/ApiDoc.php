<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 接口文档注解（PHP8 Attribute）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\attribute;

use Attribute;

/**
 * API 接口说明注解
 * 标注在 api 应用控制器方法上，供 Doc::data 反射生成在线接口文档。
 *
 * 用法：
 *   #[ApiDoc(title: '登录获取令牌', param: 'client_id,client_secret', needToken: false, needEncrypt: false)]
 */
#[Attribute(Attribute::TARGET_METHOD)]
class ApiDoc
{
    /**
     * @param string $title       接口中文名
     * @param string $param       请求参数说明，格式：字段名:类型:是否必填:说明，多个用 | 分隔
     * @param string $return      返回说明
     * @param bool   $needToken   是否需要 Token
     * @param bool   $needEncrypt 是否需要加密/签名
     * @param string $group       分组名
     * @param string $method      请求方式（GET/POST/GET,POST），留空由路由注册表按动作名推断
     */
    public function __construct(
        public string $title = '',
        public string $param = '',
        public string $return = '',
        public bool $needToken = true,
        public bool $needEncrypt = false,
        public string $group = '默认分组',
        public string $method = '',
    ) {
    }
}
