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
     * 开启后台会话：cookie 只走 HTTP(防 JS 读取)、SameSite=Lax、HTTPS 下加 Secure
     * 2026-10-22
     */
    protected function startSession(): void
    {
        if(session_status() === PHP_SESSION_ACTIVE){
            return;
        }
        session_name('GADMIN');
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
     * 当前登录的后台操作员，未登录跳转登录页(AJAX 返回 401 JSON)
     * 每次都回库读一次，账号被禁用/删除后立即失效
     * @return object
     * 2026-10-22
     */
    protected function admin(): object
    {
        static $admin = null;
        if($admin){
            return $admin;
        }
        $this->startSession();
        $id = $_SESSION['admin_id'] ?? 0;
        //多代理（2026-11-17）：账号属于哪个代理（qd_admin.agent_id），代理被平台停用后它的账号都不能用
        $row = $id ? ($this->db->rows('select m.id,m.role_id,m.realname,m.username,m.is_super,m.status,m.agent_id,a.status as agent_status,a.name as agent_name,a.dinein_on as agent_dinein
            from qd_admin m left join qd_agent a on a.id=m.agent_id where m.id='.(int)$id)[0] ?? null) : null;
        if(!$row || (int)$row->status !== 1 || (int)$row->agent_status !== 1){
            unset($_SESSION['admin_id']);
            if($this->isAjax()){
                http_response_code(401);
                $this->fail('请先登录');
            }
            $this->location('/login');
        }
        $row->agent_id = (int)$row->agent_id;
        $row->perms = [];
        if((int)$row->is_super !== 1 && $row->role_id){
            //角色也按代理隔离，别的代理的角色不认
            $role = $this->db->select_one('role',['id'=>(int)$row->role_id,'status'=>1,'agent_id'=>$row->agent_id],'perms');
            $row->perms = is_array($role) ? $role : [];
        }
        $this->data->admin = $admin = $row;
        return $admin;
    }

    /**
     * 当前操作员是否有某个权限(权限 key 见 cls_menu)，超级管理员全部放行
     * 不是 1 号代理的账号，全平台共用的页面（设置、小程序管理、大部分应用插件、监控）一律没有权限，见 agentAllows()
     * @param string $perm
     * @return bool
     * 2026-10-22
     */
    protected function can(string $perm): bool
    {
        $admin = $this->admin();
        if(!$this->agentAllows($perm)){
            return false;
        }
        return (int)$admin->is_super === 1 || in_array($perm,$admin->perms,true);
    }

    /* ---------- 多代理数据隔离（2026-11-17） ----------
       学校归属代理（qd_school.agent_id，平台总后台 admin.qindian.link 分配）；商户跟学校走，订单/评价/投诉/红包/菜品/打印机跟商户或学校走；
       配送员、配送组、角色、商圈、操作员直接带 agent_id。1 号代理是平台自己运营的那个代理，全平台共用的设置只有它能改。
       列表查询拼 schoolIds()/shopIds()/agentWhere()；按 id 改/看单条数据前必须先 ownShop()/ownOrder()/ownDeliveryer()，不是自己的按不存在处理。 */

    //不是 1 号代理也能用的「应用」插件：都是按门店配置的，按本代理的门店过滤（clr_plugin）
    public const AGENT_PLUGINS = ['plugin/printer','plugin/multi_fee','plugin/discount','plugin/business_time','plugin/auto_order'];

    /**
     * 当前账号所属代理
     */
    protected function dineinOn(): bool
    {
        //扫码点餐（堂食）由平台总后台按代理开通（qd_agent.dinein_on，platform/sql/batch4_agent_dinein.sql，2026-11-20）
        return (int)($this->admin()->agent_dinein ?? 0) === 1;
    }

    protected function agentId(): int
    {
        return (int)$this->admin()->agent_id;
    }

    /**
     * 是不是 1 号代理（平台自营，能改全平台共用的设置）
     */
    protected function isMain(): bool
    {
        return $this->agentId() === 1;
    }

    /**
     * 这个权限对当前代理开不开放：1 号代理全部开放；其它代理不开放全平台共用的页面
     */
    protected function agentAllows(string $perm): bool
    {
        if($this->isMain()){
            return true;
        }
        if(str_starts_with($perm,'plugin/')){
            return in_array($perm,self::AGENT_PLUGINS,true);
        }
        return !str_starts_with($perm,'setting/') && !str_starts_with($perm,'wxapp/') && $perm !== 'monitor';
    }

    /**
     * 本代理学校 id 的子查询，用法："o.school_id in ".$this->schoolIds()
     */
    protected function schoolIds(): string
    {
        return '(select id from qd_school where agent_id='.$this->agentId().')';
    }

    /**
     * 本代理商户（qd_shop.id = qd_store.id）的子查询，用法："x.store_id in ".$this->shopIds()
     */
    protected function shopIds(): string
    {
        //平台直签商户（qd_shop.direct=1，2026-11-21）不属于任何代理，由平台总后台管理
        return '(select id from qd_shop where direct=0 and school_id in '.$this->schoolIds().')';
    }

    /**
     * 直接带 agent_id 的表（配送员、配送组、角色、商圈、操作员）的条件，$alias 是表别名（不带点）
     */
    protected function agentWhere(string $alias = ''): string
    {
        return ($alias !== '' ? $alias.'.' : '').'agent_id='.$this->agentId();
    }

    protected function ownShop(int $id): bool
    {
        return $id > 0 && $this->db->rows("select 1 as ok from qd_shop s join qd_school sc on sc.id=s.school_id where s.id=$id and s.direct=0 and sc.agent_id=".$this->agentId()) !== [];
    }

    /**
     * 订单（别名 $alias）属于本代理的条件：按订单所在学校；没有学校的单（如跑腿）归 1 号代理
     * 平台直签商户的订单不属于任何代理（2026-11-21）
     */
    protected function orderScope(string $alias = 'o'): string
    {
        $c = "$alias.school_id in ".$this->schoolIds();
        $notDirect = "coalesce($alias.shop_id,0) not in (select id from qd_shop where direct=1)";
        return '('.($this->isMain() ? "($c or $alias.school_id is null)" : $c)." and $notDirect)";
    }

    protected function ownOrder(int $id): bool
    {
        return $id > 0 && $this->db->rows("select 1 as ok from qd_order o where o.id=$id and ".$this->orderScope('o')) !== [];
    }

    protected function ownDeliveryer(int $id): bool
    {
        return $id > 0 && $this->db->rows("select 1 as ok from qd_deliveryer where id=$id and agent_id=".$this->agentId()) !== [];
    }

    protected function ownSchool(int $id): bool
    {
        return $id > 0 && $this->db->rows("select 1 as ok from qd_school where id=$id and agent_id=".$this->agentId()) !== [];
    }

    /**
     * 账户（余额、提现、账户明细）主人 id 的子查询：商户=本代理的店，配送员=本代理的配送员，代理=自己
     */
    protected function ownerIds(string $type): string
    {
        return match($type){
            'store'=>$this->shopIds(),
            'deliveryer'=>'(select id from qd_deliveryer where agent_id='.$this->agentId().')',
            'agent'=>'('.$this->agentId().')',
            default=>'(0)',
        };
    }

    /**
     * 这条提现申请是不是本代理的（商户/配送员/代理自己）
     */
    protected function ownCash(string $type, int $id): bool
    {
        return $id > 0 && $this->db->rows('select 1 as ok from qd_cash where id='.$id.' and owner_type='.$this->db->quote($type).' and owner_id in '.$this->ownerIds($type)) !== [];
    }

    /**
     * 不是自己代理的数据：页面 404，AJAX 返回「不存在」（不暴露别的代理有这条数据）
     */
    protected function mustOwn(bool $own, string $msg = '数据不存在'): void
    {
        if(!$own){
            if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' || $this->isAjax()){
                $this->fail($msg);
            }
            $this->not404();
        }
    }

    /**
     * 要求登录并拥有权限，没有权限直接 403
     * @param string $perm
     * 2026-10-22
     */
    protected function need(string $perm): void
    {
        if(!$this->can($perm)){
            http_response_code(403);
            if($this->isAjax()){
                $this->fail('没有权限');
            }
            exit('没有权限');
        }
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
     * 后台页面：带公共头尾(view/<version>/common/header|footer)渲染当前路由视图
     * @param string $title
     * @param bool|string $filename
     * 2026-10-22
     */
    protected function page_view(string $title, bool|string $filename = false): void
    {
        $this->data->title = $title;
        $this->data->menu = inClass('menu')->tree();
        $this->data->csrf = $this->csrf();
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
     * 提现列表(商户/配送员共用视图 common/cash)
     * 2026-10-22
     */
    protected function cashList(string $type, string $table, string $nameField): void
    {
        $f = $this->filters(['status','owner_id']);
        $where = 'where c.owner_type='.$this->db->quote($type).' and c.owner_id in '.$this->ownerIds($type);
        if(isset($f['status']) && in_array($f['status'],['0','1','2'],true)){
            $where .= ' and c.status='.(int)$f['status'];
        }
        if(!empty($f['owner_id'])){
            $where .= ' and c.owner_id='.(int)$f['owner_id'];
        }
        $this->data->list = $this->db->select_page("qd_cash c left join $table s on s.id=c.owner_id",$where,
            "c.*,$nameField as owner_name",'order by c.status=0 desc,c.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->handleUrl = '/'.$GLOBALS['route']->class.'/cash_handle';
        //支付宝转账开了的话，商户、配送员收款账户是支付宝的申请可以直接点「支付宝打款」（cash_handle 的 act=alipay）
        require_once __DIR__.'/class/cls_alipay.php';
        $this->data->alipayOn = in_array($type,['store','deliveryer'],true) && (new cls_alipay($this->db))->enabled();
    }

    /**
     * 账户明细列表(共用视图 common/account_log)
     * 2026-10-22
     */
    protected function logList(string $type, string $table, string $nameField): void
    {
        $f = $this->filters(['owner_id','start','end']);
        $where = 'where l.owner_type='.$this->db->quote($type).' and l.owner_id in '.$this->ownerIds($type);
        if(!empty($f['owner_id'])){
            $where .= ' and l.owner_id='.(int)$f['owner_id'];
        }
        if(!empty($f['start']) && $this->isDate($f['start'])){
            $where .= ' and l.created_at >= '.$this->db->quote($f['start']);
        }
        if(!empty($f['end']) && $this->isDate($f['end'])){
            $where .= ' and l.created_at < '.$this->db->quote($f['end'])."::date + 1";
        }
        $this->data->list = $this->db->select_page("qd_account_log l left join $table s on s.id=l.owner_id",$where,
            "l.*,$nameField as owner_name",'order by l.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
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
     * 渲染一个通用设置页(字段见 cls_setting::pages())，共用视图 common/setting
     * @param string $page
     * @param string $action 表单提交地址
     * 2026-10-22
     */
    protected function renderSetting(string $page, string $action): void
    {
        $setting = inClass('setting');
        $def = $setting->pages()[$page];
        $this->data->page = $page;
        $this->data->groups = $def[1];
        $this->data->values = $setting->get($this->db,$page);
        $this->data->action = $action;
        $this->page_view($def[0],'common/setting');
    }

    /**
     * 保存一个通用设置页：按字段声明校验后整页覆盖
     * @param string $page
     * 2026-10-22
     */
    protected function saveSetting(string $page): void
    {
        $setting = inClass('setting');
        [$values,$err] = $setting->clean($setting->fields($page),$_POST,$setting->get($this->db,$page));
        if($err !== ''){
            $this->fail($err);
        }
        $setting->save($this->db,$page,$values) ? $this->echo_json([],'已保存') : $this->fail('保存失败');
    }

    /**
     * 按 cls_setting 的字段声明输出一行表单(.form .row)，值都经过 h() 转义
     * @param array $f 字段声明
     * @param mixed $val 当前值
     * @return string
     * 2026-10-22
     */
    protected function field(array $f, mixed $val): string
    {
        $name = h($f['key']);
        $input = match($f['type']){
            'radio'=>implode('',array_map(fn($k,$v)=>'<label><input type="radio" name="'.$name.'" value="'.h($k).'" '.((string)$val===(string)$k?'checked':'').'> '.h($v).'</label>',array_keys($f['options']),$f['options'])),
            'checks'=>implode('',array_map(fn($k,$v)=>'<label><input type="checkbox" name="'.$name.'[]" value="'.h($k).'" '.(in_array((string)$k,array_map('strval',(array)$val),true)?'checked':'').'> '.h($v).'</label>',array_keys($f['options']),$f['options'])),
            'number'=>'<input type="number" name="'.$name.'" value="'.h($val).'" min="'.h($f['min'] ?? 0).'"'.(isset($f['max'])?' max="'.h($f['max']).'"':'').' step="'.h($f['step'] ?? '1').'" style="max-width:180px">'.(isset($f['unit'])?' '.h($f['unit']):''),
            'lines'=>'<textarea name="'.$name.'" rows="4" style="width:100%">'.h(implode("\n",(array)$val)).'</textarea>',
            //url 类型：有 prefix 的是链接(如 Webhook)，其余是图片地址，带上传按钮
            'url'=>isset($f['prefix'])
                ? '<input name="'.$name.'" value="'.h($val).'" placeholder="'.h($f['prefix']).'" style="width:100%">'
                : '<div class="upload-row"><input name="'.$name.'" id="f-'.$name.'" value="'.h($val).'" placeholder="https://..."><button type="button" class="btn sm" data-upload="common" data-target="f-'.$name.'">上传图片</button></div>',
            'time'=>'<input type="time" name="'.$name.'" value="'.h($val).'">',
            'textarea'=>'<textarea name="'.$name.'" rows="4" maxlength="'.h($f['max_len'] ?? 2000).'" style="width:100%">'.h($val).'</textarea>',
            'ranges'=>'<textarea name="'.$name.'" rows="3" placeholder="每行一个，如 11:00-13:30" style="width:100%">'.h(implode("\n",(array)$val)).'</textarea>',
            'date'=>'<input type="date" name="'.$name.'" value="'.h($val).'">',
            'datetime'=>'<input type="datetime-local" name="'.$name.'" value="'.h($val ? substr(str_replace(' ','T',(string)$val),0,16) : '').'">',
            'ids'=>'<input name="'.$name.'" value="'.h(implode(',',(array)$val)).'" placeholder="ID，逗号分隔" style="width:100%">',
            'secret'=>'<input type="password" name="'.$name.'" value="" autocomplete="new-password" placeholder="'.((string)$val!==''?'已设置，留空不修改':'未设置').'" style="width:100%">',
            'ref'=>'<select name="'.$name.'"><option value="0">'.(empty($f['required'])?'无':'请选择').'</option>'
                .implode('',array_map(fn($k,$v)=>'<option value="'.h($k).'" '.((string)$val===(string)$k?'selected':'').'>'.h($v).'</option>',array_keys($f['options'] ?? []),$f['options'] ?? [])).'</select>',
            default=>'<input name="'.$name.'" value="'.h($val).'" maxlength="'.h($f['max_len'] ?? 255).'" style="width:100%">',
        };
        $help = isset($f['help']) ? '<div class="muted" style="font-size:12px;margin-top:4px">'.h($f['help']).'</div>' : '';
        $input = in_array($f['type'],['radio','checks'],true) ? '<div class="checks">'.$input.'</div>' : $input;
        return '<div class="row"><span>'.h($f['label']).'</span><div>'.$input.$help.'</div></div>';
    }
}