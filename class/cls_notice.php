<?php
/**
 * 订单状态通知（微信小程序订阅消息）
 * 小程序提交订单时请用户授权 templateIds() 里的模板（一次授权只能发一条），之后由 tools/cron_notice.php 每分钟检查一次：
 * 最近 WINDOW_MINUTES 分钟内状态有变化的已付款订单，按最新的状态（商家已接单 / 骑手配送中 / 已送达 / 已取消）发一条，
 * 每单每种状态只发一次，发过的（包括用户没授权、被拒收的）记在 qd_order_notice；网络错误、access_token 失效等下一轮再试
 * 模板 id 和模板字段对应关系在 config.php 的 notice 里配置，各状态 id 为空的不发
 * 2026-10-30
 */
class cls_notice
{
    //状态 => 写进消息里的状态文字（phrase 类型字段最多 5 个汉字）和说明
    public const KINDS = [
        'accepted'=>['status'=>'商家已接单','hint'=>'商家正在备餐，请耐心等待'],
        'delivering'=>['status'=>'骑手配送中','hint'=>'骑手已取餐，请保持电话畅通'],
        'done'=>['status'=>'订单已送达','hint'=>'祝您用餐愉快，欢迎评价'],
        'canceled'=>['status'=>'订单已取消','hint'=>'已付金额将原路退回'],
    ];
    //只给这么多分钟内状态有变化的订单发，刚开启通知或定时任务停过时不会补发很久以前的
    private const WINDOW_MINUTES = 30;
    //小程序一次最多请求 3 个模板的授权
    private const MAX_TEMPLATES = 3;
    //这些错误码是临时问题（系统繁忙、access_token 失效或过期），下一轮再试
    private const RETRY_CODES = [-1,40001,42001];
    //模板字段类型 => 最大长度（超出微信会拒发）
    private const MAX_LENGTH = ['thing'=>20,'character_string'=>32,'phrase'=>5,'name'=>10,'number'=>32,'letter'=>32,'symbol'=>5];

