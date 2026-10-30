<?php
/**
 * 顾客头像：小程序「头像昵称填写」选的图片上传后，居中裁成 200x200 的 JPEG 保存
 * 和总后台、商户后台共用一个图片目录（config->upload，访问地址 https://super.qindian.link/external/static/uploads/），放在 avatar/年月/ 下
 * 换头像时删掉旧文件，只删 avatar/ 下本站的文件
 * 2026-10-30
 */
class cls_avatar
{
    //头像边长(像素)：小程序显示 120rpx，三倍屏约 180px
    private const SIZE = 200;
    private const QUALITY = 80;
    //超过这个像素数的原图不处理，避免解码时内存不够
    private const MAX_PIXELS = 50000000;
    private const SUB_DIR = 'avatar';

    private string $dir;
    private string $url;

    public function __construct()
    {
        $cfg = $GLOBALS['config']->upload;
        $this->dir = rtrim($cfg->dir,'/');
        $this->url = rtrim($cfg->url,'/');
    }

    /**
     * 把上传的图片裁剪缩放后保存
     * @param string $src 上传的临时文件
     * @return string|null 头像地址；不是图片或保存失败返回 null
     */
    public function save(string $src): ?string
    {
        $info = @getimagesize($src);
        if(!$info || $info[0] * $info[1] > self::MAX_PIXELS){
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
        //手机拍的照片方向写在 EXIF 里，不处理的话头像会是横的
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

        $sub = self::SUB_DIR.'/'.date('Ym');
        $abs = "$this->dir/$sub";
        if(!is_dir($abs) && !@mkdir($abs,0755,true)){
            error_log("cls_avatar: 无法创建目录 $abs");
            return null;
        }
        $name = bin2hex(random_bytes(10)).'.jpg';
        $tmp = "$abs/$name.tmp";
        if(!imagejpeg($out,$tmp,self::QUALITY) || !rename($tmp,"$abs/$name")){
            @unlink($tmp);
            error_log("cls_avatar: 无法写入 $abs/$name");
            return null;
        }
        @chmod("$abs/$name",0644);
        return "$this->url/$sub/$name";
    }

    /**
     * 删除旧头像文件；不是本站 avatar/ 下的地址不处理
     * @param string $url
     */
    public function delete(string $url): void
    {
        $prefix = "$this->url/".self::SUB_DIR.'/';
        if(!str_starts_with($url,$prefix)){
            return;
        }
        $rel = substr($url,strlen($prefix));
        if(preg_match('#^\d{6}/[0-9a-f]{20}\.jpg$#',$rel)){
            @unlink("$this->dir/".self::SUB_DIR."/$rel");
        }
    }
}
