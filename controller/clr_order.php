<?php
/**
 * 订单管理：本店已付款的外卖订单(qd_order，shop_id = 店铺 id)，查看、接单、拒单
 * 状态与顾客端一致：1待接单 2已接单(已指派配送员显示待取货) 3配送中 4已完成 9已取消；0待支付的商户看不到
 * 骑手联小票打出来会自动接单(../api 的 cls_printer)，所有状态变更都带当前状态条件，和自动接单、平台操作同时发生也不会冲突
 * 拒单 = 取消 + 全额原路退款(微信支付)，退款没受理的保持「退款申请中」由平台处理
 * 金额单位分
 * 2026-10-25
 */
class clr_order extends controller
{
    private int $sid;
    //列表页签 => [标题, 条件]
    private array $tabs = [
        'new'=>['待接单','o.status=1'],
        'doing'=>['进行中','o.status in (2,3)'],
        'done'=>['已完成','o.status=4'],
        'cancel'=>['已取消','o.status=9'],
        'all'=>['全部','o.status<>0'],
    ];
    private array $status = [1=>'待接单',2=>'已接单',3=>'配送中',4=>'已完成',9=>'已取消'];
    private array $refund = [0=>'',1=>'退款申请中',2=>'已退款',3=>'退款已拒绝'];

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
        $t = is_string(get('t')) && isset($this->tabs[get('t')]) ? get('t') : 'new';
        $where = "where o.shop_id=$this->sid and o.paid_at is not null and ".$this->tabs[$t][1];
        $this->data->list = $this->db->select_page('qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id',$where,
            'o.id,o.order_no,o.serial_no,o.status,o.pay_total,o.building_name,o.floor,o.room,o.delivery_time,o.delivery_at,o.remark,o.paid_at,o.deliveryer_id,o.refund_status,o.is_remind,d.realname as deliveryer_name',
            $t === 'new' ? 'order by o.id' : 'order by o.id desc',20);
        $items = $this->items(array_map(fn($o)=>(int)$o->id,$this->data->list));
        foreach ($this->data->list as $o){
            $o->items = $items[(int)$o->id] ?? [];
        }
        $this->data->t = $t;
        $this->data->tabs = $this->tabs;
        $this->data->counts = $this->db->rows("select count(*) filter (where status=1) as new,count(*) filter (where status in (2,3)) as doing
            from qd_order where shop_id=$this->sid and paid_at is not null")[0];
        $this->page_view('订单');
    }

    public function detail()
    {
        $o = $this->order((int)get('id'));
        if(!$o){
            $this->not404();
        }
        $this->data->o = $o;
        $this->data->items = $this->items([(int)$o->id])[(int)$o->id] ?? [];
        $this->data->logs = $this->db->select('order_log','where order_id='.(int)$o->id.' order by id desc','content,operator,created_at');
        $this->data->back = '/order?t='.match((int)$o->status){1=>'new',2,3=>'doing',4=>'done',default=>'cancel'};
        $this->page_view('订单 #'.($o->serial_no ?: $o->id));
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
     * 本店的一个已付款订单(含配送员姓名)，不是本店的返回 null
     */
    private function order(int $id): ?object
    {
        if($id <= 0){
            return null;
        }
        return $this->db->rows("select o.*,d.realname as deliveryer_name,d.mobile as deliveryer_mobile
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
        foreach ($this->db->select('order_item','where order_id in ('.implode(',',$ids).') order by id','order_id,name,spec,price,count') as $i){
            $group[(int)$i->order_id][] = $i;
        }
        return $group;
    }

    private function log(int $orderId, string $content): void
    {
        $u = $this->data->user;
        $this->db->insert('order_log',['order_id'=>$orderId,'content'=>mb_substr($content,0,255),'operator'=>mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50)]);
    }
}