    private object $cfg;
    private object $wechat;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->notice;
        $this->wechat = $GLOBALS['config']->wechat;
    }

    /**
     * 小程序要请用户授权的模板 id：按 KINDS 的顺序去重，最多 MAX_TEMPLATES 个；小程序 secret 没配置时为空
     * @return string[]
     */
    public function templateIds(): array
    {
        if(empty($this->wechat->secret)){
            return [];
        }
        $ids = [];
        foreach (array_keys(self::KINDS) as $kind){
            $id = (string)($this->cfg->kinds[$kind]['id'] ?? '');
            if($id !== '' && !in_array($id,$ids,true)){
                $ids[] = $id;
            }
        }
        return array_slice($ids,0,self::MAX_TEMPLATES);
    }

    /**
     * 定时任务：给最近状态有变化的订单发通知
     * @param cls_postgresql $db
     * @return int 本轮发送成功的条数
     */
    public function run(cls_postgresql $db): int
    {
        $ids = $this->templateIds();
        if(!$ids){
            return 0;
        }
        $pre = $db->tablePre;
        $window = self::WINDOW_MINUTES;
        //每单取最新的状态：已取消 > 已送达 > 配送中 > 已接单
        $orders = $db->fetch_object($db->query("select * from (select o.id,o.order_no,o.pay_total,o.remark,u.openid,s.name as shop_name,"
            ."(select string_agg(i.name||'x'||i.count,'、' order by i.id) from {$pre}order_item i where i.order_id=o.id) as items,"
            ."case when o.status=9 then 'canceled' when o.finished_at is not null then 'done' when o.picked_at is not null then 'delivering' "
            ."when o.accepted_at is not null then 'accepted' end as kind,"
            ."case when o.status=9 then o.canceled_at else coalesce(o.finished_at,o.picked_at,o.accepted_at) end as changed_at "
            ."from {$pre}order o join {$pre}user u on u.id=o.user_id join {$pre}shop s on s.id=o.shop_id "
            ."where o.type='takeout' and o.paid_at is not null) t "
            ."where kind is not null and changed_at > now() - interval '$window minutes' "
            ."and not exists (select 1 from {$pre}order_notice n where n.order_id=t.id and n.kind=t.kind) order by changed_at limit 200"));
        $sent = 0;
        foreach ($orders as $o){
            $tpl = $this->cfg->kinds[$o->kind] ?? null;
            if(empty($tpl['id'])){
                continue;
            }
            $code = $this->send($o,$tpl);
            if($code === null || in_array($code,self::RETRY_CODES,true)){
                continue;
            }
            $db->query("insert into {$pre}order_notice (order_id,kind,errcode) values (".(int)$o->id.",'$o->kind',$code) on conflict do nothing");
            if($code === 0){
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * 发一条订阅消息
     * @param object $o run() 查出来的订单
     * @param array $tpl config 里这种状态的模板配置
     * @return int|null 微信返回的 errcode（0 成功，43101 用户没授权或已用完）；请求失败返回 null
     */
    private function send(object $o, array $tpl): ?int
    {
        $token = $this->accessToken();
        if(!$token){
            return null;
        }
        $vars = [
            '{orderNo}'=>$o->order_no,
            '{shopName}'=>$o->shop_name,
            '{status}'=>self::KINDS[$o->kind]['status'],
            '{hint}'=>self::KINDS[$o->kind]['hint'],
            '{time}'=>date('Y年n月j日 H:i'),
            '{amount}'=>number_format((int)$o->pay_total / 100,2,'.','').'元',
            '{items}'=>(string)$o->items,
            '{remark}'=>trim((string)$o->remark) !== '' ? (string)$o->remark : '无',
        ];
        $data = [];
        foreach ($tpl['data'] as $key=>$value){
            $value = strtr($value,$vars);
            $max = self::MAX_LENGTH[preg_replace('/\d+$/','',$key)] ?? 0;
            if($max && mb_strlen($value) > $max){
                $value = mb_substr($value,0,$max - 1).'…';
            }
            $data[$key] = ['value'=>$value];
        }
        $res = $this->post('https://api.weixin.qq.com/cgi-bin/message/subscribe/send?access_token='.urlencode($token),[
            'touser'=>$o->openid,
            'template_id'=>$tpl['id'],
            'page'=>'pages/order-detail/order-detail?no='.$o->order_no,
            'data'=>$data,
            'miniprogram_state'=>$this->cfg->state ?? 'formal',
            'lang'=>'zh_CN',
        ]);
        if($res === null){
            return null;
        }
        $code = (int)($res['errcode'] ?? -1);
        if(in_array($code,[40001,42001],true)){
            @unlink($this->tokenFile());
        }
        if($code !== 0 && $code !== 43101){
            error_log("[notice] 发送失败 {$o->order_no} {$o->kind}: ".json_encode($res,JSON_UNESCAPED_UNICODE));
        }
        return $code;
    }

    /**
     * 小程序 access_token：用 stable_token 接口获取（不会让其他地方已拿到的 token 失效），缓存到过期前 5 分钟
     * @return string|null
     */
    private function accessToken(): ?string
    {
        $file = $this->tokenFile();
        $cache = is_file($file) ? json_decode((string)file_get_contents($file),true) : null;
        if(is_array($cache) && ($cache['expires_at'] ?? 0) > time()){
            return $cache['token'];
        }
        $res = $this->post('https://api.weixin.qq.com/cgi-bin/stable_token',[
            'grant_type'=>'client_credential',
            'appid'=>$this->wechat->appid,
            'secret'=>$this->wechat->secret,
        ]);
        if(empty($res['access_token'])){
            error_log('[notice] 获取 access_token 失败: '.json_encode($res,JSON_UNESCAPED_UNICODE));
            return null;
        }
        file_put_contents($file,json_encode(['token'=>$res['access_token'],'expires_at'=>time() + (int)$res['expires_in'] - 300]));
        @chmod($file,0600);
        return $res['access_token'];
    }

    private function tokenFile(): string
    {
        return sys_get_temp_dir().'/qindian_wx_access_token.json';
    }

    /**
     * POST JSON
     * @param string $url
     * @param array $data
     * @return array|null 返回的 JSON；网络错误返回 null
     */
    private function post(string $url, array $data): ?array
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
            error_log('[notice] 请求失败: '.curl_error($ch));
            return null;
        }
        $json = json_decode($body,true);
        return is_array($json) ? $json : null;
    }
}
