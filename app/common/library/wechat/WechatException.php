<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信接口异常
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\wechat;

use RuntimeException;

/**
 * 微信接口异常
 * 携带微信返回的 errcode，便于业务层区分（如 40001 密钥错误、42001 token 过期）
 */
class WechatException extends RuntimeException
{
    /** 微信错误码 */
    protected int $wechatCode = 0;

    /**
     * @param string $message
     * @param int    $wechatCode
     */
    public function __construct(string $message, int $wechatCode = 0)
    {
        parent::__construct($message, $wechatCode);
        $this->wechatCode = $wechatCode;
    }

    /**
     * 由微信接口返回体构造异常
     * @param array $result
     * @return self
     */
    public static function fromApi(array $result): self
    {
        $code = (int) ($result['errcode'] ?? -1);
        $msg  = (string) ($result['errmsg'] ?? '未知错误');
        return new self('微信接口错误：' . $msg . '（' . $code . '）', $code);
    }

    /**
     * 微信错误码
     * @return int
     */
    public function getWechatCode(): int
    {
        return $this->wechatCode;
    }
}