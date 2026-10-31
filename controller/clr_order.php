<?php
/**
 * 订单接口
 * 2026-10-22
 */
class clr_order extends controller
{
    //每页订单数
    private const PAGE_SIZE = 10;
    //每个订单最多催单次数
    private const MAX_REMIND = 3;
    //订单列表的状态筛选：全部、待支付、进行中、已完成、已取消
    private const STATUS_FILTER = [
        'all'=>'',
        'unpaid'=>'and o.status=0',
        'doing'=>'and o.status in (1,2,3)',
        'done'=>'and o.status=4',
        'canceled'=>'and o.status=9',
    ];
    //状态编号与总后台一致：0待支付 1待接单 2已接单 3配送中 4已完成 9已取消
    private const STATUS_TEXT = [0=>'待支付',1=>'待接单',2=>'已接单',3=>'配送中',4=>'已完成',9=>'已取消'];
    //退款状态：0无 1申请中 2已退款 3已拒绝
    private const REFUND_TEXT = [1=>'退款申请中',2=>'已退款',3=>'退款被拒绝'];
    //顾客在商家接单前取消已付款的订单，直接全额退款时记的退款原因
    private const USER_CANCEL_REASON = '顾客在商家接单前取消订单';
    //订单送达后多久内还可以申请退款（小时）
    private const REFUND_HOURS = 24;

    private cls_wxpay $wxpay;

    public function __construct()
    {
        parent::__construct();
        inClass('qindian'); //加载 cls_qindian，下面用到它的静态方法
        $this->wxpay = inClass('wxpay');
        inClass('printer'); //加载 cls_printer，下面用到它的常量
        //先把超时未支付的订单取消，列表、详情、角标看到的都是最新状态
        $this->wxpay->expireUnpaid($this->db);
    }

    /**
     * 提交订单。金额全部以数据库中的菜品价格、配送费重新计算，不信任前端传来的金额
     * POST /order/create  请求头 X-Token
     * {
     *   "shopId": 1,
     *   "items": [{"id": 101, "count": 2}],
     *   "address": {"buildingId": 1, "floor": 3, "room": "302", "name": "张同学", "phone": "13800000000"},
     *   "deliveryTime": "now",   // 或 "18:30"：预约下单后最近的这个时间，商家休息中时只能预约
     *   "remark": ""
     * }
     * 返回 {"orderId": 订单号, "payTotal": 应付金额(分)}
     * 订单创建后为待支付，小程序接着调 /pay/prepay 发起微信支付
     */
    public function create(): void
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $uid = $this->requireUid();
        $input = json();
        if(!is_object($input)){
            $this->echo_error('参数错误');
        }
        $qindian = inClass('qindian');

        //商家
        $shopId = cls_qindian::toId($input->shopId ?? null);
        $shop = $shopId ? $qindian->shop($this->db,$shopId) : null;
        if(!$shop){
            $this->echo_error('商家不存在',404);
        }

        //菜品：同一菜品合并数量，每种 1~99 份
        $items = $input->items ?? null;
        if(!is_array($items) || !$items || count($items) > 50){
            $this->echo_error('请选择菜品');
        }
        $counts = [];
        foreach ($items as $item){
            $dishId = cls_qindian::toId($item->id ?? null);
            $count = $item->count ?? null;
            if(!$dishId || !is_int($count) || $count < 1 || $count > 99){
                $this->echo_error('菜品参数错误');
            }
            $counts[$dishId] = ($counts[$dishId] ?? 0) + $count;
        }
        $dishIds = implode(',',array_keys($counts)); //都是 toId() 校验过的整数
        //按实际售价（促销中的按促销价）计算，订单明细里记的也是实际售价
        $dishes = $this->db->select('dish d',"where d.shop_id=$shopId and d.status=1 and d.id in ($dishIds)",'d.id,d.name,'.cls_qindian::DISH_PRICE.' as price,d.free_delivery');
        if(count($dishes) !== count($counts)){
            $this->echo_error('部分菜品已下架，请返回重新选择');
        }
        $itemsTotal = 0;
        $orderItems = [];
        $allFreeDelivery = true; //全部是免配送费菜品才免配送费
        foreach ($dishes as $dish){
            $count = $counts[(int)$dish->id];
            if((int)$dish->free_delivery !== 1){
                $allFreeDelivery = false;
            }
            $itemsTotal += (int)$dish->price * $count;
            $orderItems[] = [
                'dish_id'=>(int)$dish->id,
                'name'=>$dish->name,
                'price'=>(int)$dish->price,
                'count'=>$count,
            ];
        }
        if($itemsTotal < $shop['minOrder']){
            $this->echo_error('未达到起送价');
        }

