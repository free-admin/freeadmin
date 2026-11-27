<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 业务异常
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\exception;

use Exception;
use think\exception\HttpException;

/**
 * 业务异常
 * 用法：throw new ApiException(403, '无操作权限');
 * code 为业务码，同时会作为 HTTP 状态返回（4xx/5xx 时）
 */
class ApiException extends HttpException
{
    /** 业务码 */
    protected int $businessCode;

    /** 附带数据 */
    protected mixed $payload;

    /**
     * @param int    $code    业务码（0 成功；1 业务失败；401/403/422/429/500）
     * @param string $message 提示信息
     * @param mixed  $payload 附加数据
     */
    public function __construct(int $code = 1, string $message = '', mixed $payload = [])
    {
        $this->businessCode = $code;
        $this->payload      = $payload;

        // HTTP 状态映射：业务错误统一 200，鉴权类错误使用标准状态码
        $httpStatus = match (true) {
            $code === 401 => 401,
            $code === 403 => 403,
            $code === 429 => 429,
            $code === 500 => 500,
            default       => 200,
        };

        // 附加数据保存在本类属性中（父类第 4 参为响应头）
        parent::__construct($httpStatus, $message === '' ? '操作失败' : $message, new Exception($message, $code), []);
    }

    /**
     * 取业务码
     */
    public function getBusinessCode(): int
    {
        return $this->businessCode;
    }

    /**
     * 取附加数据
     */
    public function getPayload(): mixed
    {
        return $this->payload;
    }
}
