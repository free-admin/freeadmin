<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 图形验证码（原生 GD 实现，不依赖任何第三方扩展包）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library;

use think\facade\Session;

/**
 * 图形验证码
 * 用法：Captcha::create() 返回 ['code' => 明文, 'image' => 'data:image/png;base64,...']
 * 明文同时写入 Session（键 captcha），校验由 AdminService::checkCaptcha 完成
 */
class Captcha
{
    /** 验证码字符集（去掉容易混淆的 0/O/1/l/I） */
    protected const CHARS = 'abcdefghijkmnpqrstuvwxyz23456789';

    /** 写入会话的键名 */
    protected const SESSION_KEY = 'captcha';

    /**
     * 生成验证码
     * @param int $length 字符数
     * @param int $width  画布宽
     * @param int $height 画布高
     * @return array{code:string,image:string}
     */
    public static function create(int $length = 4, int $width = 108, int $height = 44): array
    {
        $code   = self::randomCode($length);
        $img    = self::draw($code, $width, $height);
        $base64 = base64_encode(self::binary($img));
        imagedestroy($img);

        Session::set(self::SESSION_KEY, $code);
        Session::set('captcha_time', time());

        return ['code' => $code, 'image' => 'data:image/png;base64,' . $base64];
    }

    /**
     * 直接输出 PNG 图片流（用于 img src 指向接口地址）
     * @param int $length
     * @param int $width
     * @param int $height
     * @return string PNG 二进制内容
     */
    public static function binaryOut(int $length = 4, int $width = 108, int $height = 44): string
    {
        $code = self::randomCode($length);
        $img  = self::draw($code, $width, $height);
        $data = self::binary($img);
        imagedestroy($img);

        Session::set(self::SESSION_KEY, $code);
        Session::set('captcha_time', time());

        return $data;
    }

    /**
     * 读取并销毁会话中的验证码
     * @return string
     */
    public static function take(): string
    {
        $code = (string) Session::get(self::SESSION_KEY, '');
        Session::delete(self::SESSION_KEY);
        return $code;
    }

    /**
     * 随机字符
     * @param int $length
     * @return string
     */
    protected static function randomCode(int $length): string
    {
        $max  = strlen(self::CHARS) - 1;
        $code = '';
        for ($i = 0; $i < max(3, min(6, $length)); $i++) {
            $code .= self::CHARS[random_int(0, $max)];
        }
        return $code;
    }

    /**
     * 绘制验证码
     * 使用内置位图字体，避免依赖系统中文字体文件
     * @param string $code
     * @param int    $width
     * @param int    $height
     * @return \GdImage
     */
    protected static function draw(string $code, int $width, int $height)
    {
        $img = imagecreatetruecolor($width, $height);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        // 背景（浅色随机）
        $bg = imagecolorallocate($img, random_int(235, 255), random_int(235, 255), random_int(235, 255));
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);

        // 干扰点（浅色，避免噪点盖过字符）
        for ($i = 0; $i < 70; $i++) {
            $c = imagecolorallocate($img, random_int(190, 235), random_int(190, 235), random_int(190, 235));
            imagesetpixel($img, random_int(0, $width - 1), random_int(0, $height - 1), $c);
        }

        // 干扰线（少量、浅色）
        for ($i = 0; $i < 2; $i++) {
            $c = imagecolorallocate($img, random_int(180, 225), random_int(180, 225), random_int(180, 225));
            imageline($img, random_int(0, $width - 1), random_int(0, $height - 1), random_int(0, $width - 1), random_int(0, $height - 1), $c);
        }

        // 字符：内置 5 号字体（9x15）放大 2 倍到 18x30，完整落在画布内
        // 注意缩放倍数必须让 fontH < height、fontW < slot，否则字符会被裁切或重叠
        $len    = strlen($code);
        $scale  = 2;
        $sw     = imagefontwidth(5);            // 9
        $sh     = imagefontheight(5);           // 15
        $fontW  = $sw * $scale;                 // 18
        $fontH  = $sh * $scale;                 // 30
        $slot   = intdiv($width - 8, max(1, $len));
        $startX = max(2, intdiv($width - $slot * $len, 2));
        $baseY  = intdiv($height - $fontH, 2);

        for ($i = 0; $i < $len; $i++) {
            $color = imagecolorallocate($img, random_int(20, 100), random_int(20, 100), random_int(20, 100));
            $x     = $startX + $i * $slot + random_int(0, max(1, $slot - $fontW - 1));
            $y     = max(0, min($height - $fontH, $baseY + random_int(-2, 2)));

            // 先在 9x15 小位图上绘制字符（白底），再逐像素放大：
            // truecolor 下 imagecolortransparent 不生效，用 imagecopyresampled 会发虚甚至空心
            $small = imagecreatetruecolor($sw, $sh);
            $white = imagecolorallocate($small, 255, 255, 255);
            imagefilledrectangle($small, 0, 0, $sw - 1, $sh - 1, $white);
            imagestring($small, 5, 0, 0, $code[$i], $color);

            for ($sy = 0; $sy < $sh; $sy++) {
                for ($sx = 0; $sx < $sw; $sx++) {
                    if ((imagecolorat($small, $sx, $sy) & 0xFFFFFF) === 0xFFFFFF) {
                        continue;
                    }
                    imagefilledrectangle(
                        $img,
                        $x + $sx * $scale,
                        $y + $sy * $scale,
                        $x + $sx * $scale + $scale - 1,
                        $y + $sy * $scale + $scale - 1,
                        $color
                    );
                }
            }
            imagedestroy($small);
        }

        return $img;
    }

    /**
     * 画布转 PNG 二进制
     * @param \GdImage $img
     * @return string
     */
    protected static function binary($img): string
    {
        ob_start();
        imagepng($img, null, 6);
        return (string) ob_get_clean();
    }
}
