<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 存储服务（本地 / OSS 驱动装配）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\service\storage\CosStorageDriver;
use app\common\service\storage\LocalStorageDriver;
use app\common\service\storage\OssStorageDriver;
use app\common\service\storage\QiniuStorageDriver;
use app\common\service\storage\StorageDriverInterface;

/**
 * 存储驱动工厂
 * 配置：系统设置 - 存储设置（storage_driver = local / oss / cos / qiniu）
 * 云存储配置不完整时自动回退本地存储，避免上传功能整体不可用
 */
class StorageService
{
    /** 驱动文案 */
    public const DRIVERS = [
        'local' => '本地存储',
        'oss'   => '阿里云 OSS',
        'cos'   => '腾讯云 COS',
        'qiniu' => '七牛云 Kodo',
    ];

    /**
     * 当前生效的驱动标识
     * @return string
     */
    public static function name(): string
    {
        $name = (string) ConfigService::get('storage_driver', 'local');
        if ($name !== 'local' && isset(self::DRIVERS[$name])) {
            return self::ready($name) ? $name : 'local';
        }
        return 'local';
    }

    /**
     * 当前驱动文案
     * @return string
     */
    public static function nameText(): string
    {
        return self::DRIVERS[self::name()] ?? '本地存储';
    }

    /**
     * OSS 配置是否完整
     * @return bool
     */
    public static function ossReady(): bool
    {
        return self::ready('oss');
    }

    /**
     * 指定云存储驱动配置是否完整
     * @param string $name
     * @return bool
     */
    public static function ready(string $name): bool
    {
        try {
            return match ($name) {
                'oss' => trim((string) ConfigService::get('oss_endpoint', '')) !== ''
                    && trim((string) ConfigService::get('oss_bucket', '')) !== ''
                    && trim((string) ConfigService::get('oss_access_key', '')) !== ''
                    && (string) ConfigService::getSecret('oss_secret') !== '',
                'cos' => trim((string) ConfigService::get('cos_bucket', '')) !== ''
                    && trim((string) ConfigService::get('cos_region', '')) !== ''
                    && trim((string) ConfigService::get('cos_secret_id', '')) !== ''
                    && (string) ConfigService::getSecret('cos_secret_key') !== '',
                'qiniu' => trim((string) ConfigService::get('qiniu_bucket', '')) !== ''
                    && trim((string) ConfigService::get('qiniu_access_key', '')) !== ''
                    && (string) ConfigService::getSecret('qiniu_secret_key') !== ''
                    && trim((string) ConfigService::get('qiniu_domain', '')) !== '',
                default => true,
            };
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 取驱动实例
     * @param string|null $name 指定驱动（删除历史文件时用记录中的 storage）
     * @return StorageDriverInterface
     */
    public static function driver(?string $name = null): StorageDriverInterface
    {
        return match ($name ?? self::name()) {
            'oss'   => new OssStorageDriver(),
            'cos'   => new CosStorageDriver(),
            'qiniu' => new QiniuStorageDriver(),
            default => new LocalStorageDriver(),
        };
    }
}