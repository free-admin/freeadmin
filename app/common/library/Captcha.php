<?php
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
    public static function create(int $length = 4, int $width = 130, int $height = 44): array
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
    public static function binaryOut(int $length = 4, int $width = 130, int $height = 44): string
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

        // 干扰点
        for ($i = 0; $i < 160; $i++) {
            $c = imagecolorallocate($img, random_int(160, 230), random_int(160, 230), random_int(160, 230));
            imagesetpixel($img, random_int(0, $width), random_int(0, $height), $c);
        }

        // 干扰线
        for ($i = 0; $i < 4; $i++) {
            $c = imagecolorallocate($img, random_int(150, 220), random_int(150, 220), random_int(150, 220));
            imageline($img, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $c);
        }

        // 字符（放大内置字体，逐字随机颜色与纵向偏移）
        $len     = strlen($code);
        $slot    = intdiv($width - 12, max(1, $len));
        $factor  = 4;
        $fontW   = imagefontwidth(5) * $factor;
        $fontH   = imagefontheight(5) * $factor;

        for ($i = 0; $i < $len; $i++) {
            $color = imagecolorallocate($img, random_int(20, 110), random_int(20, 110), random_int(20, 110));
            $x     = 6 + $i * $slot + random_int(0, max(1, $slot - $fontW));
            $y     = random_int(2, max(2, $height - $fontH - 2));
            $char  = imagecreatetruecolor(imagefontwidth(5), imagefontheight(5));
            $trans = imagecolortransparent($char, imagecolorallocate($char, 255, 255, 255));
            imagefilledrectangle($char, 0, 0, imagefontwidth(5), imagefontheight(5), $trans);
            imagestring($char, 5, 0, 0, $code[$i], $color);
            imagecopyresampled($img, $char, $x, $y, 0, 0, imagefontwidth(5) * $factor, imagefontheight(5) * $factor, imagefontwidth(5), imagefontheight(5));
            imagedestroy($char);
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
