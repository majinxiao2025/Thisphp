<?php
/**
 * 缩略图：给上传目录里的图片生成 240x240 居中裁剪的 JPEG，文件名为原图名加 _s（abc.jpg → abc_s.jpg）
 * 顾客端小程序的菜品图、商户 logo 用缩略图（qd_dish.thumb、qd_shop.logo_thumb），原图留着看大图
 * 只处理 config->upload 目录下的本站图片；外链图片返回空字符串，顾客端会退回用原图
 * 2026-10-24
 */
class cls_thumb
{
    //缩略图边长(像素)：小程序菜品图 160rpx、商户 logo 140rpx，三倍屏约 240px
    public const SIZE = 240;
    private const QUALITY = 75;
    //超过这个像素数的原图不处理，避免解码时内存不够
    private const MAX_PIXELS = 50000000;

    private string $dir;
    private string $url;
    private string $path;

    public function __construct()
    {
        $cfg = $GLOBALS['config']->upload;
        $this->dir = rtrim($cfg->dir,'/');
        $this->url = rtrim($cfg->url,'/');
        $this->path = rtrim((string)parse_url($cfg->url,PHP_URL_PATH),'/');
    }

    /**
     * 原图地址 => 缩略图地址，缩略图不存在时现场生成
     * 支持完整地址（https://.../uploads/dish/a.jpg）和站内路径（/external/static/uploads/dish/a.jpg）
     * @param string $url 原图地址
     * @return string 缩略图完整地址；不是本站上传的图片或生成失败时返回 ''
     */
    public function forUrl(string $url): string
    {
        $rel = null;
        foreach ([$this->url,$this->path] as $prefix){
            if($prefix !== '' && str_starts_with($url,$prefix.'/')){
                $rel = substr($url,strlen($prefix) + 1);
                break;
            }
        }
        //只接受上传目录下规规矩矩的文件名，防止 ../ 之类的路径穿越
        if($rel === null || str_contains($rel,'..') || !preg_match('#^[A-Za-z0-9_/-]+\.(jpe?g|png|webp|gif)$#i',$rel)){
            return '';
        }
        $src = "$this->dir/$rel";
        if(!is_file($src)){
            return '';
        }
        $thumbRel = preg_replace('/\.[A-Za-z]+$/','_s.jpg',$rel);
        $dst = "$this->dir/$thumbRel";
        if(!is_file($dst) && !$this->make($src,$dst)){
            return '';
        }
        return "$this->url/$thumbRel";
    }

    /**
     * 生成缩略图：按 EXIF 方向摆正，居中裁成正方形后缩放，透明背景填白
     * 先写临时文件再改名，生成到一半的文件不会被访问到
     * @param string $src 原图路径
     * @param string $dst 缩略图路径
     * @return bool
     */
    public function make(string $src, string $dst): bool
    {
        $info = @getimagesize($src);
        if(!$info || $info[0] * $info[1] > self::MAX_PIXELS){
            return false;
        }
        ini_set('memory_limit','512M');
        $img = match($info[2]){
            IMAGETYPE_JPEG=>@imagecreatefromjpeg($src),
            IMAGETYPE_PNG=>@imagecreatefrompng($src),
            IMAGETYPE_WEBP=>@imagecreatefromwebp($src),
            IMAGETYPE_GIF=>@imagecreatefromgif($src),
            default=>false,
        };
        if(!$img){
            error_log("cls_thumb: 无法读取 $src");
            return false;
        }
        //手机拍的照片方向写在 EXIF 里，不处理的话缩略图会是横的
        if($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')){
            $angle = [3=>180,6=>-90,8=>90][(int)(@exif_read_data($src)['Orientation'] ?? 1)] ?? 0;
            if($angle){
                $rotated = imagerotate($img,$angle,0);
                if($rotated){
                    $img = $rotated;
                }
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $side = min($w,$h);
        $out = imagecreatetruecolor(self::SIZE,self::SIZE);
        imagefill($out,0,0,imagecolorallocate($out,255,255,255));
        imagecopyresampled($out,$img,0,0,intdiv($w - $side,2),intdiv($h - $side,2),self::SIZE,self::SIZE,$side,$side);
        $tmp = $dst.'.tmp';
        $ok = imagejpeg($out,$tmp,self::QUALITY) && rename($tmp,$dst);
        if(!$ok){
            @unlink($tmp);
            error_log("cls_thumb: 无法写入 $dst");
            return false;
        }
        @chmod($dst,0644);
        return true;
    }
}
