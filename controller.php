<?php

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use JetBrains\PhpStorm\NoReturn;
use MaxMind\Db\Reader\InvalidDatabaseException;

/**
 * Copyright © 2017-2020 Braveten Technology Co., Ltd.
 * Engineer: Makin
 * Date: 2020/11/22
 * Time: 4:29 下午
 */

class controller extends core
{
    protected mixed $db;
    protected mixed $config;
    public function __construct()
    {
        $this->data= new stdClass();
        $this->config = $GLOBALS['config'];
        $this->db = inClass('postgresql');
        $this->db->owner = $this; //翻页超出范围时 cls_postgresql 借它调 not404()
    }
    /**
     * @param $array
     * @return string
     * 供前端使用的json格式
     */
    protected function bejson($array): string
    {
        return '('.json_encode($array).')';
    }
    /**
     * @param string $param 关键词等值
     * $this->db->limitNum 页面上显示数据的条数，根据该值显示最大页面数
     * @param int $pageNum 页面上显示的最大页码数量 偶数
     * @param int $pageMax 最大页码数/尾页数
     * @return string
     * 2021-04-10 17:40:58 维护更新
     * Update: 2021-11-05 18:49:31
     * update 2025-07-31 13:32:23
     */
    public function page(string $param = '' ,int $pageNum = 6, int $pageMax = 30): string
    {
        $echo = '';
        //已经查过总数且只有一页(或没有数据)时不输出分页 2026-10-22
        if(isset($GLOBALS['total'],$GLOBALS['limit']) && (int)$GLOBALS['limit'] > 0 && (int)$GLOBALS['total'] <= (int)$GLOBALS['limit']){
            return '';
        }
        $page = max(1,(int)get('page'));
        $zPage = !empty($GLOBALS['total'])?ceil($GLOBALS['total']/$GLOBALS['limit']):$pageMax;
        $zPage = min($zPage, $pageMax);
        if($page>$zPage)return '';
        //输出到 href 前转义，防止 XSS
        $url = htmlspecialchars($param?'?'.$param:(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/'),ENT_QUOTES);
        $endParam = $param?'&':'?';
        $end = floor($pageNum/2)?:1;

        $echo.= '<li><a ';
        if($page-1>0){
            $echo.='href="'.$url.'"';
        }
        $echo.='>首页</a></li><li><a';
        if($page-1>0){$echo.=' href="'.$url.($page-1>1?$endParam.'page='.$page-1:'').'"';}
        $echo.='>上一页</a></li>';
        for($i=1; $i<=($pageNum<$zPage?$pageNum:$zPage) ;$i++){
            if($page < $end){
                if($i == $page){
                    $echo.='<li class="active"><b>'.$page.'</b></li>';
                }
                else{
                    $n = $i>1?$endParam.'page='.$i:'';
                    $echo.='<li><a href="'.$url.$n.'">'.$i.'</a></li>';
                }
            }
            //当page >=3 时，执行下方代码
            else{
                $endPage = $page+$i-$end;
                if($i < $end){
                    $prepage = $page-($end-$i);
                    $n2 = $prepage>1?$endParam.'page='.$prepage:'';
                    $echo.='<li><a class="p" href="'.$url.$n2.'">'.$prepage.'</a></li>';
                }
                else if($i == $end){
                    $echo.='<li class="active x"><b>'.$page.'</b><li>';
                }
                else if($endPage <= $zPage){
                    $echo.='<li><a class="z" href="'.$url.$endParam.'page='.$endPage.'">'.$endPage.'</a></li>';
                }
            }
        }
        if(($page+1)<=$zPage){$echo.='<li><a href="'.$url.$endParam.'page='.($page+1).'">下一页</a></li>';}
        return $echo;
    }

    /**
     * 字符串加密
     * 转成数字形式
     * [可以解密]
     * @param $string
     * @param string $split
     * @return string
     * update 2025-09-19 21:09:55
     */
    protected function token($string, string $split = ''): string{
        $letter='0123456789+/=aAbBcCdDeEfFgGhHiIjJkKlLmMnNoOpPqQrRsStTuUvVwWxXyYzZ';
        $str=base64_encode($string);
        $arr=str_split($str);
        $letter=str_split($letter);
        $letter=array_flip($letter);
        $code='';
        foreach ($arr as $index){
            $code .= ($code?$split:'').sprintf('%02d',$letter[$index]);
        }
        return $code;
    }
    protected function deToken($code,$split = ''): string{
        $letter='0123456789+/=aAbBcCdDeEfFgGhHiIjJkKlLmMnNoOpPqQrRsStTuUvVwWxXyYzZ';
        $letter = str_split($letter);
        $arr = $split?explode($split,$code):str_split($code,2);
        $str='';
        foreach ($arr as $index){
            $str.=$letter[intval($index)];
        }
        return base64_decode($str);
    }

    /**
     * @param $string
     * @return string
     * 2025-09-19 21:11:57
     * 转成字母
     */
    protected function tokenPath($string): string
    {
        $letter = 'abcdefhikl';
        $split = str_split($letter);
        $split['/'] = 'm';
        $string = str_split($string);
        foreach ($string as $key=>$index){
            $string[$key] = $split[$index];
        }
        return implode($string);
    }
    /**
     * 给登录态 uid 签名，返回可以放进 cookie 的字符串
     * token()/deToken() 只是可逆编码，字母表就在源码里，不能防伪造；
     * 登录态必须用带服务器端密钥(config->authSecret)的 hash_hmac 签名
     * @param int|string $uid
     * @return string
     * 2026-10-22 整合自 btba_www
     */
    protected function signUid(int|string $uid): string
    {
        if(empty($this->config->authSecret)){
            exit('config authSecret is empty');
        }
        return $uid.'.'.hash_hmac('sha256',(string)$uid,$this->config->authSecret);
    }

    /**
     * 校验签名过的 uid，篡改/伪造过的一律当未登录处理
     * @param mixed $signed
     * @return int|null
     * 2026-10-22 整合自 btba_www
     */
    protected function verifyUid(mixed $signed): ?int
    {
        if(empty($this->config->authSecret) || !is_string($signed) || !str_contains($signed,'.')){
            return null;
        }
        [$uid,$sig] = explode('.',$signed,2);
        if(!preg_match('/^\d{1,20}$/',$uid)){
            return null;
        }
        $expected = hash_hmac('sha256',$uid,$this->config->authSecret);
        if(!hash_equals($expected,$sig)){
            return null;
        }
        return (int)$uid;
    }

    /**
     * 签发邮箱/短信验证码，并记下发给了谁，配合 checkMailCode() 使用
     * @param string $key 这个流程的 session key，不同流程(注册/找回密码)用不同的 key
     * @param string $target 发送目标(邮箱或手机号)
     * @return string 6 位数字验证码
     * 2026-10-22 整合自 btba_www / btba_m
     */
    protected function issueMailCode(string $key, string $target): string
    {
        if(session_status() !== PHP_SESSION_ACTIVE){
            session_start();
        }
        $code = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        $_SESSION[$key] = $code;
        $_SESSION[$key.'_time'] = time();
        $_SESSION[$key.'_target'] = strtolower(trim($target));
        $_SESSION[$key.'_fail'] = 0;
        return $code;
    }

    /**
     * 校验验证码：必须是发给这个目标的、10 分钟内有效、同一个验证码错 5 次作废、校验通过后作废
     * 不要直接用 $code == $_SESSION[...] 比较：没发过验证码时两边都是 null，会直接通过
     * @param string $key 同 issueMailCode()
     * @param string $target 用户这次提交的邮箱/手机号
     * @param mixed $code 用户提交的验证码
     * @param bool $consume 通过后是否作废；前端预检传 false，真正注册/重置时传 true
     * @return bool
     * 2026-10-22 整合自 btba_www / btba_m
     */
    protected function checkMailCode(string $key, string $target, mixed $code, bool $consume = true): bool
    {
        if(session_status() !== PHP_SESSION_ACTIVE){
            session_start();
        }
        $sessCode = $_SESSION[$key] ?? '';
        $sessTarget = $_SESSION[$key.'_target'] ?? '';
        if(!is_string($sessCode) || $sessCode === '' || time() - ($_SESSION[$key.'_time'] ?? 0) > 600){
            return false;
        }
        if(!is_scalar($code) || $sessTarget === '' || strtolower(trim($target)) !== $sessTarget || !hash_equals($sessCode,(string)$code)){
            $_SESSION[$key.'_fail'] = ($_SESSION[$key.'_fail'] ?? 0) + 1;
            if($_SESSION[$key.'_fail'] >= 5){
                unset($_SESSION[$key],$_SESSION[$key.'_time'],$_SESSION[$key.'_target'],$_SESSION[$key.'_fail']);
            }
            return false;
        }
        if($consume){
            unset($_SESSION[$key],$_SESSION[$key.'_time'],$_SESSION[$key.'_target'],$_SESSION[$key.'_fail']);
        }
        return true;
    }

    /**
     * 跳转目标是否是本站地址：相对路径(/xxx，不能是 //xxx)，或 config->siteRoots 白名单里的域名及其子域
     * 用户传进来的跳转地址(referer/back 等)必须先过这个，防开放重定向和 javascript: 伪协议
     * @param string $url
     * @return bool
     * 2026-10-22 整合自 btba_www / btba_m
     */
    protected function isSiteUrl(string $url): bool
    {
        if(preg_match('#^/(?![/\\\\])#',$url)){
            return true;
        }
        $scheme = parse_url($url,PHP_URL_SCHEME);
        $host = parse_url($url,PHP_URL_HOST);
        if(!in_array(strtolower((string)$scheme),['http','https'],true) || !is_string($host) || $host === ''){
            return false;
        }
        $host = strtolower($host);
        foreach ($this->config->siteRoots as $root){
            if($host === $root || str_ends_with($host,'.'.$root)){
                return true;
            }
        }
        return false;
    }

    /**
     * 按 IP 限流：时间窗口内超过次数就返回 true(依赖 cls_redis)
     * @param string $key 限流维度，如 'login'
     * @param int $max 窗口内允许的最大次数
     * @param int $windowSec 窗口秒数
     * @return bool 是否已超限
     * 2026-10-22 整合自 btba_www / btba_m
     */
    protected function rateLimited(string $key, int $max, int $windowSec): bool
    {
        $redis = inClass('redis')->redis;
        $rkey = 'rl:'.$key.':'.$this->getIp();
        $count = $redis->incr($rkey);
        if($count==1){
            $redis->expire($rkey,$windowSec);
        }
        return $count>$max;
    }
    /**
     * @param $str
     * @return array
     * 字符串加密
     */
    protected function strencode($str): array
    {
        //2026-10-22 原来调用的 RandKey() 不存在，一调用就 Fatal，改用随机字母
        $key1=strtoupper(substr(str_shuffle(str_repeat('abcdefghijklmnopqrstuvwxyz',3)),0,3));
        $key2=strtoupper(substr(str_shuffle(str_repeat('abcdefghijklmnopqrstuvwxyz',4)),0,4));
        $sign_code=$key1.base64_encode($str).$key2;
        $sign=base64_encode($sign_code);
        return array($sign,$key1,$key2);
    }
    /**
     * JSON 序列化
     * @param array $data
     * @param string $msg
     */
    protected function json($data=[],$msg=''){
        return json_encode([
            'result'=>'success',
            'msg'=>$msg,
            'data'=>$data
        ],JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);//|JSON_UNESCAPED_UNICODE
    }

    /**
     * 输出JSON
     * @param array $data
     * @param string $msg
     */
    protected function echo_json($data=[],$msg=''){
        //声明为 JSON，避免浏览器按 HTML 解析产生 XSS
        if(!headers_sent())header('Content-Type: application/json; charset=UTF-8');
        echo $this->json($data,$msg);
    }
    /**
     * 静态资源地址统一出口：CDN 地址 + ?v=本地同名文件的修改时间
     * 改完 css/js 后 URL 自动带上新版本号，CDN 按 URL 缓存会自动回源，不用手动刷新缓存
     * 本地没有对应文件时退化为不带版本号
     * @param string $path 相对 external/static/ 的资源路径，如 'css/index.css'
     * @return string
     * 2026-10-22 整合自 btba_www
     */
    protected function asset(string $path): string
    {
        $ver = @filemtime('external/static/'.$path);
        return $this->config->https->cdn.$path.($ver ? '?v='.$ver : '');
    }

    /**
     * 把绝对地址里的自家根域换成当前访问的根域(多域名站点用)
     * 只替换 config->siteRoots 白名单里的域名，外站链接和相对路径原样返回
     * @param string|null $url
     * @return string
     * 2026-10-22 整合自 btba_www
     */
    protected function siteLink(?string $url): string
    {
        $url = (string)$url;
        $host = parse_url($url,PHP_URL_HOST);
        if(!is_string($host) || $host === ''){
            return $url;   //相对路径不用动
        }
        $host = strtolower($host);
        $current = $this->config->siteRoot;
        foreach ($this->config->siteRoots as $root){
            if($host === $root || str_ends_with($host,'.'.$root)){
                if($root === $current){
                    return $url;
                }
                //只替换结尾那段根域，子域前缀(bbs./m./www.)保留
                $newHost = substr($host,0,strlen($host)-strlen($root)).$current;
                return str_replace('//'.$host,'//'.$newHost,$url);
            }
        }
        return $url;   //外站
    }
    /**
     * @param string $url
     * 2021-12-01 20:10:45
     */
    #[NoReturn]
    protected function location(string $url='/'): void
    {
        header("location: $url");exit;
    }

    /**
     * @return false|mixed|string
     * 2026-04-02 13:48:51
     * 获取客户端 IP
     */
    protected function getIp(): mixed
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        //X-Forwarded-For 可被客户端伪造，只有请求来自 config.php 中信任的代理时才采用
        //update 2026-10-22
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && in_array($ip, $this->config->trusted_proxies ?? [], true)) {
            $forwarded = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($forwarded, FILTER_VALIDATE_IP)) $ip = $forwarded;
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ?: '未获取到IP';
    }

