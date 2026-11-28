<?php
//APPLY_TS 常量用到 cls_account::REFUND_APPLY_AT；PHP 在 new 的时候（构造函数之前）就会算类常量，所以要在文件开头加载，不能放到构造函数里
require_once $GLOBALS['config']->admin_dir.'/class/cls_account.php';
/**
 * 订单管理：本店已付款的外卖订单(qd_order，shop_id = 店铺 id)，查看、接单、拒单
 * 状态与顾客端一致：1待接单 2已接单(已指派配送员显示待取货) 3配送中 4已完成 9已取消；0待支付的商户看不到
 * 骑手联小票打出来会自动接单(../api 的 cls_printer)，所有状态变更都带当前状态条件，和自动接单、平台操作同时发生也不会冲突
 * 堂食单（type='dinein'，桌台见 clr_table，2026-11-20）：显示桌号，没有配送；接单后上完菜点「已上餐」(served) 完成并分账
 * 拒单 = 取消 + 全额原路退款(微信支付)，退款没受理的保持「退款申请中」由平台处理
 * 顾客付款 1 分钟后申请的退款（api 的 clr_order::refund()，同时给打印机打一张提醒小票）由商家在这里同意或拒绝，平台在代理后台退款单里也能处理
 * 商家超过 autoRefundMinutes() 分钟（默认 10）没处理的，代理后台定时任务自动同意并原路退款（cls_account::autoRefund()），列表和详情显示倒计时 2026-11-16
 * 金额单位分
 * 2026-10-25
 */
