<?php
/**
 * 顾客上传的照片（评价、申请退款、投诉）：最长边缩到 MAX_SIDE 以内的 JPEG
 * 和头像一样存在与总后台共用的图片目录（config->upload），放在 <种类>/年月/ 下
 * 2026-10-31
 */
class cls_photo
{
    //照片种类 => 中文名，也是子目录名
    public const KINDS = ['comment'=>'评价','refund'=>'退款','complaint'=>'投诉'];
    //每次（一条评价、一次退款申请、一条投诉）最多几张
    public const MAX_COUNT = 6;
    private const MAX_SIDE = 1280;
    private const QUALITY = 80;
    //超过这个像素数的原图不处理，避免解码时内存不够
    private const MAX_PIXELS = 50000000;

    private string $dir;
    private string $url;

    public function __construct()
    {
        $cfg = $GLOBALS['config']->upload;
        $this->dir = rtrim($cfg->dir,'/');
        $this->url = rtrim($cfg->url,'/');
    }

    /**
     * 把上传的图片缩放后保存
     * @param string $src 上传的临时文件
     * @param string $kind KINDS 里的种类
     * @return string|null 图片地址；不是图片或保存失败返回 null
     */
    public function save(string $src, string $kind): ?string
    {
        $info = @getimagesize($src);
        if(!isset(self::KINDS[$kind]) || !$info || $info[0] * $info[1] > self::MAX_PIXELS){
            return null;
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
            return null;
        }
        //手机拍的照片方向写在 EXIF 里，不处理的话会是横的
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
        $scale = min(1,self::MAX_SIDE / max($w,$h));
        $nw = max(1,(int)round($w * $scale));
        $nh = max(1,(int)round($h * $scale));
        $out = imagecreatetruecolor($nw,$nh);
        imagefill($out,0,0,imagecolorallocate($out,255,255,255));
        imagecopyresampled($out,$img,0,0,0,0,$nw,$nh,$w,$h);

        $sub = $kind.'/'.date('Ym');
        $abs = "$this->dir/$sub";
        if(!is_dir($abs) && !@mkdir($abs,0755,true)){
            error_log("cls_photo: 无法创建目录 $abs");
            return null;
        }
        $name = bin2hex(random_bytes(10)).'.jpg';
        $tmp = "$abs/$name.tmp";
        if(!imagejpeg($out,$tmp,self::QUALITY) || !rename($tmp,"$abs/$name")){
            @unlink($tmp);
            error_log("cls_photo: 无法写入 $abs/$name");
            return null;
        }
        @chmod("$abs/$name",0644);
        return "$this->url/$sub/$name";
    }

    /**
     * 只留下本站上传的这种照片的地址，最多 MAX_COUNT 张，防止提交别人的地址或外链
     * @param mixed $urls 小程序提交的地址数组
     * @param string $kind KINDS 里的种类
     * @return string[]
     */
    public function filter(mixed $urls, string $kind): array
    {
        $prefix = "$this->url/$kind/";
        $ok = [];
        foreach (is_array($urls) ? $urls : [] as $url){
            if(is_string($url) && str_starts_with($url,$prefix) && preg_match('#^\d{6}/[0-9a-f]{20}\.jpg$#',substr($url,strlen($prefix)))){
                $ok[] = $url;
            }
        }
        return array_slice(array_values(array_unique($ok)),0,self::MAX_COUNT);
    }
}
