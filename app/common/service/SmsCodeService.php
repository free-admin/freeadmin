<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 短信验证码服务（发送 / 校验 / 频率限制）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use think\facade\Cache;

/**
 * 短信验证码服务
 * 说明：
 * 1) 验证码 6 位数字，缓存 5 分钟；同手机号 60 秒内不可重复发送
 * 2) 短信模板取自系统配置 sms_code_template（模板驱动必填），参数 code
 * 3) 日志驱动（调试）时调用方可将返回的 code 输出，便于联调
 */
class SmsCodeService
{
    /** 验证码有效期（秒） */
    public const EXPIRE = 300;

    /** 发送间隔（秒） */
    public const INTERVAL = 60;

    /**
     * 发送验证码
     * @param string $mobile
     * @return array{expire_in:int,code:string,interval:int}
     */
    public static function send(string $mobile): array
    {
        $lockKey = self::lockKey($mobile);
        if (Cache::get($lockKey, false)) {
            throw new ApiException(429, '验证码发送过于频繁，请 ' . self::INTERVAL . ' 秒后再试');
        }

        $code     = (string) random_int(100000, 999999);
        $template = trim((string) ConfigService::get('sms_code_template', ''));
        $content  = '您的验证码为 ' . $code . '，' . intdiv(self::EXPIRE, 60) . ' 分钟内有效，请勿泄露。';

        $result = SmsService::send($mobile, $content, $template, ['code' => $code]);
        if ((int) ($result['status'] ?? 0) !== 1) {
            throw new ApiException(500, '短信发送失败：' . (string) ($result['result'] ?? '未知错误'));
        }

        Cache::set(self::codeKey($mobile), $code, self::EXPIRE);
        Cache::set($lockKey, 1, self::INTERVAL);

        return ['expire_in' => self::EXPIRE, 'code' => $code, 'interval' => self::INTERVAL];
    }

    /**
     * 校验验证码（成功后立即失效）
     * @param string $mobile
     * @param string $code
     * @return bool
     */
    public static function verify(string $mobile, string $code): bool
    {
        $saved = (string) Cache::get(self::codeKey($mobile), '');
        if ($saved === '' || $code === '' || !hash_equals($saved, $code)) {
            return false;
        }
        Cache::delete(self::codeKey($mobile));
        return true;
    }

    /**
     * 清除验证码（业务回滚时使用）
     * @param string $mobile
     * @return void
     */
    public static function clear(string $mobile): void
    {
        Cache::delete(self::codeKey($mobile));
    }

    /**
     * 验证码缓存键
     * @param string $mobile
     * @return string
     */
    protected static function codeKey(string $mobile): string
    {
        return 'fa_sms_code_' . md5($mobile);
    }

    /**
     * 发送锁缓存键
     * @param string $mobile
     * @return string
     */
    protected static function lockKey(string $mobile): string
    {
        return 'fa_sms_code_lock_' . md5($mobile);
    }
}