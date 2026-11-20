<?php
/**
 * 微信小程序服务端接口（与 ../api 的 cls_wechat 同一个小程序）：access_token、桌码（小程序码）
 * access_token 用 stable_token 接口获取（不会让 api 那边已拿到的 token 失效），缓存在系统临时目录，到过期前 5 分钟
 * 缓存文件和 api 分开：两个站点运行用户可能不同，共用一个 0600 文件会读不到
 * appid 在 config.php，secret 在服务器的 config.local.php（与 api 相同）
 * 2026-11-20
 */
class cls_wechat
{
    private object $cfg;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->wechat;
    }

    /**
     * 小程序 secret 配好了才能调服务端接口
     */
    public function enabled(): bool
    {
        return !empty($this->cfg->appid) && !empty($this->cfg->secret);
    }

    /**
     * @return string|null 获取失败返回 null（原因写日志）
     */
    public function accessToken(): ?string
    {
        $file = $this->tokenFile();
        $cache = is_readable($file) ? json_decode((string)file_get_contents($file),true) : null;
        if(is_array($cache) && ($cache['expires_at'] ?? 0) > time()){
            return $cache['token'];
        }
        $res = json_decode((string)$this->post('https://api.weixin.qq.com/cgi-bin/stable_token',[
            'grant_type'=>'client_credential',
            'appid'=>$this->cfg->appid,
            'secret'=>$this->cfg->secret,
        ]),true);
        if(empty($res['access_token'])){
            error_log('[wechat] 获取 access_token 失败: '.json_encode($res,JSON_UNESCAPED_UNICODE));
            return null;
        }
        @file_put_contents($file,json_encode(['token'=>$res['access_token'],'expires_at'=>time() + (int)$res['expires_in'] - 300]));
        @chmod($file,0600);
        return $res['access_token'];
    }

    /**
     * 小程序码（wxacode.getUnlimited，数量不限）：扫码打开 $page，页面 onLoad 的 options.scene 就是 $scene
     * check_path=false：页面还没发布也能生成（发布前扫码会提示页面不存在）
     * @param string $scene 最多 32 个可见字符
     * @param string $page 小程序页面路径，不带开头的 /
     * @return string|null PNG 图片内容；失败返回 null（原因写日志）
     */
    public function wxaCode(string $scene, string $page): ?string
    {
        for($try = 0; $try < 2; $try++){
            $token = $this->accessToken();
            if(!$token){
                return null;
            }
            $body = $this->post('https://api.weixin.qq.com/wxa/getwxacodeunlimit?access_token='.urlencode($token),[
                'scene'=>$scene,
                'page'=>$page,
                'check_path'=>false,
                'env_version'=>$this->cfg->env_version ?? 'release',
                'width'=>430,
            ]);
            if($body === null){
                return null;
            }
            //成功直接返回图片，失败返回 JSON
            if(!str_starts_with($body,'{')){
                return $body;
            }
            $err = json_decode($body,true);
            if(in_array((int)($err['errcode'] ?? 0),[40001,42001],true)){
                @unlink($this->tokenFile());
                continue;
            }
            error_log('[wechat] 生成小程序码失败: '.$body);
            return null;
        }
        return null;
    }

    /**
     * POST JSON
     * @return string|null 返回内容；网络错误返回 null
     */
    private function post(string $url, array $data): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>10,
        ]);
        $body = curl_exec($ch);
        if($body === false){
            error_log('[wechat] 请求失败: '.curl_error($ch));
            return null;
        }
        return (string)$body;
    }

    private function tokenFile(): string
    {
        return sys_get_temp_dir().'/qindian_shop_wx_access_token.json';
    }
}