        //收货信息：宿舍楼必须属于商家所在学校
        $address = $input->address ?? null;
        if(!is_object($address)){
            $this->echo_error('请填写收货信息');
        }
        $buildingId = cls_qindian::toId($address->buildingId ?? null);
        $schoolId = $shop['schoolId'];
        $building = $buildingId ? $this->db->select_one('building',"where id=$buildingId and school_id=$schoolId and status=1",'id,name,floors') : null;
        if(!$building){
            $this->echo_error('请选择宿舍楼');
        }
        $floor = $address->floor ?? null;
        if(!is_int($floor) || $floor < 1 || $floor > (int)$building->floors){
            $this->echo_error('请选择楼层');
        }
        $room = cls_qindian::text($address->room ?? null,10);
        if(!$room){
            $this->echo_error('请填写房间号');
        }
        $name = cls_qindian::text($address->name ?? null,20);
        if(!$name){
            $this->echo_error('请填写联系人');
        }
        $phone = $address->phone ?? null;
        if(!is_string($phone) || !preg_match('/^1\d{10}$/',$phone)){
            $this->echo_error('请填写正确的手机号');
        }
        //商家休息中也可以下单，但只能预约营业时段内的送达时间
        $deliveryTime = $input->deliveryTime ?? 'now';
        if(!is_string($deliveryTime) || !preg_match('/^(now|([01]\d|2[0-3]):[0-5]\d)$/',$deliveryTime)){
            $this->echo_error('送达时间错误');
        }
        if($deliveryTime === 'now' && !$shop['isOpen']){
            $this->echo_error('商家休息中，请选择预约送达时间');
        }
        if($deliveryTime !== 'now' && !$qindian->inDeliveryPeriods($shop['businessPeriods'],$deliveryTime)){
            $this->echo_error('请选择营业时间内的送达时间');
        }
        $remark = cls_qindian::text($input->remark ?? '',50);
        if($remark === null){
            $this->echo_error('备注最多 50 个字');
        }

        //订单和明细在同一个事务里写入
        $deliveryFee = $allFreeDelivery ? 0 : $shop['deliveryFee'];
        $payTotal = $itemsTotal + $deliveryFee;
        $orderNo = date('YmdHis').$this->RandInt(6);
        $this->db->query('BEGIN');
        $ok = $this->db->insert('order',[
            'order_no'=>$orderNo,
            'user_id'=>$uid,
            'school_id'=>$schoolId,
            'shop_id'=>$shopId,
            'items_total'=>$itemsTotal,
            'delivery_fee'=>$deliveryFee,
            'pay_total'=>$payTotal,
            'building_id'=>(int)$building->id,
            'building_name'=>$building->name,
            'floor'=>$floor,
            'room'=>$room,
            'contact_name'=>$name,
            'contact_phone'=>$phone,
            'delivery_time'=>$deliveryTime,
            'remark'=>$remark,
        ]);
        $orderId = $this->db->getInsertId;
        foreach ($orderItems as $item){
            $ok = $ok && $this->db->insert('order_item',$item + ['order_id'=>$orderId]);
        }
        if(!$ok){
            $this->db->query('ROLLBACK');
            $this->echo_error('下单失败，请重试',500);
        }
        $this->db->query('COMMIT');
        //备注即口味偏好，保存到用户资料，下次下单默认填入；清空了也照样保存
        $this->db->update('user',['id'=>$uid],['taste'=>$remark]);

