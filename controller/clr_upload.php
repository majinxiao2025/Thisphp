<?php
/**
 * 图片上传(商户后台)：POST /upload/image  字段 file，?dir=dish|shop
 * 和代理后台存同一个目录(config->upload)，菜品图、店铺图都顺便生成缩略图
 * 必须登录 + CSRF；按文件内容判断真实类型，只收 jpg/png/webp/gif(不收 svg)；文件名由服务器随机生成
 * 保存到 config->upload->dir/<目录>/<年月>/，返回完整访问地址
 * 2026-10-23
 */
class clr_upload extends controller
{
    //允许的子目录(白名单)
    private array $dirs = ['dish','shop'];
    //真实类型 => 扩展名
    private array $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];

    public function __construct()
    {
        parent::__construct();
    }

    public function image()
    {
        $this->user();
        $this->mustPost();
        $dir = is_string(get('dir')) && in_array(get('dir'),$this->dirs,true) ? get('dir') : 'shop';
        $file = $_FILES['file'] ?? null;
        if(!is_array($file) || !isset($file['error']) || is_array($file['error'])){
            $this->fail('请选择图片');
        }
        if($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE){
            $this->fail('图片超过服务器允许的大小，请压缩后再上传');
        }
        if($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
            $this->fail('上传失败，请重试');
        }
        $cfg = $this->config->upload;
        if($file['size'] <= 0 || $file['size'] > $cfg->max_bytes){
            $this->fail('图片不能超过 '.round($cfg->max_bytes/1024/1024).'MB');
        }
        //按文件内容判断类型，不信任文件名和浏览器给的类型
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = $this->types[$mime] ?? null;
        if(!$ext || @getimagesize($file['tmp_name']) === false){
            $this->fail('只支持 JPG、PNG、WebP、GIF 图片');
        }
        $sub = $dir.'/'.date('Ym');
        $abs = rtrim($cfg->dir,'/').'/'.$sub;
        if(!is_dir($abs) && !@mkdir($abs,0755,true)){
            error_log("clr_upload: 无法创建目录 $abs");
            $this->fail('服务器无法保存图片，请联系管理员');
        }
        $name = bin2hex(random_bytes(10)).'.'.$ext;
        if(!@move_uploaded_file($file['tmp_name'],"$abs/$name")){
            error_log("clr_upload: 无法写入 $abs/$name");
            $this->fail('服务器无法保存图片，请联系管理员');
        }
        @chmod("$abs/$name",0644);
        $url = rtrim($cfg->url,'/')."/$sub/$name";
        //菜品图和商户 logo 顺便生成小程序用的缩略图，保存表单时就不用再等；失败不影响上传
        if($dir === 'dish' || $dir === 'shop'){
            inClass('thumb')->forUrl($url);
        }
        $this->echo_json(['url'=>$url],'上传成功');
    }
}
