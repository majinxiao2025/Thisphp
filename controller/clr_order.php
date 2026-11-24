<?php
/**
 * 订单：外卖(所有/催单/退款单/未完成/调度中心)、店内、跑腿
 * 订单数据是顾客端的 qd_order / qd_order_item(金额单位分)，状态编号与顾客端一致：
 *   0待支付 1待接单 2已接单(指派配送员后显示"待取货") 3配送中 4已完成 9已取消
 * 状态变更一律用"带当前状态条件的 update"，并发重复点击只会成功一次
 * 2026-10-22
 * update 2026-10-23 改为直接读写 qd_order
 * 多代理（2026-11-17）：列表、调度、统计都加 orderScope()；按 id 操作的都先过 orderPerm()/ownOrder()，配送员只能指派本代理的
 */
class clr_order extends controller
{
    private cls_order $dict;

    public function __construct()
    {
        parent::__construct();
        $this->dict = inClass('order');
        $this->data->dict = $this->dict;
    }

    public function index()
    {
        $this->need('order/takeout');
        $this->orderList('takeout','','order/takeout','外卖 - 所有订单');
    }

    public function remind()
    {
        $this->need('order/remind');
        $this->orderList('takeout',' and o.is_remind=1','order/remind','外卖 - 催单',30);
    }

    public function refund()
    {
        $this->need('order/refund');
        $this->orderList('takeout',' and o.refund_status>0','order/refund','外卖 - 退款单',30);
    }

    public function process()
    {
        $this->need('order/process');
        $this->orderList('takeout',' and o.status in (1,2,3)','order/process','外卖 - 未完成',30);
    }

    public function dinein()
    {
        $this->need('order/dinein');
        $this->orderList('dinein','','order/dinein','店内 - 所有订单');
    }

    /**
     * 跑腿订单(应用 - 跑腿)
     */
    public function errand()
    {
        $this->need('plugin/errand_order');
        $this->orderList('errand','','plugin/errand_order','跑腿订单');
    }

    public function detail()
    {
        $id = (int)get('id');
        $o = $this->ownOrder($id) ? $this->db->select_one('order',['id'=>$id]) : null;
        if(!$o){
            $this->not404();
        }
        $perm = $this->dict->typePerm[$o->type] ?? 'order/takeout';
        $this->need($perm);
        $this->data->active = $perm;
        $this->data->o = $o;
        $this->data->shop = $this->db->select_one('shop',['id'=>(int)$o->shop_id],'id,name,canteen,floor');
        $this->data->deliveryer = $o->deliveryer_id ? $this->db->select_one('deliveryer',['id'=>(int)$o->deliveryer_id],'id,realname,mobile') : null;
        $this->data->items = $this->db->select('order_item',"where order_id=$id order by id",'name,spec,combo,price,count');
        $this->data->logs = $this->db->select('order_log',"where order_id=$id order by id desc",'content,operator,created_at');
        $this->data->prints = $this->db->rows("select j.kind,j.status,j.tries,j.error,j.updated_at,p.sn,p.name from qd_print_job j
            left join qd_printer p on p.id=j.printer_id where j.order_id=$id order by j.id");
        $this->data->deliveryers = $this->db->select('deliveryer','where deleted_at is null and is_audit=1 and '.$this->agentWhere().' order by work_status desc,sort desc,id','id,realname,work_status');
        $this->page_view('订单详情');
    }

    /**
     * 调度中心：已接单未指派的订单 + 配送员当前负载
     */
    public function dispatch()
    {
        $this->need('order/dispatch');
        $this->data->active = 'order/dispatch';
        $this->data->orders = $this->db->rows(
            "select o.id,o.order_no,o.serial_no,o.status,o.building_name,o.floor,o.room,o.pickup_address,o.delivery_time,o.delivery_at,o.created_at,s.name as shop_name
             from qd_order o left join qd_shop s on s.id=o.shop_id
             where o.type in ('takeout','errand') and o.status=2 and o.deliveryer_id=0 and o.take_type<>2 and ".$this->orderScope('o')."
             order by o.id limit 100"
        );
        $this->data->deliveryers = $this->db->rows(
            "select d.id,d.realname,d.mobile,d.work_status,d.takeout_limit,
                (select count(*) from qd_order o where o.deliveryer_id=d.id and o.status=2) as wait_pick,
                (select count(*) from qd_order o where o.deliveryer_id=d.id and o.status=3) as delivering,
                (select count(*) from qd_order o where o.deliveryer_id=d.id and o.status=4 and o.finished_at>=current_date) as today_done
             from qd_deliveryer d where d.deleted_at is null and d.is_audit=1 and d.perm_takeout=1 and ".$this->agentWhere('d')."
             order by d.work_status desc,d.sort desc,d.id"
        );
        $this->page_view('调度中心');
    }

    /**
     * 商家接单：待接单 → 已接单
     */
    public function accept()
    {
        $this->changeStatus('status=1','status=2,accepted_at=now()','已接单');
    }

    /**
     * 指派/改派配送员(已接单、还没取货的外卖/跑腿单)，状态保持已接单，显示为"待取货"
     */
    public function assign()
    {
        $this->need('order/dispatch');
        $this->mustPost();
        $id = $this->int('id');
        $did = $this->int('deliveryer_id');
        $this->mustOwn($this->ownOrder($id),'订单不存在');
        $d = $this->db->select_one('deliveryer',"where id=$did and deleted_at is null and is_audit=1 and ".$this->agentWhere(),'id,realname,takeout_limit');
        if(!$d){
            $this->fail('配送员不存在或未审核');
        }
        if((int)$d->takeout_limit > 0 && $this->db->select_count('order',"where deliveryer_id=$did and status in (2,3) and id<>$id") >= (int)$d->takeout_limit){
            $this->fail('该配送员已达同时配送上限');
        }
        //到店自取的单（take_type=2）不派骑手
        $n = $this->db->update('order',"where id=$id and type in ('takeout','errand') and status=2 and take_type<>2",['deliveryer_id'=>$did,'dispatched_at'=>date('c')]);
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,'指派配送员：'.$d->realname);
        $this->echo_json([],'已指派');
    }

