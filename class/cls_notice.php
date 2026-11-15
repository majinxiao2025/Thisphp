<?php
/**
 * 订单状态通知（微信小程序订阅消息）
 * 小程序提交订单时请用户授权 templateIds() 里的模板（一次授权只能发一条），之后由 tools/cron_print.php（打印定时任务）每分钟顺便检查一次：
 * 最近 WINDOW_MINUTES 分钟内状态有变化的已付款订单，按最新的状态（商家已接单 / 骑手配送中 / 已送达或已取餐 / 已取消）发一条，
 * 现在配了模板的是「外卖接单成功通知」（accepted）、「订单配送通知」（delivering）和「订单完成通知」（done），状态跳过了的（如接单后很快送达）只发最新的那条
 * 到店自取的订单商家接单后发自取的下单通知（pickup，不发外卖接单成功通知），取餐后发订单完成通知；
 * 付款后 clr_order::FREE_CANCEL_SECONDS 秒内不发（这段时间顾客可以直接取消，取消了就什么都不发），通知最多晚 1~2 分钟
 * 每单每种状态只发一次，发过的（包括用户没授权、被拒收的）记在 qd_order_notice；网络错误、access_token 失效等下一轮再试
 * 模板 id 和模板字段对应关系在 config.php 的 notice 里配置，各状态 id 为空的不发
 * 2026-10-30
 */
include_once __DIR__.'/cls_wechat.php';

class cls_notice
{
    //状态 => 写进消息里的状态文字（phrase 类型字段最多 5 个汉字）和说明
    public const KINDS = [
        'accepted'=>['status'=>'商家已接单','hint'=>'商家正在备餐，请耐心等待'],
        //到店自取的订单商家已接单
        'pickup'=>['status'=>'商家已接单','hint'=>'商家正在备餐，请凭取餐号到店取餐'],
        'delivering'=>['status'=>'骑手配送中','hint'=>'骑手已取餐，请保持电话畅通'],
        'done'=>['status'=>'订单已送达','hint'=>'祝您用餐愉快，欢迎评价'],
        //到店自取的订单商家确认取餐后完成，done 的状态文字换成这个
        'picked'=>['status'=>'已取餐','hint'=>'祝您用餐愉快，欢迎评价'],
        'canceled'=>['status'=>'订单已取消','hint'=>'已付金额将原路退回'],
    ];
    //只给这么多分钟内状态有变化的订单发，刚开启通知或定时任务停过时不会补发很久以前的
    private const WINDOW_MINUTES = 30;
    //付款后多少秒内不发，和 clr_order::FREE_CANCEL_SECONDS 一致（cron 里没加载 clr_order）
    private const QUIET_SECONDS = 120;
    //外卖配送、到店自取的订单各自会发哪些通知（按发生顺序），下单时只请求这几种的授权
    private const TAKE_KINDS = [
        'delivery'=>['accepted','delivering','done','canceled'],
        'pickup'=>['pickup','done','canceled'],
    ];
    //小程序一次最多请求 3 个模板的授权
    private const MAX_TEMPLATES = 3;
    //这些错误码是临时问题（系统繁忙、access_token 失效或过期），下一轮再试
    private const RETRY_CODES = [-1,40001,42001];
    //模板字段类型 => 最大长度（超出微信会拒发）
    private const MAX_LENGTH = ['thing'=>20,'character_string'=>32,'phrase'=>5,'name'=>10,'number'=>32,'letter'=>32,'symbol'=>5];

