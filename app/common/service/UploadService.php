<?php
// +----------------------------------------------------------------------
// | FreeAdmin 文件上传服务（本地存储，三重校验）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Upload;
use think\facade\Config;
use think\file\UploadedFile;

/**
 * 上传服务
 * 校验顺序：1) 后缀白名单/黑名单 2) 文件大小 3) MIME（fileinfo）4) 图片二次校验 getimagesize
 * 落盘路径：public/storage/uploads/{app}/{module}/{Ymd}/{md5.rand.ext}
 * 删除时做 realpath 目录穿越校验，确保目标在 storage 根目录内
 */
class UploadService
{
    /**
     * 保存单个上传文件
     * @param UploadedFile $file
     * @param string       $app    所属应用
     * @param string       $module 模块标识
     * @param string       $type   image / file
     * @return array{url:string,path:string,name:string,id:int,size:int,ext:string}
     */
    public static function save(UploadedFile $file, string $app = 'admin', string $module = 'default', string $type = 'image'): array
    {
        $app    = self::safeSeg($app);
        $module = self::safeSeg($module);
        $type   = $type === 'file' ? 'file' : 'image';

        // 1) 扩展名校验
        $ext = strtolower((string) $file->extension());
        self::checkExt($ext, $type);

        // 2) 大小校验（move 之后临时文件已被移走，getSize/getOriginalName 必须在落盘前取好）
        $size       = (int) $file->getSize();
        // 原始文件名仅用于展示与入库，先去掉路径部分，避免 ../ 随记录落库
        $originName = mb_substr(basename(str_replace('\\', '/', (string) $file->getOriginalName())), 0, 255);
        self::checkSize($size);

        // 3) MIME 校验（fileinfo 实测类型，不信任客户端上报）
        $mime = (string) $file->getOriginalMime();
        self::checkMime($mime, $ext, $type);

        // 4) 图片二次校验
        if ($type === 'image') {
            self::checkImage($file->getPathname());
        }

        // 5) 生成落盘路径与文件名（绝不使用原始文件名）
        $md5      = (string) $file->hash('md5');
        $saveName = $md5 . '.' . fa_str_random(6) . '.' . $ext;
        $relative = trim($app . '/' . $module . '/' . date('Ymd'), '/');
        $absDir   = self::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            throw new ApiException(500, '上传目录创建失败：' . $relative);
        }
        $absPath = $absDir . DIRECTORY_SEPARATOR . $saveName;
        $file->move($absDir, $saveName);
        if (!is_file($absPath)) {
            throw new ApiException(500, '文件保存失败');
        }

        // 6) 记录入库
        $url  = rtrim((string) Config::get('freeadmin.upload.url_prefix', '/storage/uploads'), '/')
            . '/' . $relative . '/' . $saveName;
        $path = $relative . '/' . $saveName;
        $admin = fa_admin();

        $row = Upload::create([
            'admin_id'    => (int) ($admin['id'] ?? 0),
            'app'         => $app,
            'module'      => $module,
            'origin_name' => $originName,
            'save_name'   => $saveName,
            'path'        => $path,
            'url'         => $url,
            'ext'         => $ext,
            'size'        => $size,
            'mime'        => mb_substr($mime, 0, 100),
            'md5'         => $md5,
            'storage'     => 'local',
            'create_time' => time(),
        ]);