        $this->echo_json([
            'orderId'=>$orderNo,
            'payTotal'=>$payTotal,
        ]);
    }

    /**
     * 我的订单列表，按下单时间倒序
     * GET /order/list?status=all|unpaid|doing|done|canceled&page=1
     * 返回 {"list": [...], "hasMore": true}
     */
    public function list(): void
    {
        $uid = $this->requireUid();
        $filter = self::STATUS_FILTER[get('status') ?? 'all'] ?? null;
        if($filter === null){
            $this->echo_error('参数错误');
        }
        $page = cls_qindian::toId(get('page') ?? '1') ?? 1;
        $offset = ($page - 1) * self::PAGE_SIZE;
        //多取一条判断是否还有下一页
        $limit = self::PAGE_SIZE + 1;
        $rows = $this->db->fetch_object($this->db->query('select '.self::ORDER_FIELDS.' from '.$this->orderFrom()
            ." where o.user_id=$uid and o.type='takeout' $filter order by o.created_at desc,o.id desc limit $limit offset $offset"));
        $hasMore = count($rows) > self::PAGE_SIZE;
        $rows = array_slice($rows,0,self::PAGE_SIZE);
        $items = $this->itemsByOrder(array_map(fn($row)=>(int)$row->id,$rows));
        $this->echo_json([
            'list'=>array_map(fn($row)=>$this->formatOrder($row,$items[(int)$row->id] ?? []),$rows),
            'hasMore'=>$hasMore,
        ]);
    }

    /**
     * 订单详情
     * GET /order/detail?orderNo=订单号
     */
    public function detail(): void
    {
        $order = $this->findOrder(get('orderNo'));
        $this->echo_json($this->formatOrder($order,$this->itemsByOrder([(int)$order->id])[(int)$order->id] ?? [],true));
    }

    /**
     * 各状态订单数，会员中心的订单入口显示角标用
     * GET /order/summary
     * 返回 {"unpaid": 待支付数, "doing": 进行中数}
     */
    public function summary(): void
    {
        $uid = $this->requireUid();
        $row = $this->db->fetch_object($this->db->query('select count(*) filter (where status=0) as unpaid,count(*) filter (where status in (1,2,3)) as doing from '
            .$this->db->tablePre."order where user_id=$uid and type='takeout'"))[0] ?? null;
        $this->echo_json([
            'unpaid'=>(int)($row->unpaid ?? 0),
            'doing'=>(int)($row->doing ?? 0),
        ]);
    }

    /**
     * 首页的订单状态条：最近 24 小时内下的、还没结束的订单（待支付到配送中），最新的在前，最多 3 个
     * 还没接入支付，待支付的订单会一直留着，所以只看 24 小时内的
     * GET /order/active
     * 返回 {"list": [...列表格式], "count": 进行中的订单数}
     */
    public function active(): void
    {
        $uid = $this->requireUid();
        $where = "o.user_id=$uid and o.type='takeout' and o.status in (0,1,2,3) and o.created_at > now() - interval '24 hours'";
        $rows = $this->db->fetch_object($this->db->query('select '.self::ORDER_FIELDS.' from '.$this->orderFrom()
            ." where $where order by o.created_at desc,o.id desc limit 3"));
        $count = (int)$this->db->fetch_object($this->db->query('select count(*) as n from '.$this->orderFrom()." where $where"))[0]->n;
        $items = $this->itemsByOrder(array_map(fn($row)=>(int)$row->id,$rows));
        $this->echo_json([
            'list'=>array_map(fn($row)=>$this->formatOrder($row,$items[(int)$row->id] ?? []),$rows),
            'count'=>$count,
        ]);
    }

    //首页「你常吃的」最多显示的菜品数（一行 4 个）
    private const MAX_FREQUENT = 4;

    /**
     * 首页「你常吃的」：当前用户在本校付过款、没被取消的订单里点过的菜品，按点过的订单数从多到少，一样多时最近点的在前
     * 只返回现在还能点的（菜品上架、分类启用、商家可见）
     * GET /order/frequent?school_id=1
     * 返回 cls_qindian::dishCards() 的格式，另加 times（点过的订单数）
     */
    public function frequent(): void
    {
        $uid = $this->requireUid();
        $schoolId = cls_qindian::toId(get('school_id'));
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        $pre = $this->db->tablePre;
        $rows = $this->db->fetch_object($this->db->query("select i.dish_id,count(distinct o.id) as times from {$pre}order_item i "
            ."join {$pre}order o on o.id=i.order_id where o.user_id=$uid and o.type='takeout' and o.paid_at is not null and o.status<>9 "
            ."group by i.dish_id order by times desc,max(o.created_at) desc limit 50"));
        $times = array_column(array_map(fn($row)=>['id'=>(int)$row->dish_id,'times'=>(int)$row->times],$rows),'times','id');
        $cards = [];
        if($times){
            $qindian = inClass('qindian');
            $cards = $qindian->dishCards($this->db,$qindian->shops($this->db,"and s.school_id=$schoolId"),'and d.id in ('.implode(',',array_keys($times)).')');
        }
        $rank = array_flip(array_keys($times));
        usort($cards,fn($a,$b)=>$rank[$a['dishId']] <=> $rank[$b['dishId']]);
        $cards = array_slice($cards,0,self::MAX_FREQUENT);
        $this->echo_json(array_map(fn($card)=>$card + ['times'=>$times[$card['dishId']]],$cards));
    }

    /**
     * 取消订单
     * - 还没付款的（待支付，或待接单但没有付款记录）：直接取消，微信那边也关单
     * - 已付款、商家还没接单的：取消并全额原路退款，没打出来的小票作废；微信没受理的留在总后台「退款单」里处理
     * 商家接单后不能取消，只能申请退款（refund()）
     * POST /order/cancel  {"orderNo": "订单号"}
     * 返回 {"refunded": 是否已经原路退款}
     */
    public function cancel(): void
    {
        $order = $this->findOrder(json()->orderNo ?? null,true);
        $n = $this->db->update('order',"where id=$order->id and (status=0 or (status=1 and paid_at is null))",
            ['status'=>9,'canceled_at'=>date('c')]);
        if($n === 1){
            //微信那边也关单，取消后就付不了款了
            if($this->wxpay->enabled()){
                $this->wxpay->close($order->order_no);
            }
            $this->echo_json(['refunded'=>false]);
            return;
        }
        //已付款待接单：带 status=1 条件，和打印机自动接单、商家手动接单同时发生时只有一边成功
        $pre = $this->db->tablePre;
        $res = $this->db->query("update {$pre}order set status=9,is_remind=0,canceled_at=now(),refund_status=1,refund_amount=pay_total,"
            ."refund_reason='".self::USER_CANCEL_REASON."' where id=$order->id and status=1 and paid_at is not null and refund_status=0");
        if(!$res || pg_affected_rows($res) !== 1){
            $this->echo_error('商家已接单，不能直接取消，可以申请退款');
        }
        $this->db->query("update {$pre}print_job set status=9,error='订单已取消',updated_at=now() where order_id=$order->id and status in (0,2,3,4)");
        $this->db->insert('order_log',['order_id'=>(int)$order->id,'content'=>'顾客在商家接单前取消订单，全额退款','operator'=>'顾客']);
        $refunded = false;
        if(($order->pay_type ?? '') === 'wechat' && ($order->transaction_id ?? '') !== '' && $this->wxpay->enabled()
            && $this->wxpay->refund($order->order_no,(int)$order->pay_total,(int)$order->pay_total,'顾客取消订单')){
            $refunded = $this->db->update('order',"where id=$order->id and refund_status=1",['refund_status'=>2]) === 1;
            $this->db->insert('order_log',['order_id'=>(int)$order->id,'content'=>'已原路退款 ¥'.number_format((int)$order->pay_total / 100,2,'.',''),'operator'=>'系统']);
        }
        $this->echo_json(['refunded'=>$refunded]);
    }

    /**
     * 申请退款：商家已接单、配送中，或送达 REFUND_HOURS 小时内的已付款订单，每单只能申请一次
     * 记为「退款申请中」（全额），由总后台「退款单」同意（原路退款）或拒绝
     * POST /order/refund  {"orderNo": "订单号", "reason": "退款原因"}
     */
    public function refund(): void
    {
        $input = json();
        $order = $this->findOrder($input->orderNo ?? null,true);
        if(!$this->canRefund($order)){
            $this->echo_error('订单当前状态不能申请退款');
        }
        $reason = cls_qindian::text($input->reason ?? null,100);
        if(!$reason){
            $this->echo_error('请填写退款原因（100 字以内）');
        }
        $n = $this->db->update('order',"where id=$order->id and status in (2,3,4) and paid_at is not null and refund_status=0",
            ['refund_status'=>1,'refund_amount'=>(int)$order->pay_total,'refund_reason'=>'顾客申请：'.$reason]);
        if($n !== 1){
            $this->echo_error('订单当前状态不能申请退款');
        }
        $this->db->insert('order_log',['order_id'=>(int)$order->id,'content'=>'顾客申请退款：'.$reason,'operator'=>'顾客']);
        $this->echo_json(null);
    }

    /**
     * 评价订单：已完成的订单，每单一次；写入总后台「用户评价」（qd_comment），默认审核通过
     * POST /order/comment  {"orderNo": "订单号", "score": 1-5, "goodsScore": 1-5, "deliveryScore": 1-5, "content": "评价内容"}
     */
    public function comment(): void
    {
        $input = json();
        $order = $this->findOrder($input->orderNo ?? null,true);
        if((int)$order->status !== 4){
            $this->echo_error('订单送达后才能评价');
        }
        if(isset($order->cm_score)){
            $this->echo_error('这个订单已经评价过了');
        }
        $scores = [];
        foreach (['score'=>'score','goods_score'=>'goodsScore','delivery_score'=>'deliveryScore'] as $field=>$key){
            $val = $input->$key ?? null;
            if(!is_int($val) || $val < 1 || $val > 5){
                $this->echo_error('请给每一项打分');
            }
            $scores[$field] = $val;
        }
        $content = cls_qindian::text($input->content ?? '',500);
        if($content === null){
            $this->echo_error('评价内容不能超过 500 字');
        }
        $this->db->insert('comment',$scores + [
            'order_id'=>(int)$order->id,
            'store_id'=>(int)$order->shop_id,
            'deliveryer_id'=>(int)$order->deliveryer_id,
            'mobile'=>(string)$order->contact_phone,
            'content'=>$content,
            'status'=>1,
        ]);
        $this->echo_json(null);
    }

    /**
     * 订单状态通知用的订阅消息模板 id（最多 3 个），小程序提交订单时请用户授权；没配置时为空数组
     * GET /order/templates
     */
    public function templates(): void
    {
        $this->echo_json(inClass('notice')->templateIds());
    }

    /**
     * 能否申请退款：已付款、没申请过，商家已接单、配送中，或送达 REFUND_HOURS 小时内
     * @param object $order ORDER_FIELDS 查询结果
     * @return bool
     */
    private function canRefund(object $order): bool
    {
        $status = (int)$order->status;
        return $order->paid === 't' && (int)$order->refund_status === 0
            && (in_array($status,[2,3],true) || ($status === 4 && (int)($order->finished_ts ?? 0) > time() - self::REFUND_HOURS * 3600));
    }

    /**
     * 催单：商家接单前后、配送中都可以催，每单最多 MAX_REMIND 次；总后台按 is_remind 提醒
     * POST /order/remind  {"orderNo": "订单号"}
     */
    public function remind(): void
    {
        $order = $this->findOrder(json()->orderNo ?? null,true);
        if(!in_array((int)$order->status,[1,2,3],true)){
            $this->echo_error('订单当前状态不能催单');
        }
        if((int)$order->remind_count >= self::MAX_REMIND){
            $this->echo_error('已经催过了，商家正在加急处理');
        }
        $this->db->query('update '.$this->db->tablePre."order set is_remind=1,remind_count=remind_count+1 where id=$order->id and status in (1,2,3)");
        $this->echo_json(null);
    }

    //订单查询字段（o=qd_order、s=qd_shop、x=qd_store、d=qd_deliveryer）
    private const ORDER_FIELDS = "o.id,o.order_no,o.shop_id,s.name as shop_name,coalesce(nullif(s.logo_thumb,''),s.logo) as shop_logo,x.phone as shop_phone,"
        ."o.items_total,o.delivery_fee,o.pay_total,o.building_name,o.floor,o.room,o.contact_name,o.contact_phone,o.delivery_time,o.remark,"
        ."o.status,o.deliveryer_id,o.refund_status,o.refund_amount,o.refund_reason,o.remind_count,o.paid_at is not null as paid,"
        ."extract(epoch from o.created_at)::bigint as created_ts,d.realname as rider_name,d.mobile as rider_phone,"
        ."to_char(o.created_at,'YYYY-MM-DD HH24:MI') as created_at,to_char(o.paid_at,'YYYY-MM-DD HH24:MI') as paid_at,"
        ."to_char(o.accepted_at,'YYYY-MM-DD HH24:MI') as accepted_at,to_char(o.picked_at,'YYYY-MM-DD HH24:MI') as picked_at,"
        ."to_char(o.finished_at,'YYYY-MM-DD HH24:MI') as finished_at,to_char(o.canceled_at,'YYYY-MM-DD HH24:MI') as canceled_at,"
        ."o.pay_type,o.transaction_id,extract(epoch from o.finished_at)::bigint as finished_ts,"
        ."cm.score as cm_score,cm.goods_score as cm_goods_score,cm.delivery_score as cm_delivery_score,cm.content as cm_content,cm.reply as cm_reply";

    private function orderFrom(): string
    {
        $pre = $this->db->tablePre;
        return "{$pre}order o join {$pre}shop s on s.id=o.shop_id left join {$pre}store x on x.id=o.shop_id left join {$pre}deliveryer d on d.id=o.deliveryer_id and o.deliveryer_id>0"
            ." left join lateral (select score,goods_score,delivery_score,content,reply from {$pre}comment where order_id=o.id order by id limit 1) cm on true";
    }

    /**
     * 当前用户的订单，找不到直接输出错误
     * @param mixed $orderNo
     * @param bool $post 是否要求 POST（改订单状态的操作）
     * @return object ORDER_FIELDS 查询结果
     */
    private function findOrder(mixed $orderNo, bool $post = false): object
    {
        if($post && $_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $uid = $this->requireUid();
        if(!is_string($orderNo) || !preg_match('/^\d{1,32}$/',$orderNo)){
            $this->echo_error('参数错误');
        }
        //order_no 已校验为纯数字
        $order = $this->db->fetch_object($this->db->query('select '.self::ORDER_FIELDS.' from '.$this->orderFrom()
            ." where o.order_no='$orderNo' and o.user_id=$uid"))[0] ?? null;
        if(!$order){
            $this->echo_error('订单不存在',404);
        }
        return $order;
    }

    /**
     * 订单明细，按订单 id 分组
     * @param int[] $orderIds
     * @return array
     */
    private function itemsByOrder(array $orderIds): array
    {
        if(!$orderIds){
            return [];
        }
        $ids = implode(',',$orderIds); //都是整数
        $group = [];
        foreach ($this->db->select('order_item',"where order_id in ($ids) order by id",'order_id,dish_id,name,price,count') as $row){
            $group[(int)$row->order_id][] = [
                'dishId'=>(int)$row->dish_id,
                'name'=>$row->name,
                'price'=>(int)$row->price,
                'count'=>(int)$row->count,
            ];
        }
        return $group;
    }

    /**
     * 订单输出格式，金额单位为分
     * @param object $order ORDER_FIELDS 查询结果
     * @param array $items 订单明细
     * @param bool $detail 是否输出详情页才用到的字段
     * @return array
     */
    private function formatOrder(object $order, array $items, bool $detail = false): array
    {
        $status = (int)$order->status;
        $paid = $order->paid === 't';
        //小票打印失败被自动拒单的（见 cls_printer::reject()）
        $rejected = $status === 9 && $order->refund_reason === cls_printer::REJECT_REASON;
        $data = [
            'orderNo'=>$order->order_no,
            'shopId'=>(int)$order->shop_id,
            'shopName'=>$order->shop_name,
            'shopLogo'=>$order->shop_logo ?? '',
            'items'=>$items,
            'itemCount'=>array_sum(array_column($items,'count')),
            'payTotal'=>(int)$order->pay_total,
            'status'=>$status,
            'paid'=>$paid,
            //已接单并且骑手已接到单（指派或抢单）时显示「骑手取餐中」，与配送端联动
            'statusText'=>$rejected ? '商家已拒单' : ($status === 2 && (int)$order->deliveryer_id > 0 ? '骑手取餐中' : (self::STATUS_TEXT[$status] ?? '处理中')),
            'refundText'=>self::REFUND_TEXT[(int)$order->refund_status] ?? '',
            'createdAt'=>$order->created_at,
            'deliveryTime'=>$order->delivery_time,
            //可以进行的操作
            'canPay'=>$status === 0 && $this->wxpay->enabled(),
            //待接单的已付款订单取消时全额退款（cancel()）
            'canCancel'=>$status === 0 || ($status === 1 && (!$paid || (int)$order->refund_status === 0)),
            'canRemind'=>in_array($status,[1,2,3],true) && (int)$order->remind_count < self::MAX_REMIND,
            'canRefund'=>$this->canRefund($order),
            'canComment'=>$status === 4 && !isset($order->cm_score),
        ];
        if($detail){
            $data += [
                'statusHint'=>$rejected ? '商家暂时无法接单，订单已取消，支付金额将原路退回' : $this->statusHint($status,(int)$order->deliveryer_id > 0,(int)$order->created_ts),
                'itemsTotal'=>(int)$order->items_total,
                'deliveryFee'=>(int)$order->delivery_fee,
                'refundAmount'=>(int)$order->refund_amount,
                'shopPhone'=>$order->shop_phone ?? '',
                'address'=>[
                    'buildingName'=>$order->building_name,
                    'floor'=>(int)$order->floor,
                    'room'=>$order->room,
                    'name'=>$order->contact_name,
                    'phone'=>$order->contact_phone,
                ],
                'remark'=>$order->remark ?? '',
                //骑手：配送端抢单或后台指派后才有；送达、取消后不再显示电话
                'rider'=>(int)$order->deliveryer_id > 0 && $order->rider_name !== null ? [
                    'name'=>$order->rider_name,
                    'phone'=>in_array($status,[2,3],true) ? (string)$order->rider_phone : '',
                ] : null,
                'remindCount'=>(int)$order->remind_count,
                //顾客自己的评价和商家回复，没评价时为 null
                //查询结果里 NULL 和空字符串的字段不会设置，所以都用 ?? 取
                'comment'=>!isset($order->cm_score) ? null : [
                    'score'=>(int)$order->cm_score,
                    'goodsScore'=>(int)($order->cm_goods_score ?? 0),
                    'deliveryScore'=>(int)($order->cm_delivery_score ?? 0),
                    'content'=>(string)($order->cm_content ?? ''),
                    'reply'=>(string)($order->cm_reply ?? ''),
                ],
                //订单进度，没有发生的节点为 null
                'times'=>[
                    'created'=>$order->created_at,
                    'paid'=>$order->paid_at,
                    'accepted'=>$order->accepted_at,
                    'picked'=>$order->picked_at,
                    'finished'=>$order->finished_at,
                    'canceled'=>$order->canceled_at,
                ],
            ];
        }
        return $data;
    }

    /**
     * 订单详情页状态下方的说明文字
     * @param int $status
     * @param bool $hasDeliveryer 是否已指派配送员
     * @param int $createdTs 下单时间戳，用来算支付截止时间
     * @return string
     */
    private function statusHint(int $status, bool $hasDeliveryer, int $createdTs): string
    {
        return match($status){
            0=>$this->wxpay->enabled()
                ? '请在 '.date('H:i',$createdTs + $this->wxpay->unpaidMinutes() * 60).' 前完成支付，超时订单将自动取消'
                : '订单已提交，在线支付即将开通，请留意商家确认',
            1=>'等待商家接单',
            2=>$hasDeliveryer ? '骑手已接单，正在赶往商家取餐' : '商家已接单，正在备餐',
            3=>'骑手已取餐，正在送餐，请保持电话畅通',
            4=>'订单已送达，祝您用餐愉快',
            9=>'订单已取消',
            default=>'',
        };
    }

    /**
     * 当前登录用户 id，没登录直接输出 401
     * @return int
     */
    private function requireUid(): int
    {
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        return $uid;
    }
}