    /**
     * 配送员已取货：已接单(已指派) → 配送中
     */
    public function pickup()
    {
        $this->changeStatus("status=2 and deliveryer_id>0",'status=3,picked_at=now()','配送员已取货，配送中');
    }

    /**
     * 完成订单并分账
     */
    public function complete()
    {
        $this->mustPost();
        $this->orderPerm($this->int('id'));
        $err = inClass('account')->settleOrder($this->db,$this->int('id'),$this->admin()->username);
        $err === '' ? $this->echo_json([],'订单已完成') : $this->fail($err);
    }

    /**
     * 取消订单：未完成且未分账的才能取消；已支付的全额原路退款
     * 先取消并记为「退款申请中」，再向微信申请退款，受理后改为已退款；没受理的留在退款单里，可以再点「同意退款」重试
     * 非微信支付的订单只改状态，需要线下退款
     */
    public function cancel()
    {
        $this->mustPost();
        $id = $this->int('id');
        $this->orderPerm($id);
        $reason = $this->str('remark');
        if($reason === ''){
            $this->fail('请填写取消原因');
        }
        $o = $this->db->select_one('order',['id'=>$id],'id,order_no,pay_total,pay_type,transaction_id,paid_at');
        $paid = $o && $o->paid_at;
        $n = $this->db->update('order',"where id=$id and status in (0,1,2,3) and is_settled=0",
            "status=9,is_remind=0,canceled_at=now(),refund_status=case when paid_at is not null then 1 else refund_status end,"
            ."refund_amount=case when paid_at is not null then pay_total else refund_amount end,refund_reason=".$this->db->quote($reason));
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,'取消订单：'.$reason);
        if(!$paid){
            $this->echo_json([],'订单已取消');
            return;
        }
        //还没打的小票不再打印
        $this->db->query("update qd_print_job set status=9,error='订单已取消',updated_at=now() where order_id=$id and status in (0,2,3,4)");
        $o->refund_amount = $o->pay_total;
        $res = $this->wxRefund($o,'订单已取消，原路退款');
        if($res === false){
            $this->echo_json([],'订单已取消，但微信退款没有受理，请稍后在退款单里点「同意退款」重试');
            return;
        }
        $this->db->update('order',"where id=$id and refund_status=1",['refund_status'=>2]);
        $this->log($id,$res ? '已原路退款 ¥'.cls_order::yuan($o->pay_total) : '非微信支付订单，记为已退款，请线下退款 ¥'.cls_order::yuan($o->pay_total));
        $this->echo_json([],$res ? '订单已取消，已原路退款' : '订单已取消（非微信支付，请线下退款）');
    }

    /**
     * 催单「已处理」：消除订单的催单标记（is_remind=0），写订单日志；remark 可选，只记日志，顾客看不到
     */
    public function remind_reply()
    {
        $this->need('order/remind');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn($this->ownOrder($id),'订单不存在');
        $reply = $this->str('remark');
        $n = $this->db->update('order',"where id=$id and is_remind=1",['is_remind'=>0]);
        if(!$n){
            $this->fail('催单已处理');
        }
        $this->log($id,'催单已处理'.($reply!==''?'：'.$reply:''));
        $this->echo_json([],'已处理');
    }

    /**
     * 同意退款
     *  - 未分账的订单：只改状态，全额退款同时取消订单
     *  - 已完成分账的订单：必须选择承担方(bearer=store|agent)，从承担方余额扣回，见 cls_account::refundSettled()
     */
    public function refund_agree()
    {
        $this->need('order/refund');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn($this->ownOrder($id),'退款申请不存在或已处理');
        $o = $this->db->select_one('order',['id'=>$id],'id,refund_status,is_settled');
        if(!$o || (int)$o->refund_status !== 1){
            $this->fail('退款申请不存在或已处理');
        }
        if((int)$o->is_settled === 1){
            //扣承担方余额和原路退款在同一个事务里，微信没受理就回滚
            $err = inClass('account')->refundSettled($this->db,$id,$this->str('bearer',10),$this->admin()->username,fn($order)=>$this->wxRefund($order,'退款') !== false);
            $err === '' ? $this->echo_json([],'已同意退款，已原路退回') : $this->fail($err);
            return;
        }
        $o = $this->db->select_one('order',['id'=>$id],'id,order_no,pay_total,refund_amount,pay_type,transaction_id');
        if((int)$o->refund_amount <= 0 || (int)$o->refund_amount > (int)$o->pay_total){
            $this->fail('退款金额不正确(应大于 0 且不超过实付金额)');
        }
        //先退钱再改状态：微信没受理就不改，可以再点一次重试
        $res = $this->wxRefund($o,'退款');
        if($res === false){
            $this->fail('微信退款没有受理，请稍后重试');
        }
        $n = $this->db->update('order',"where id=$id and refund_status=1 and is_settled=0",
            'refund_status=2,status=case when refund_amount>=pay_total then 9 else status end,canceled_at=case when refund_amount>=pay_total then now() else canceled_at end,is_remind=case when refund_amount>=pay_total then 0 else is_remind end');
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,'同意退款'.($res ? '，已原路退款 ¥' : '（非微信支付，请线下退款）¥').cls_order::yuan($o->refund_amount));
        $this->echo_json([],$res ? '已同意退款，已原路退回' : '已同意退款（非微信支付，请线下退款）');
    }

    public function refund_reject()
    {
        $this->need('order/refund');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn($this->ownOrder($id),'退款申请不存在或已处理');
        $reason = $this->str('remark');
        if($reason === ''){
            $this->fail('请填写拒绝原因');
        }
        $n = $this->db->update('order',"where id=$id and refund_status=1",['refund_status'=>3,'refund_reply'=>mb_substr($reason,0,100)]);
        if(!$n){
            $this->fail('退款申请不存在或已处理');
        }
        $this->log($id,'拒绝退款：'.$reason);
        $this->echo_json([],'已拒绝退款');
    }

    /**
     * 订单列表(外卖/店内/跑腿共用视图 order/list)
     * 没传时间时默认近 $days 天，避免一次扫全表
     */
    private function orderList(string $type, string $preset, string $active, string $title, int $days = 7): void
    {
        $this->data->active = $active;
        $f = $this->filters(['status','pay_status','pay_type','time_by','start','end','store_id','school_id','deliveryer_id','kw','errand_from','print_fail']);
        $f['start'] = isset($f['start']) && $this->isDate($f['start']) ? $f['start'] : date('Y-m-d',strtotime('-'.$days.' days'));
        $f['end'] = isset($f['end']) && $this->isDate($f['end']) ? $f['end'] : date('Y-m-d');
        $timeCol = ($f['time_by'] ?? '') === 'finished' ? 'o.finished_at' : 'o.created_at';
        $where = 'where o.type='.$this->db->quote($type).$preset.' and '.$this->orderScope('o')
            ." and $timeCol >= ".$this->db->quote($f['start'])." and $timeCol < ".$this->db->quote($f['end']).'::date + 1';
        if(isset($f['status']) && ctype_digit($f['status']) && isset($this->dict->status[(int)$f['status']])){
            $where .= ' and o.status='.(int)$f['status'];
        }
        if(isset($f['errand_from']) && ctype_digit($f['errand_from']) && isset($this->dict->errandFrom[(int)$f['errand_from']])){
            $where .= ' and o.errand_from='.(int)$f['errand_from'];
        }
        $where .= match($f['pay_status'] ?? ''){
            '1'=>' and o.paid_at is not null',
            '0'=>' and o.paid_at is null',
            default=>'',
        };
        if(isset($f['pay_type']) && isset($this->dict->payType[$f['pay_type']])){
            $where .= ' and o.pay_type='.$this->db->quote($f['pay_type']);
        }
        foreach (['store_id'=>'shop_id','school_id'=>'school_id','deliveryer_id'=>'deliveryer_id'] as $k=>$col){
            if(!empty($f[$k]) && ctype_digit($f[$k])){
                $where .= " and o.$col=".(int)$f[$k];
            }
        }
        if(($f['print_fail'] ?? '') === '1'){
            $where .= ' and '.cls_order::PRINT_FAILED_SQL;
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $where .= " and (o.order_no ilike $like or o.contact_phone ilike $like or o.contact_name ilike $like)";
        }
        $list = $this->db->select_page('qd_order o left join qd_shop s on s.id=o.shop_id left join qd_deliveryer d on d.id=o.deliveryer_id',$where,
            'o.*,s.name as shop_name,d.realname as deliveryer_name','order by o.id desc',15);
        //一次查出本页订单的商品和骑手联打印情况
        $items = [];
        $prints = [];
        if($list){
            $ids = implode(',',array_map(fn($o)=>(int)$o->id,$list));
            foreach ($this->db->select('order_item',"where order_id in ($ids) order by id",'order_id,name,spec,price,count') as $g){
                $items[$g->order_id][] = $g;
            }
            foreach ($this->db->rows("select order_id,bool_or(status=1) as printed,bool_or(status in (0,2,3,4)) as pending,
                    max(error) filter (where status in (2,9)) as error
                    from qd_print_job where kind='rider' and order_id in ($ids) group by order_id") as $p){
                $prints[$p->order_id] = $p;
            }
        }
        $this->data->prints = $prints;
        //近 7 天小票打印失败（被自动拒单）的订单数，列表顶部标红提醒
        $this->data->printFailed = (int)($this->db->rows('select count(*) as n from qd_order o where o.type='.$this->db->quote($type)
            ." and o.created_at >= current_date - 7 and ".$this->orderScope('o').' and '.cls_order::PRINT_FAILED_SQL)[0]->n ?? 0);
        $this->data->list = $list;
        $this->data->items = $items;
        $this->data->type = $type;
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->schools = $this->db->select('school','where '.$this->agentWhere().' order by sort,id','id,name');
        $this->data->formAction = '/'.$GLOBALS['route']->class.'/'.$GLOBALS['route']->method;
        $this->data->today = $this->db->rows(
            'select count(*) filter (where status=4) as done, coalesce(sum(store_income) filter (where status=4),0) as income
             from qd_order o where o.type='.$this->db->quote($type).' and o.created_at >= current_date and '.$this->orderScope('o')
        )[0] ?? null;
        $this->page_view($title,'order/list');
    }

    /**
     * 按订单类型校验权限(外卖/店内/跑腿)，订单不存在直接 fail
     */
    private function orderPerm(int $id): void
    {
        $type = $this->ownOrder($id) ? $this->db->select_one('order',['id'=>$id],'type') : null;
        if(!$type){
            $this->fail('订单不存在');
        }
        $this->need($this->dict->typePerm[$type] ?? 'order/takeout');
    }

    /**
     * 通用状态流转：$from 是当前状态条件，$to 是 set 子句(都是代码里的常量)
     */
    private function changeStatus(string $from, string $to, string $logText): void
    {
        $this->mustPost();
        $id = $this->int('id');
        $this->orderPerm($id);
        $n = $this->db->update('order',"where id=$id and $from",$to);
        if(!$n){
            $this->fail('订单状态已变化，请刷新');
        }
        $this->log($id,$logText);
        $this->echo_json([],$logText);
    }

    /**
     * 微信原路退款，退款单号固定为「订单号R」(与顾客端 api、商户后台同号)，重复调用微信只退一次
     * @param object $o 需含 order_no、pay_total、refund_amount、pay_type、transaction_id
     * @param string $reason 显示在顾客的微信支付凭证里
     * @return bool|null true 已受理；false 没受理(网络、商户余额不足或支付没配置等)；null 不是微信支付的订单，需要线下退款
     */
    private function wxRefund(object $o, string $reason): ?bool
    {
        if(($o->pay_type ?? '') !== 'wechat' || (string)($o->transaction_id ?? '') === ''){
            return null;
        }
        $wxpay = inClass('wxpay');
        return $wxpay->enabled() && $wxpay->refund($o->order_no,(int)$o->pay_total,(int)$o->refund_amount,$reason);
    }

    private function log(int $orderId, string $content): void
    {
        $this->db->insert('order_log',['order_id'=>$orderId,'content'=>mb_substr($content,0,255),'operator'=>$this->admin()->username]);
    }
}