        return [
            'id'   => (int) $row['id'],
            'url'  => $url,
            'path' => $path,
            'name' => $originName,
            'size' => $size,
            'ext'  => $ext,
        ];
    }

    /**
     * 删除上传（记录 + 物理文件）
     * @param int    $id
     * @param string $path 也可直接按相对路径删除（清理未入库的临时上传）
     * @param bool   $checkOwner 是否校验归属
     * @return bool
     */
    public static function remove(int $id, string $path = '', bool $checkOwner = true): bool
    {
        $admin = fa_admin();
        if ($id > 0) {
            $row = Upload::find($id);
            if ($row === null) {
                throw new ApiException(1, '上传记录不存在');
            }
            if ($checkOwner && (int) ($admin['is_super'] ?? 0) !== 1 && (int) $row['admin_id'] !== (int) ($admin['id'] ?? 0)) {
                throw new ApiException(403, '无权删除该文件');
            }
            $path = (string) $row['path'];
            $row->delete();
        }

        if ($path === '') {
            return true;
        }
        $target = self::realPath($path);
        if ($target !== '' && is_file($target)) {
            @unlink($target);
        }
        return true;
    }

    /**
     * 相对路径 → 绝对路径（含目录穿越校验）
     * @param string $path
     * @return string 空串表示路径非法或文件不存在
     */
    public static function realPath(string $path): string
    {
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        // 去掉访问前缀，得到相对 public 的路径
        $prefix = trim((string) Config::get('freeadmin.upload.url_prefix', '/storage/uploads'), '/');
        if ($prefix !== '' && str_starts_with($clean, $prefix . '/')) {
            $clean = substr($clean, strlen($prefix) + 1);
        }
        $clean = str_replace('/', DIRECTORY_SEPARATOR, $clean);

        $root = self::storageRoot();
        $full = $root . DIRECTORY_SEPARATOR . $clean;
        $real = realpath($full);
        if ($real === false) {
            return '';
        }
        // 目标必须位于 storage 根目录内，防止目录穿越
        if (!str_starts_with(str_replace('\\', '/', $real), str_replace('\\', '/', $root))) {
            throw new ApiException(1, '非法文件路径');
        }
        return $real;
    }

    /**
     * 存储根目录（public/storage/uploads）
     * @return string
     */
    public static function storageRoot(): string
    {
        $savePath = trim((string) Config::get('freeadmin.upload.save_path', 'storage/uploads'), '/');
        return root_path('public') . str_replace('/', DIRECTORY_SEPARATOR, $savePath);
    }

    /**
     * 扩展名校验
     * @param string $ext
     * @param string $type
     * @return void
     */
    protected static function checkExt(string $ext, string $type): void
    {
        $forbid = array_map('strtolower', (array) Config::get('freeadmin.upload.forbid_ext', []));
        if ($ext === '' || in_array($ext, $forbid, true)) {
            throw new ApiException(1, '不允许上传的文件类型：' . ($ext ?: '未知'));
        }
        $allow = self::allowExt($type);
        if (!in_array($ext, $allow, true)) {
            throw new ApiException(1, '当前类型仅允许上传：' . implode(',', $allow));
        }
    }

    /**
     * 允许的后缀（数据库配置 upload_allow_ext 优先于文件配置）
     * @param string $type
     * @return array<int,string>
     */
    public static function allowExt(string $type): array
    {
        if ($type === 'image') {
            return array_map('strtolower', (array) Config::get('freeadmin.upload.image_ext', []));
        }
        $config = (array) Config::get('freeadmin.upload.file_ext', []);
        $extra  = (string) ConfigService::get('upload_allow_ext', '');
        if ($extra !== '') {
            foreach (explode(',', $extra) as $item) {
                $item = strtolower(trim($item, '.'));
                if ($item !== '' && !in_array($item, $config, true)) {
                    $config[] = $item;
                }
            }
        }
        // 文件类型同时允许全部图片后缀
        return array_values(array_unique(array_merge($config, self::allowExt('image'))));
    }

    /**
     * 大小校验（数据库配置 upload_max_size 单位 KB 优先）
     * @param int $size
     * @return void
     */
    protected static function checkSize(int $size): void
    {
        $maxKb  = (int) ConfigService::get('upload_max_size', 0);
        $max    = $maxKb > 0 ? $maxKb * 1024 : (int) Config::get('freeadmin.upload.max_size', 10485760);
        if ($size > $max) {
            throw new ApiException(1, '文件大小不能超过 ' . round($max / 1024 / 1024, 2) . 'MB');
        }
    }

    /**
     * MIME 校验
     * @param string $mime
     * @param string $ext
     * @param string $type
     * @return void
     */
    protected static function checkMime(string $mime, string $ext, string $type): void
    {
        if ($mime === '' || !str_starts_with($mime, 'application/') && !str_starts_with($mime, 'image/') && !str_starts_with($mime, 'text/') && !str_starts_with($mime, 'audio/') && !str_starts_with($mime, 'video/') && !str_starts_with($mime, 'multipart/')) {
            throw new ApiException(1, '文件实际类型不合法');
        }
        if ($type === 'image') {
            $allow = (array) Config::get('freeadmin.upload.image_mime', []);
            if (!in_array($mime, $allow, true)) {
                throw new ApiException(1, '图片 MIME 类型不匹配：' . $mime);
            }
            // MIME 与后缀需一致（防止改名绕过）
            $map = [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png'  => ['png'],
                'image/gif'  => ['gif'],
                'image/webp' => ['webp'],
                'image/bmp'  => ['bmp'],
            ];
            $expect = $map[$mime] ?? [];
            if ($expect !== [] && !in_array($ext, $expect, true)) {
                throw new ApiException(1, '图片后缀与实际类型不一致');
            }
        }
    }

    /**
     * 图片二次校验（getimagesize，ico 除外）
     * @param string $tmpPath
     * @return void
     */
    protected static function checkImage(string $tmpPath): void
    {
        $info = @getimagesize($tmpPath);
        if ($info === false) {
            throw new ApiException(1, '图片内容校验失败，可能不是真实图片');
        }
    }

    /**
     * 路径片段安全化（上传三重校验之三：目录穿越）
     * app / module 均来自请求参数，出现路径分隔符或 .. 直接拒绝，不做默默改写
     * @param string $seg
     * @return string
     */
    protected static function safeSeg(string $seg): string
    {
        $seg = strtolower(trim($seg));
        if ($seg === '' || $seg === 'default') {
            return 'default';
        }
        if (str_contains($seg, '/') || str_contains($seg, '\\') || str_contains($seg, '..') || str_contains($seg, "\0")) {
            throw new ApiException(1, '上传目录参数非法（疑似目录穿越）');
        }
        $clean = preg_replace('/[^a-z0-9_\-]/', '', $seg) ?? '';
        if ($clean === '' || str_contains($clean, '.')) {
            throw new ApiException(1, '上传目录参数非法');
        }
        return $clean;
    }
}
