<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 本地存储驱动
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\storage;

use app\common\exception\ApiException;
use app\common\service\UploadService;
use think\facade\Config;

/**
 * 本地存储：落盘到 public/storage/uploads，访问前缀 /storage/uploads
 */
class LocalStorageDriver implements StorageDriverInterface
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'local';
    }

    /**
     * @param string $relative
     * @return string
     */
    public function key(string $relative): string
    {
        return ltrim(str_replace('\\', '/', $relative), '/');
    }

    /**
     * @param string $localFile
     * @param string $key
     * @param string $mime
     * @return void
     */
    public function put(string $localFile, string $key, string $mime): void
    {
        $target = UploadService::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        $dir    = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new ApiException(500, '上传目录创建失败：' . $key);
        }

        if (@rename($localFile, $target)) {
            return;
        }
        // 跨分区时 rename 会失败，退化为复制
        if (!@copy($localFile, $target)) {
            throw new ApiException(500, '文件保存失败');
        }
        @unlink($localFile);
    }

    /**
     * @param string $key
     * @return void
     */
    public function delete(string $key): void
    {
        $target = UploadService::realPath($key);
        if ($target !== '' && is_file($target)) {
            @unlink($target);
        }
    }

    /**
     * @param string $key
     * @return string
     */
    public function url(string $key): string
    {
        return rtrim((string) Config::get('freeadmin.upload.url_prefix', '/storage/uploads'), '/') . '/' . $key;
    }
}