class clr_order extends controller
{
    private int $sid;
    //列表页签 => [标题, 条件]
    //「全部」放最左、默认打开（2026-11-18 商户要求）；顺序就是订单页上标签的顺序
    private array $tabs = [
        'all'=>['全部','o.status<>0'],
        'new'=>['待接单','o.status=1'],
        'doing'=>['进行中','o.status in (2,3)'],
        'refund'=>['退款申请','o.refund_status=1'],
        'done'=>['已完成','o.status=4'],
        'cancel'=>['已取消','o.status=9'],
    ];
    private array $status = [1=>'待接单',2=>'已接单',3=>'配送中',4=>'已完成',9=>'已取消'];
    private array $refund = [0=>'',1=>'退款申请中',2=>'已退款',3=>'退款已拒绝'];
    //顾客申请退款的时间（unix 秒），用来算自动退款倒计时
    private const APPLY_TS = 'extract(epoch from '.cls_account::REFUND_APPLY_AT.')::bigint as refund_apply_ts';

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'order';
        $this->data->statusText = $this->status;
        $this->data->refundText = $this->refund;
    }

    /**
     * 订单列表：?t=new|doing|done|cancel|all，待接单的按下单先后排，其余最新的在前
     */
    public function index()
    {
        $t = is_string(get('t')) && isset($this->tabs[get('t')]) ? get('t') : 'all';
        $where = "where o.shop_id=$this->sid and o.paid_at is not null and ".$this->tabs[$t][1];
        //按付款日期筛（营业统计点订单数、每日明细进来，2026-11-18）：start、end 都是 Y-m-d，含当天
        [$start,$end] = [is_string(get('start')) ? get('start') : '',is_string(get('end')) ? get('end') : ''];
        $isDate = fn($d) => ($x = DateTime::createFromFormat('!Y-m-d',$d)) && $x->format('Y-m-d') === $d;
        $this->data->dates = null;
        if($isDate($start) && $isDate($end)){
            if($start > $end){
                [$start,$end] = [$end,$start];
            }
            $dw = "o.paid_at >= ".$this->db->quote($start)." and o.paid_at < ".$this->db->quote($end).'::date + 1';
            $where .= " and $dw";
            $this->data->dates = ['start'=>$start,'end'=>$end,'q'=>'&start='.$start.'&end='.$end,
                'sum'=>$this->db->rows("select count(*) filter (where status<>9) as valid,count(*) filter (where status=9) as canceled
                    from qd_order o where o.shop_id=$this->sid and o.paid_at is not null and $dw")[0]];
        }
        $this->data->list = $this->db->select_page('qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id',$where,
            'o.id,o.order_no,o.serial_no,o.status,o.pay_total,o.building_name,o.floor,o.room,o.delivery_time,o.delivery_at,o.remark,o.paid_at,o.deliveryer_id,o.refund_status,o.is_remind,d.realname as deliveryer_name,'
            .'o.take_type,o.meal_ready_at,o.type,o.table_no,o.contact_name,'
            .'o.refund_reason,o.pay_type,o.transaction_id,'.self::APPLY_TS,
            $t === 'new' ? 'order by o.id' : 'order by o.id desc',20);
        $items = $this->items(array_map(fn($o)=>(int)$o->id,$this->data->list));
        foreach ($this->data->list as $o){
            $o->items = $items[(int)$o->id] ?? [];
            $o->auto_refund_left = $this->autoRefundLeft($o);
        }
        $this->data->printers = $this->printers();
        $this->data->t = $t;
        $this->data->tabs = $this->tabs;
        $this->data->counts = $this->db->rows("select count(*) filter (where status=1) as new,count(*) filter (where status in (2,3)) as doing,
            count(*) filter (where refund_status=1) as refund
            from qd_order where shop_id=$this->sid and paid_at is not null")[0];
        $this->page_view('订单');
    }

    public function detail()
    {
        $o = $this->order((int)get('id'));
        if(!$o){
            $this->not404();
        }
        $o->auto_refund_left = $this->autoRefundLeft($o);
        $this->data->o = $o;
        $this->data->items = $this->items([(int)$o->id])[(int)$o->id] ?? [];
        $this->data->logs = $this->db->select('order_log','where order_id='.(int)$o->id.' order by id desc','content,operator,created_at');
        $this->data->printers = $this->printers();
        $this->data->back = '/order?t='.((int)$o->refund_status === 1 ? 'refund' : match((int)$o->status){1=>'new',2,3=>'doing',4=>'done',default=>'cancel'});
        $this->page_view('订单 #'.($o->serial_no ?: $o->id));
    }

    /**
     * 打印小票（2026-11-28，打印机缺纸、小票弄丢时补打）：按付款后自动打印的骑手联版式，顶部印「补打」，
     * 用 api 的 cls_printer::reprint()；只打一张，不改订单状态（不会自动接单），记一条订单日志
     * printer_id 为本店启用中的芯烨云打印机，不传时店里只有一台就打那一台；同一单 5 秒内只能点一次
     */
    public function reprint()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->db->select_one('order',"where id=$id and shop_id=$this->sid and paid_at is not null",'id')){
            $this->fail('订单不存在');
        }
        $printers = $this->printers();
        $pid = $this->int('printer_id');
        $printer = $pid > 0 ? (array_values(array_filter($printers,fn($p) => (int)$p->id === $pid))[0] ?? null) : (count($printers) === 1 ? $printers[0] : null);
        if(!$printer){
            $this->fail($printers ? '请选择打印机' : '本店没有启用中的芯烨云打印机，请先到「我的 → 打印机」添加');
        }
        $last = (int)($_SESSION['reprint'][$id] ?? 0);
        if(time() - $last < 5){
            $this->fail('刚发过，请稍等几秒');
        }
        $_SESSION['reprint'] = [$id=>time()];
        require_once $this->config->api_dir.'/class/cls_printer.php';
        $res = (new cls_printer())->reprint($this->db,$id,(string)$printer->sn);
        if(!$res['ok']){
            $this->fail('打印失败：'.$res['msg']);
        }
        $this->log($id,'商家补打小票（'.($printer->name !== '' ? $printer->name : $printer->sn).'）');
        $this->echo_json([],match($res['online']){
            0=>'打印机离线，10 分钟内上线会自动打出来',
            2=>'打印机状态异常（可能缺纸），10 分钟内装好纸会自动打出来',
            default=>'已发送到打印机',
        });
    }

    /**
     * 本店启用中的芯烨云打印机（能补打小票的）
     * @return array
     */
    private function printers(): array
    {
        return $this->db->select('printer',"where store_id=$this->sid and status=1 and brand='xinye' and sn<>'' order by id",'id,sn,name');
    }

    /**
     * 接单：待接单 → 已接单
     */
    public function accept()
    {
        $this->mustPost();
        $id = $this->int('id');
        $n = $this->db->update('order',"where id=$id and shop_id=$this->sid and status=1 and paid_at is not null",'status=2,accepted_at=now()');
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,'商家已接单');
        $this->echo_json([],'已接单');
    }

    /**
     * 已出餐（2026-11-18，sql/batch37）：已接单、配送员还没取餐的外卖单，记下出餐时间；
     * 已派了配送员的推给他（配送端 ws_server 转发 {"type":"ready"}，App 语音「商家已出餐，请尽快取餐」），
     * 还没人抢的不推，配送端待抢单卡片上标「已出餐」；每单只能点一次
     */
    public function ready()
    {
        $this->mustPost();
        $id = $this->int('id');
        $rows = $this->db->rows("update qd_order set meal_ready_at=now() where id=$id and shop_id=$this->sid and status=2 and take_type<>2 and type='takeout'
            and paid_at is not null and meal_ready_at is null returning id,deliveryer_id,serial_no");
        if(!$rows){
            $this->fail('订单状态已变化，请刷新');
        }
        $o = $rows[0];
        $this->log($id,'商家已出餐');
        if((int)$o->deliveryer_id > 0){
            $payload = json_encode(['type'=>'ready','id'=>$id,'d'=>(int)$o->deliveryer_id,'sn'=>(int)$o->serial_no,'shop'=>(string)$this->data->user->shop_name],JSON_UNESCAPED_UNICODE);
            $this->db->query('select pg_notify(\'qd_order_event\','.$this->db->quote($payload).')');
        }
        $this->echo_json([],(int)$o->deliveryer_id > 0 ? '已通知配送员取餐' : '已标记出餐，配送员抢单时能看到');
    }

    /**
     * 到店自取的单顾客已取餐：已接单 → 已完成，并按代理后台的规则分账（没有配送员，不分配送费）
     */
    public function picked_up()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->db->select_one('order',"where id=$id and shop_id=$this->sid and status=2 and take_type=2 and paid_at is not null",'id')){
            $this->fail('订单状态已变化，请刷新');
        }
        require_once $this->config->admin_dir.'/class/cls_account.php';
        $u = $this->data->user;
        $err = (new cls_account())->settleOrder($this->db,$id,mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50));
        if($err !== ''){
            $this->fail($err);
        }
        $this->echo_json([],'已完成');
    }

    /**
     * 堂食单上完菜：已接单 → 已完成，并按代理后台的规则分账（没有配送员）
     */
    public function served()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->db->select_one('order',"where id=$id and shop_id=$this->sid and status=2 and type='dinein' and paid_at is not null",'id')){
            $this->fail('订单状态已变化，请刷新');
        }
        require_once $this->config->admin_dir.'/class/cls_account.php';
        $u = $this->data->user;
        $err = (new cls_account())->settleOrder($this->db,$id,mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50));
        if($err !== ''){
            $this->fail($err);
        }
        $this->echo_json([],'已完成');
    }

    /**
     * 拒单：待接单 → 已取消，全额原路退款；还没打的小票不再打印
     * 先改订单(带 status=1 条件，已被自动接单的拒不了)，再向微信申请退款；微信没受理的保持「退款申请中」，平台在代理后台退款单里处理
     */
    public function reject()
    {
        $this->mustPost();
        $id = $this->int('id');
        $reason = $this->str('remark',50);
        if($reason === ''){
            $this->fail('请填写拒单原因');
        }
        $o = $this->order($id);
        if(!$o || (int)$o->status !== 1){
            $this->fail('订单状态已变化，请刷新');
        }
        $n = $this->db->update('order',"where id=$id and shop_id=$this->sid and status=1 and paid_at is not null and is_settled=0",
            'status=9,is_remind=0,canceled_at=now(),refund_status=1,refund_amount=pay_total,refund_reason='.$this->db->quote('商家拒单：'.$reason));
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->db->query("update qd_print_job set status=9,error='商家拒单',updated_at=now() where order_id=$id and status in (0,2,3,4)");
        $this->log($id,'商家拒单：'.$reason);
        $msg = '已拒单，退款提交失败，平台会尽快处理';
        $wxpay = inClass('wxpay');
        if($o->pay_type === 'wechat' && $o->transaction_id !== '' && $wxpay->enabled()
            && $wxpay->refund($o->order_no,(int)$o->pay_total,(int)$o->pay_total,'商家暂时无法接单，订单已取消')){
            if($this->db->update('order',"where id=$id and refund_status=1",['refund_status'=>2]) === 1){
                $this->log($id,'已原路退款 ¥'.$this->yuan($o->pay_total));
            }
            $msg = '已拒单，货款已原路退回顾客';
        }
        $this->echo_json([],$msg);
    }

    /**
     * 同意顾客的退款申请，原路退回申请的金额（整单退款同时取消订单）
     * 先退钱再改状态：微信没受理就不改，可以再点一次重试；退款单号与代理后台、顾客端相同（订单号R），重复点微信只退一次
     * 已完成分账的订单从本店余额扣回（cls_account::refundSettled()，余额不足时不退）
     */
    public function refund_agree()
    {
        $this->mustPost();
        $id = $this->int('id');
        $o = $this->order($id);
        if(!$o || (int)$o->refund_status !== 1){
            $this->fail('退款申请不存在或已处理，请刷新');
        }
        if((int)$o->refund_amount <= 0 || (int)$o->refund_amount > (int)$o->pay_total){
            $this->fail('退款金额不正确，请联系平台处理');
        }
        $u = $this->data->user;
        $operator = mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50);
        if((int)$o->is_settled === 1){
            require_once $this->config->admin_dir.'/class/cls_account.php';
            $err = (new cls_account())->refundSettled($this->db,$id,'store',$operator,fn($order)=>$this->wxRefund($order) !== false);
            $err === '' ? $this->echo_json([],'已同意退款，已原路退回顾客') : $this->fail($err);
            return;
        }
        $res = $this->wxRefund($o);
        if($res === false){
            $this->fail('微信退款没有受理，请稍后重试');
        }
        $n = $this->db->update('order',"where id=$id and shop_id=$this->sid and refund_status=1 and is_settled=0",
            'refund_status=2,status=case when refund_amount>=pay_total then 9 else status end,canceled_at=case when refund_amount>=pay_total then now() else canceled_at end,is_remind=case when refund_amount>=pay_total then 0 else is_remind end');
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,'商家同意退款'.($res ? '，已原路退款 ¥' : '（非微信支付，请线下退款）¥').$this->yuan($o->refund_amount));
        $this->echo_json([],$res ? '已同意退款，已原路退回顾客' : '已同意退款（非微信支付，请线下退给顾客）');
    }

    /**
     * 拒绝顾客的退款申请，订单照常进行；原因存在 refund_reply，顾客端订单详情显示「商家拒绝退款：原因」
     */
    public function refund_reject()
    {
        $this->mustPost();
        $id = $this->int('id');
        $reason = $this->str('remark',50);
        if($reason === ''){
            $this->fail('请填写拒绝原因');
        }
        $n = $this->db->update('order',"where id=$id and shop_id=$this->sid and refund_status=1",['refund_status'=>3,'refund_reply'=>$reason]);
        if(!$n){
            $this->fail('退款申请不存在或已处理，请刷新');
        }
        $this->log($id,'商家拒绝退款：'.$reason);
        $this->echo_json([],'已拒绝退款');
    }

    /**
     * 微信原路退款
     * @param object $o 需含 order_no、pay_total、refund_amount、pay_type、transaction_id
     * @return bool|null true 已受理；false 没受理；null 不是微信支付的订单，需要线下退款
     */
    private function wxRefund(object $o): ?bool
    {
        if(($o->pay_type ?? '') !== 'wechat' || (string)($o->transaction_id ?? '') === ''){
            return null;
        }
        $wxpay = inClass('wxpay');
        return $wxpay->enabled() && $wxpay->refund($o->order_no,(int)$o->pay_total,(int)$o->refund_amount,'商家同意退款');
    }

    /**
     * 本店的一个已付款订单(含配送员姓名)，不是本店的返回 null
     */
    private function order(int $id): ?object
    {
        if($id <= 0){
            return null;
        }
        return $this->db->rows("select o.*,d.realname as deliveryer_name,d.mobile as deliveryer_mobile,".self::APPLY_TS."
            from qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id
            where o.id=$id and o.shop_id=$this->sid and o.paid_at is not null")[0] ?? null;
    }

    /**
     * 订单明细，按订单 id 分组
     * @param int[] $ids
     * @return array order_id => [明细...]
     */
    private function items(array $ids): array
    {
        if(!$ids){
            return [];
        }
        $group = [];
        foreach ($this->db->select('order_item','where order_id in ('.implode(',',$ids).') order by id','order_id,name,spec,combo,price,count') as $i){
            $group[(int)$i->order_id][] = $i;
        }
        return $group;
    }

    /**
     * 退款申请离自动退款还剩多少秒（已经到时间的是 0，定时任务一分钟内就会退）；不会自动退款的返回 null
     */
    private function autoRefundLeft(object $o): ?int
    {
        $minutes = $this->autoRefundMinutes();
        if($minutes <= 0 || !cls_account::autoRefundable($o) || empty($o->refund_apply_ts)){
            return null;
        }
        return max(0,(int)$o->refund_apply_ts + $minutes * 60 - time());
    }

    private function log(int $orderId, string $content): void
    {
        $u = $this->data->user;
        $this->db->insert('order_log',['order_id'=>$orderId,'content'=>mb_substr($content,0,255),'operator'=>mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50)]);
    }
}