    private object $cfg;
    private cls_wechat $wechat;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->notice;
        $this->wechat = new cls_wechat();
    }

    /**
     * 小程序要请用户授权的模板 id：按 TAKE_KINDS 的顺序去重，最多 MAX_TEMPLATES 个；小程序 secret 没配置时为空
     * @param string $take delivery 外卖配送 / pickup 到店自取
     * @return string[]
     */
    public function templateIds(string $take = 'delivery'): array
    {
        if(!$this->wechat->enabled()){
            return [];
        }
        $ids = [];
        foreach (self::TAKE_KINDS[$take] ?? self::TAKE_KINDS['delivery'] as $kind){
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
        //每单取配了模板的状态里最新的一个：已取消 > 已送达 > 配送中 > 已接单
        //没配模板的状态跳过，比如骑手在定时任务两轮之间就取了餐，订单已经是「配送中」，照样发「接单成功」；
        //已取消的单没配模板时什么都不发，不能退回去发「接单成功」
        $kindCase = 'case when o.status=9 then '.($this->enabled('canceled') ? "'canceled'" : 'null');
        $timeCase = 'case when o.status=9 then o.canceled_at';
        //接单：外卖配送的是 accepted，到店自取的是 pickup
        foreach ([['done','o.finished_at',''],['delivering','o.picked_at',''],['accepted','o.accepted_at',' and o.take_type<>2'],
                     ['pickup','o.accepted_at',' and o.take_type=2']] as [$kind,$column,$take]){
            if($this->enabled($kind)){
                $kindCase .= " when $column is not null$take then '$kind'";
                $timeCase .= " when $column is not null$take then $column";
            }
        }
        $orders = $db->fetch_object($db->query("select * from (select o.id,o.order_no,o.pay_total,o.remark,o.take_type,o.serial_no,u.openid,s.name as shop_name,"
            ."(select string_agg(i.name||'x'||i.count,'、' order by i.id) from {$pre}order_item i where i.order_id=o.id) as items,"
            ."$kindCase end as kind,$timeCase end as changed_at "
            ."from {$pre}order o join {$pre}user u on u.id=o.user_id join {$pre}shop s on s.id=o.shop_id "
            ."where o.type='takeout' and o.paid_at < now() - interval '".self::QUIET_SECONDS." seconds') t "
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
     * 这种状态配了模板 id
     * @param string $kind
     * @return bool
     */
    private function enabled(string $kind): bool
    {
        return (string)($this->cfg->kinds[$kind]['id'] ?? '') !== '';
    }

    /**
     * 发一条订阅消息
     * @param object $o run() 查出来的订单
     * @param array $tpl config 里这种状态的模板配置
     * @return int|null 微信返回的 errcode（0 成功，43101 用户没授权或已用完）；请求失败返回 null
     */
    private function send(object $o, array $tpl): ?int
    {
        $token = $this->wechat->accessToken();
        if(!$token){
            return null;
        }
        $pickup = (int)($o->take_type ?? 1) === 2;
        $kind = $pickup && $o->kind === 'done' ? 'picked' : $o->kind;
        $remark = trim((string)($o->remark ?? ''));
        $vars = [
            '{orderNo}'=>$o->order_no,
            '{shopName}'=>$o->shop_name,
            '{status}'=>self::KINDS[$kind]['status'],
            '{hint}'=>self::KINDS[$kind]['hint'],
            '{time}'=>date('Y年n月j日 H:i',strtotime($o->changed_at)),
            '{amount}'=>number_format((int)$o->pay_total / 100,2,'.','').'元',
            '{items}'=>(string)($o->items ?? ''),
            '{remark}'=>$remark !== '' ? $remark : '无',
            '{pickupCode}'=>(string)(int)($o->serial_no ?? 0), //取餐号，就是当日流水号
            '{pickupRemark}'=>'取餐号'.(int)($o->serial_no ?? 0).($remark !== '' ? '，'.$remark : ''), //取餐号放在备注前面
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
        $res = $this->wechat->post('https://api.weixin.qq.com/cgi-bin/message/subscribe/send?access_token='.urlencode($token),[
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
            $this->wechat->dropToken();
        }
        if($code !== 0 && $code !== 43101){
            error_log("[notice] 发送失败 {$o->order_no} {$o->kind}: ".json_encode($res,JSON_UNESCAPED_UNICODE));
        }
        return $code;
    }
}
