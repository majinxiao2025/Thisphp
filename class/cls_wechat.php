<?php
/**
 * 微信小程序服务端接口：access_token、获取手机号
 * access_token 用 stable_token 接口获取（不会让其他地方已拿到的 token 失效），缓存在系统临时目录，到过期前 5 分钟
 * php-fpm 和定时任务都以 daemon 运行，共用同一个缓存文件
 * 2026-10-31（access_token 部分从 cls_notice 移过来）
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
     * @return bool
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
        $cache = is_file($file) ? json_decode((string)file_get_contents($file),true) : null;
        if(is_array($cache) && ($cache['expires_at'] ?? 0) > time()){
            return $cache['token'];
        }
        $res = $this->post('https://api.weixin.qq.com/cgi-bin/stable_token',[
            'grant_type'=>'client_credential',
            'appid'=>$this->cfg->appid,
            'secret'=>$this->cfg->secret,
        ]);
        if(empty($res['access_token'])){
            error_log('[wechat] 获取 access_token 失败: '.json_encode($res,JSON_UNESCAPED_UNICODE));
            return null;
        }
        file_put_contents($file,json_encode(['token'=>$res['access_token'],'expires_at'=>time() + (int)$res['expires_in'] - 300]));
        @chmod($file,0600);
        return $res['access_token'];
    }

    /**
     * access_token 失效（接口返回 40001、42001）时调用，下次重新获取
     */
    public function dropToken(): void
    {
        @unlink($this->tokenFile());
    }

    /**
     * 用 getPhoneNumber 按钮给的 code 换用户绑定的手机号（微信收费能力，每次调用计费）
     * @param string $code
     * @return string|null 手机号（不带区号）；失败返回 null
     */
    public function phoneNumber(string $code): ?string
    {
        $token = $this->accessToken();
        if(!$token){
            return null;
        }
        $res = $this->post('https://api.weixin.qq.com/wxa/business/getuserphonenumber?access_token='.urlencode($token),['code'=>$code]);
        if(in_array((int)($res['errcode'] ?? 0),[40001,42001],true)){
            $this->dropToken();
        }
        $phone = $res['phone_info']['purePhoneNumber'] ?? null;
        if(!is_string($phone) || $phone === ''){
            error_log('[wechat] 获取手机号失败: '.json_encode($res,JSON_UNESCAPED_UNICODE));
            return null;
        }
        return $phone;
    }

    /**
     * POST JSON
     * @param string $url
     * @param array $data
     * @return array|null 返回的 JSON；网络错误返回 null
     */
    public function post(string $url, array $data): ?array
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
        $json = json_decode($body,true);
        return is_array($json) ? $json : null;
    }

    private function tokenFile(): string
    {
        return sys_get_temp_dir().'/qindian_wx_access_token.json';
    }
}