    /**
     * 开启商户后台会话：cookie 只走 HTTP(防 JS 读取)、SameSite=Lax、HTTPS 下加 Secure
     * 2026-10-22
     */
    protected function startSession(): void
    {
        if(session_status() === PHP_SESSION_ACTIVE){
            return;
        }
        session_name('SADMIN');
        session_set_cookie_params([
            'lifetime'=>0,
            'path'=>'/',
            'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly'=>true,
            'samesite'=>'Lax',
        ]);
        session_start();
    }

    /**
     * 当前登录的商户账号(qd_shop_user)和它的店铺，未登录跳登录页(AJAX 返回 401 JSON)
     * 每次请求都回库核对：账号停用、店铺进回收站、密码被改(会话里存的密码指纹对不上)都立即失效
     * @return object 账号，->shop 是店铺(id,name,logo,is_open)
     * 2026-10-25
     */
    protected function user(): object
    {
        static $user = null;
        if($user){
            return $user;
        }
        $this->startSession();
        //会话没了（App 重启、会话过期）但勾了「记住账号」：用记住的 cookie 恢复登录（2026-11-18）
        if(empty($_SESSION['shop_user_id'])){
            $this->restoreRemember();
        }
        $id = (int)($_SESSION['shop_user_id'] ?? 0);
        $row = $id ? $this->db->rows("select u.id,u.shop_id,u.phone,u.name,u.status,u.password,s.name as shop_name,s.logo,s.is_open::int as is_open
            from qd_shop_user u join qd_shop s on s.id=u.shop_id left join qd_store x on x.id=s.id
            where u.id=$id and x.deleted_at is null")[0] ?? null : null;
        if(!$row || (int)$row->status !== 1 || !hash_equals($this->pwdMark($row->password),(string)($_SESSION['pwd_mark'] ?? ''))){
            unset($_SESSION['shop_user_id'],$_SESSION['pwd_mark']);
            if($this->isAjax()){
                http_response_code(401);
                $this->fail('请先登录');
            }
            //登录后回到原来要打开的页面（如退款提醒小票上扫码打开的订单）；只记站内地址
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
            if($_SERVER['REQUEST_METHOD'] === 'GET' && str_starts_with($uri,'/') && !str_starts_with($uri,'//')){
                $_SESSION['login_back'] = $uri;
            }
            $this->location('/login');
        }
        unset($row->password);
        $row->shop = (object)['id'=>(int)$row->shop_id,'name'=>$row->shop_name,'logo'=>$row->logo,'is_open'=>(int)$row->is_open];
        $this->data->user = $user = $row;
        return $user;
    }

    /* ---------- 记住账号、推送凭证（2026-11-18，做法同配送端 ../delivery/controller.php） ----------
       记住账号：登录时勾选发 30 天 cookie SADMIN_R = 账号id.过期.HMAC(id.过期.密码指纹)，会话没了时 user()/登录页用它恢复；
       改密码、停用、店铺进回收站后失效；退出登录清掉。
       推送凭证（商户 App 的新订单提醒）：u账号id.过期.HMAC(id.过期.密码指纹)，配送端 ws_server 按库里的密码和状态核对，
       所以没登录的、改了密码的、停用的账号都收不到提醒。密钥都用配送端 config 里的 push->secret（pushSecret()）。 */
    private const REMEMBER_COOKIE = 'SADMIN_R';
    private const REMEMBER_DAYS = 30;

    /**
     * 本店所在学校的代理开通了扫码点餐（qd_agent.dinein_on，平台总后台设置，2026-11-20）：没开通的看不到「桌台与桌码」
     * 平台直签商户（qd_shop.direct=1，2026-11-21）不属于代理，只做堂食，一律可以
     */
    protected function dineinAgent(): bool
    {
        static $on = null;
        return $on ??= $this->db->rows('select 1 as ok from qd_shop s left join qd_school sc on sc.id=s.school_id left join qd_agent a on a.id=sc.agent_id
            where s.id='.(int)$this->user()->shop->id.' and (s.direct=1 or a.dinein_on=1)') !== [];
    }

    /**
     * 推送密钥：读配送端的配置（服务器上两个站点是 /www/qindian/ 下的兄弟目录），读不到返回空串
     */
    protected static function pushSecret(): string
    {
        static $secret = null;
        if($secret !== null){
            return $secret;
        }
        $file = __DIR__.'/../delivery/config.php';
        if(!is_file($file)){
            return $secret = '';
        }
        //配送端的 config.php 用 $_SERVER['HTTP_HOST'] 推导站点地址，这里只要 push->secret
        $cfg = (static fn() => require $file)();
        return $secret = (string)($cfg->push->secret ?? '');
    }

    private function rememberSig(int $id, int $exp, string $mark): string
    {
        return substr(hash_hmac('sha256',"shop-remember|$id|$exp|$mark",self::pushSecret()),0,32);
    }

    protected function setRemember(int $id, string $hash): void
    {
        if(self::pushSecret() === ''){
            return;
        }
        $exp = time() + self::REMEMBER_DAYS * 86400;
        setcookie(self::REMEMBER_COOKIE,$id.'.'.$exp.'.'.$this->rememberSig($id,$exp,$this->pwdMark($hash)),[
            'expires'=>$exp,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','httponly'=>true,'samesite'=>'Lax',
        ]);
    }

    protected function clearRemember(): void
    {
        setcookie(self::REMEMBER_COOKIE,'',['expires'=>time() - 3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','httponly'=>true,'samesite'=>'Lax']);
    }

    /**
     * 用记住账号的 cookie 恢复登录：签名、过期、密码指纹、账号启用、店铺没进回收站都对才恢复，否则清掉 cookie
     */
    protected function restoreRemember(): bool
    {
        $raw = $_COOKIE[self::REMEMBER_COOKIE] ?? '';
        if(!is_string($raw) || !preg_match('/^(\d{1,10})\.(\d{10})\.([0-9a-f]{32})$/',$raw,$m) || self::pushSecret() === ''){
            return false;
        }
        [$id,$exp] = [(int)$m[1],(int)$m[2]];
        $row = $exp > time() ? ($this->db->rows("select u.password from qd_shop_user u join qd_shop s on s.id=u.shop_id left join qd_store x on x.id=s.id
            where u.id=$id and u.status=1 and x.deleted_at is null")[0] ?? null) : null;
        if(!$row || !hash_equals($this->rememberSig($id,$exp,$this->pwdMark($row->password)),$m[3])){
            $this->clearRemember();
            return false;
        }
        $this->startSession();
        session_regenerate_id(true);
        $_SESSION['shop_user_id'] = $id;
        $_SESSION['pwd_mark'] = $this->pwdMark($row->password);
        return true;
    }

    /**
     * 商户 App 推送凭证：u账号id.过期时间戳.签名（签名带密码指纹）；账号不可用时返回空串
     */
    protected function signPush(int $userId, int $expires): string
    {
        $secret = self::pushSecret();
        $hash = $secret !== '' && $userId > 0 ? ($this->db->rows("select password from qd_shop_user where id=$userId and status=1")[0]->password ?? '') : '';
        if($hash === ''){
            return '';
        }
        $body = 'u'.$userId.'.'.$expires;
        return $body.'.'.substr(hash_hmac('sha256',$body.'.'.$this->pwdMark($hash),$secret),0,32);
    }

    /**
     * 密码指纹：登录时存进会话，密码一改就对不上，旧会话失效
     * @param string $hash 库里的密码哈希
     * @return string
     * 2026-10-25
     */
    protected function pwdMark(string $hash): string
    {
        return substr(hash('sha256',$hash),0,16);
    }

    /**
     * 本会话的 CSRF token，表单里放 <input type="hidden" name="_csrf">
     * @return string
     * 2026-10-22
     */
    protected function csrf(): string
    {
        $this->startSession();
        if(empty($_SESSION['_csrf'])){
            $_SESSION['_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['_csrf'];
    }

    /**
     * 所有改数据的请求：必须是 POST 且带正确的 CSRF token
     * 2026-10-22
     */
    protected function mustPost(): void
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !hash_equals($this->csrf(),$token)){
            http_response_code(400);
            $this->fail('请求已失效，请刷新页面重试');
        }
    }

    /**
     * @return bool
     * 2026-10-22
     */
    protected function isAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    /**
     * 失败时输出 JSON 并结束
     * @param string $msg
     * 2026-10-22
     */
    #[NoReturn]
    protected function fail(string $msg): void
    {
        if(!headers_sent())header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['result'=>'fail','msg'=>$msg,'data'=>[]],JSON_UNESCAPED_UNICODE);exit;
    }

    /**
     * 商户后台页面：带公共头尾(view/<version>/common/header|footer，手机布局、底部导航)渲染当前路由视图
     * @param string $title
     * @param bool|string $filename
     * 2026-10-22
     */
    protected function page_view(string $title, bool|string $filename = false): void
    {
        $this->data->title = $title;
        $this->data->csrf = $this->csrf();
        //上一个操作留下的一次性提示(如保存打印机后芯烨云的添加结果)，显示一次就清掉
        $this->data->flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $this->view('common/header');
        $this->view($filename);
        $this->view('common/footer');
    }

    /**
     * 取 POST 字符串(去首尾空白)，传来的是数组等非字符串时当空串，避免 Array to string 警告
     * @param string $name
     * @param int $max 最大长度(按字符)，超出截断
     * @return string
     * 2026-10-22
     */
    protected function str(string $name, int $max = 255): string
    {
        $val = $_POST[$name] ?? '';
        return is_string($val) ? mb_substr(trim($val),0,$max) : '';
    }

    /**
     * 取 POST 整数，非数字当 0
     * @param string $name
     * @return int
     * 2026-10-22
     */
    protected function int(string $name): int
    {
        $val = $_POST[$name] ?? 0;
        return is_scalar($val) && preg_match('/^-?\d{1,10}$/',(string)$val) ? (int)$val : 0;
    }

    /**
     * 取 POST 金额，保留两位小数，非数字当 0
     * @param string $name
     * @return string
     * 2026-10-22
     */
    protected function money(string $name): string
    {
        $val = $_POST[$name] ?? 0;
        return is_scalar($val) && is_numeric($val) ? number_format(max(0,(float)$val),2,'.','') : '0.00';
    }

    /**
     * 从 GET 取筛选参数：只要字符串、去空白、丢掉空值
     */
    protected function filters(array $names): array
    {
        $f = [];
        foreach ($names as $n){
            $v = $_GET[$n] ?? '';
            if(is_string($v) && ($v = trim($v)) !== ''){
                $f[$n] = mb_substr($v,0,50);
            }
        }
        return $f;
    }

    protected function isDate(string $d): bool
    {
        $t = DateTime::createFromFormat('!Y-m-d',$d);
        return $t && $t->format('Y-m-d') === $d;
    }

    /**
     * 预约单送达日期的显示：今天为空，明天「明天」，后天「后天」，再远或已经过去的「11-04」；立即送出的单（delivery_at 为空）为空
     * 与 api 的 cls_qindian::deliveryDay() 一致 2026-11-03
     */
    public static function deliveryDay(?string $deliveryAt): string
    {
        if(!$deliveryAt){
            return '';
        }
        $tz = new DateTimeZone('Asia/Shanghai');
        $at = (new DateTimeImmutable($deliveryAt))->setTimezone($tz);
        $days = (int)(new DateTimeImmutable('today',$tz))->diff($at->setTime(0,0))->format('%r%a');
        return match($days){0=>'',1=>'明天',2=>'后天',default=>$at->format('m-d')};
    }

    /**
     * 预约时间：今天的只显示 13:00，别的日子带上日期，如「明天 13:00」
     */
    public static function deliveryText(object $o): string
    {
        $day = self::deliveryDay($o->delivery_at ?? null);
        return ($day === '' ? '' : "$day ").$o->delivery_time;
    }

    /**
     * 顾客申请退款后，商家超过多少分钟没处理系统自动同意退款（代理后台「订单相关设置」的 refund_auto_agree，默认 10，0 为不自动退款）
     * 自动退款由代理后台的定时任务做（cls_account::autoRefund()），这里只用来给商家显示提醒和倒计时 2026-11-16
     */
    protected function autoRefundMinutes(): int
    {
        static $minutes = null;
        if($minutes === null){
            require_once $this->config->admin_dir.'/class/cls_setting.php';
            $minutes = max(0,(int)((new cls_setting())->get($this->db,'order')['refund_auto_agree'] ?? 0));
        }
        return $minutes;
    }

    /**
     * 分 → 元(两位小数)，页面显示金额用
     * 2026-10-25
     */
    public static function yuan(mixed $cents): string
    {
        return number_format((int)$cents / 100,2,'.','');
    }

    /**
     * 元 → 分，表单金额存库用
     * 2026-10-25
     */
    protected static function cents(mixed $yuan): int
    {
        return (int)round((float)$yuan * 100);
    }
}
