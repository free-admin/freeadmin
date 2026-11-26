<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 敏感词服务（检测 / 替换 / 批量扫描）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use think\facade\Cache;
use think\facade\Db;

/**
 * 敏感词处理
 * 词库缓存 10 分钟，后台增删改或导入后调用 clearCache() 立即生效
 */
class SensitiveService
{
    /** 缓存键 */
    protected const CACHE_KEY = 'fa_sensitive_words';

    /** 不参与检测的字段（密码 / 令牌 / 文件等） */
    protected const SKIP_KEYS = [
        'password', 'old_password', 'new_password', 'confirm_password', 'pay_password',
        'secret', 'client_secret', 'access_token', 'refresh_token', 'token', 'csrf_token',
        '__token__', 'encrypt', 'captcha', 'file', 'files', 'upload', 'avatar', 'image',
    ];

    /**
     * 当前请求内的词库缓存：词 => 替换文本
     * @var array<string,string>|null
     */
    protected static ?array $map = null;

    /**
     * 当前处理模式：block=命中拒绝，replace=自动替换
     * @return string
     */
    public static function mode(): string
    {
        return (string) ConfigService::get('sensitive_mode', 'block') === 'replace' ? 'replace' : 'block';
    }

    /**
     * 已启用词库（按词长降序，长词优先替换）
     * @return array<string,string>
     */
    public static function words(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);
        } catch (\Throwable $e) {
            $cached = null;
        }
        if (is_array($cached)) {
            return self::$map = $cached;
        }

        $rows = [];
        try {
            $rows = Db::name('sensitive_word')
                ->where('status', '=', 1)
                ->field('word,replace_with')
                ->select()
                ->toArray();
        } catch (\Throwable $e) {
            // 词库不可用（未安装 / 表缺失）时按空词库处理，不阻断业务
        }

        $map = [];
        foreach ($rows as $row) {
            $word = trim((string) ($row['word'] ?? ''));
            if ($word !== '') {
                $map[$word] = (string) ($row['replace_with'] ?? '');
            }
        }
        uksort($map, static fn($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));

        if ($map !== []) {
            try {
                Cache::set(self::CACHE_KEY, $map, 600);
            } catch (\Throwable $e) {
                // 缓存不可用时仅本次请求内有效
            }
        }

        return self::$map = $map;
    }

    /**
     * 检测文本，返回命中的敏感词（未命中返回空串）
     * @param string $text
     * @return string
     */
    public static function check(string $text): string
    {
        if ($text === '') {
            return '';
        }
        foreach (self::words() as $word => $replace) {
            if (mb_stripos($text, (string) $word) !== false) {
                return (string) $word;
            }
        }
        return '';
    }

    /**
     * 替换文本中的全部敏感词
     * @param string      $text
     * @param string|null $replace 全局默认替换文本（空则读配置，再空则 ***）
     * @return string
     */
    public static function filter(string $text, ?string $replace = null): string
    {
        if ($text === '') {
            return '';
        }
        foreach (self::words() as $word => $own) {
            $to = trim((string) $own);
            if ($to === '') {
                $to = trim((string) ($replace ?? ConfigService::get('sensitive_replace', '***')));
            }
            if ($to === '') {
                $to = '***';
            }
            $text = str_ireplace((string) $word, $to, $text);
        }
        return $text;
    }

    /**
     * 按当前模式处理文本：block 命中即抛业务异常，replace 返回替换后的文本
     * @param string $text  待处理文本
     * @param string $label 字段名称（用于提示）
     * @return string
     */
    public static function audit(string $text, string $label = '内容'): string
    {
        if ($text === '') {
            return $text;
        }
        if (self::mode() === 'replace') {
            return self::filter($text);
        }
        $hit = self::check($text);
        if ($hit !== '') {
            throw new ApiException(422, $label . '包含敏感词「' . $hit . '」，请修改后重试');
        }
        return $text;
    }

    /**
     * 递归扫描数组中的字符串，返回首个命中词（字段黑名单跳过，最多 3 层）
     * @param array $data
     * @param int   $depth
     * @return string
     */
    public static function scanArray(array $data, int $depth = 0): string
    {
        if ($depth > 3) {
            return '';
        }
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SKIP_KEYS, true)) {
                continue;
            }
            if (is_array($value)) {
                $hit = self::scanArray($value, $depth + 1);
                if ($hit !== '') {
                    return $hit;
                }
            } elseif (is_string($value) && trim($value) !== '') {
                $hit = self::check($value);
                if ($hit !== '') {
                    return $hit;
                }
            }
        }
        return '';
    }

    /**
     * 递归替换数组中的字符串（字段黑名单跳过，最多 3 层）
     * @param array $data
     * @param int   $depth
     * @return array
     */
    public static function filterArray(array $data, int $depth = 0): array
    {
        if ($depth > 3) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SKIP_KEYS, true)) {
                continue;
            }
            if (is_array($value)) {
                $data[$key] = self::filterArray($value, $depth + 1);
            } elseif (is_string($value) && trim($value) !== '') {
                $data[$key] = self::filter($value);
            }
        }
        return $data;
    }

    /**
     * 清空词库缓存（后台增删改 / 导入后调用）
     * @return void
     */
    public static function clearCache(): void
    {
        self::$map = null;
        try {
            Cache::delete(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // 忽略缓存异常
        }
    }
}