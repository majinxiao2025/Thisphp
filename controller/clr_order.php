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
    //到店自取的订单状态文字和说明（没有骑手，商户确认顾客取餐后完成）
    private const PICKUP_STATUS_TEXT = [2=>'备餐中',4=>'已取餐'];
    private const PICKUP_HINT = [1=>'等待商家接单，接单后凭取餐号到店取餐',2=>'商家正在备餐，请凭取餐号到店取餐',4=>'已取餐，祝您用餐愉快'];
    //扫桌码点的堂食单（type=dinein，2026-11-20）：没有骑手，商家上齐菜后在商户后台点「已上餐」完成
    private const DINEIN_STATUS_TEXT = [2=>'备餐中',4=>'已上餐'];
    private const DINEIN_HINT = [1=>'等待商家接单，接单后马上备餐',2=>'商家正在备餐，请在座位上稍候',4=>'菜已上齐，祝您用餐愉快'];
    //顾客端能看到的订单种类：外卖（含到店自取）和堂食
    private const USER_TYPES = "('takeout','dinein')";
    //退款状态：0无 1申请中 2已退款 3已拒绝
    private const REFUND_TEXT = [1=>'退款申请中',2=>'已退款',3=>'退款被拒绝'];
    //顾客在商家接单前取消已付款的订单，直接全额退款时记的退款原因
    private const USER_CANCEL_REASON = '顾客在商家接单前取消订单';
    //付款后这么多秒内，商家已接单（打印机出单自动接单）的也可以直接取消、全额退款，不用申请；这段时间里不发订单通知（见 cls_notice）
    public const FREE_CANCEL_SECONDS = 60; //2026-11-16 由 2 分钟改为 1 分钟
    //付款后 FREE_CANCEL_SECONDS 秒内取消已接单的订单时记的退款原因
    private const QUICK_CANCEL_REASON = '顾客付款后 1 分钟内取消订单';
    //订单送达后多久内还可以申请退款（小时）
    private const REFUND_HOURS = 24;
    //投诉对象
    private const COMPLAINT_TARGETS = ['shop'=>'商家','rider'=>'骑手','platform'=>'平台'];
    //每单最多投诉几次
    private const MAX_COMPLAINTS = 3;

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
     * 提交订单。金额全部以数据库中的菜品价格、规格加价、配送费、满减和红包重新计算，不信任前端传来的金额
     * POST /order/create  请求头 X-Token
     * {
     *   "shopId": 1,
     *   "items": [{"id": 101, "count": 2, "specs": [{"group": "份量", "items": ["大份"]}, {"group": "加料", "items": ["加蛋", "加肠"]}]}],
     *   "takeType": "delivery",  // 或 "pickup" 到店自取（商家开通了才行，不收配送费、不要求起送价）；或 "dinein" 扫桌码堂食（2026-11-20）
     *   "tableId": 12,           // 堂食时：桌码里的桌台 id（cls_qindian::dineinTable()），不收配送费和餐盒费、不要求起送价、不要收货信息、只能立即下单
     *   "address": {"buildingId": 1, "floor": 3, "room": "302", "name": "张同学", "phone": "13800000000"},  // 外卖配送时
     *   "contact": {"name": "张同学", "phone": "13800000000"},  // 到店自取时
     *   "deliveryTime": "now",   // 或 "18:30"：预约下单后最近的这个时间（自取时为取餐时间），商家休息中时只能预约
     *   "couponId": 0,           // 要用的红包（qd_user_coupon.id），不用传 0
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
        //平台总后台封禁的顾客不能下单（qd_user.status=0，见 platform/sql/batch1_platform.sql）2026-11-17
        if((string)$this->db->select_one('user',['id'=>$uid],'status') === '0'){
            $this->echo_error('账号已被限制下单，如有疑问请联系客服',403);
        }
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
        $pickup = ($input->takeType ?? 'delivery') === 'pickup';
        if($pickup && !$shop['pickup']){
            $this->echo_error('这家店暂不支持到店自取');
        }
        //扫桌码堂食：桌台要属于这家店，并且平台、代理、商户都开通了（2026-11-20）
        $dine = ($input->takeType ?? '') === 'dinein';
        $table = null;
        if($dine){
            $table = cls_qindian::dineinTable($this->db,$input->tableId ?? null);
            if(!$table['ok'] || $table['shopId'] !== $shopId){
                $this->echo_error($table['ok'] ? '桌码和商家不一致，请重新扫码' : $table['msg']);
            }
            if(!$shop['isOpen']){
                $this->echo_error('商家休息中，暂时不能扫码点餐');
            }
        }
        //平台直签商户（2026-11-21）只做扫桌码堂食
        if(!$dine && $shop['direct']){
            $this->echo_error('这家店只支持到店扫桌码点餐');
        }
        //外卖停止配送（2026-11-30，代理后台关了或配送员都休息了）：不能下外卖单，自取、堂食照常
        if(!$dine && !$pickup && $shop['deliveryStopped']){
            $this->echo_error($shop['deliveryStoppedText'].'，'.($shop['pickup'] ? '可以选择到店自取' : '暂时不能下单'));
        }
        //不用配送的单：到店自取、堂食
        $noDelivery = $pickup || $dine;

        //菜品：每行 1~99 份，同一菜品选了同样规格的合并
        $items = $input->items ?? null;
        if(!is_array($items) || !$items || count($items) > 50){
            $this->echo_error('请选择菜品');
        }
        $dishIds = [];
        foreach ($items as $item){
            $dishId = cls_qindian::toId($item->id ?? null);
            $count = $item->count ?? null;
            if(!$dishId || !is_int($count) || $count < 1 || $count > 99){
                $this->echo_error('菜品参数错误');
            }
            $dishIds[$dishId] = true;
        }
        //按实际售价（促销中的按促销价）计算，订单明细里记的是加上规格加价后的单价
        $dishes = [];
        foreach ($this->db->select('dish d',"where d.shop_id=$shopId and ".cls_qindian::DISH_VISIBLE." and d.id in (".implode(',',array_keys($dishIds)).')',
            'd.id,d.category_id,d.name,d.combo,'.cls_qindian::DISH_PRICE.' as price,d.free_delivery,d.options,d.daily_limit,d.box_fee,'
            .'d.min_buy,d.max_buy,d.not_alone,d.sale_periods,('.cls_qindian::DISH_SOLD_OUT.') as sold_out') as $dish){
            $dishes[(int)$dish->id] = $dish;
        }
        if(count($dishes) !== count($dishIds)){
            $this->echo_error('部分菜品已下架，请返回重新选择');
        }
        $lines = [];
        $dishCounts = [];
        $allFreeDelivery = true; //全部是免配送费菜品才免配送费
        foreach ($items as $item){
            $dish = $dishes[(int)$item->id];
            if(($dish->sold_out ?? 'f') === 't'){
                $this->echo_error($dish->name.' 今天已售罄，请返回重新选择');
            }
            [$spec,$extra] = $this->pickSpecs($dish,$item->specs ?? []);
            $key = $dish->id.'|'.$spec;
            $price = (int)$dish->price + $extra;
            //combo：套餐内容的快照，JSON 文本 [{"name":"可乐","count":1}]，不是套餐的为空串（batch34/35），小票和后台订单详情显示
            $combo = cls_qindian::comboItems($dish->combo ?? '');
            $lines[$key] ??= ['dish_id'=>(int)$dish->id,'name'=>$dish->name,'spec'=>$spec,'combo'=>$combo ? json_encode($combo,JSON_UNESCAPED_UNICODE) : '','price'=>$price,'count'=>0];
            $lines[$key]['count'] += $item->count;
            if($lines[$key]['count'] > 99){
                $this->echo_error('每种菜品最多 99 份');
            }
            $dishCounts[(int)$dish->id] = ($dishCounts[(int)$dish->id] ?? 0) + $item->count;
            if((int)$dish->free_delivery !== 1){
                $allFreeDelivery = false;
            }
        }
        //下单限制（batch28）：可售时间段、几份起购、每单限购（同一道菜各规格合计）；单点不送的菜不能只点它们
        $allNotAlone = true;
        foreach ($dishCounts as $id=>$n){
            $dish = $dishes[$id];
            $periods = cls_qindian::salePeriods($dish->sale_periods ?? []);
            if(!cls_qindian::onSale($periods)){
                $this->echo_error($dish->name.' 只在 '.implode('、',array_map(fn($p)=>$p['start'].'-'.$p['end'],$periods)).' 供应，请返回重新选择');
            }
            if($n < (int)$dish->min_buy){
                $this->echo_error($dish->name.' '.(int)$dish->min_buy.' 份起购');
            }
            if((int)$dish->max_buy > 0 && $n > (int)$dish->max_buy){
                $this->echo_error($dish->name.' 每单限购 '.(int)$dish->max_buy.' 份');
            }
            $allNotAlone = $allNotAlone && (int)$dish->not_alone === 1;
        }
        if($allNotAlone){
            $this->echo_error(implode('、',array_map(fn($id)=>$dishes[$id]->name,array_keys($dishCounts))).' 单点不送，请再选点别的菜');
        }
        //必点分类（商户后台设置，如麻辣烫店的番茄麻辣烫、麻辣拌、麻辣烫）：勾了必点的分类算一组，至少从其中一个选一份收钱的菜（0 元的说明类菜品不算）；
        //必点分类里没有能卖的菜（都下架、售罄或今天限量卖完）时不要求
        $pickedCategories = [];
        foreach ($lines as $line){
            //单价含规格加价，与小程序菜单页的判断一致
            if($line['price'] > 0){
                $pickedCategories[(int)$dishes[$line['dish_id']]->category_id] = true;
            }
        }
        $pre = $this->db->tablePre;
        $required = $this->db->fetch_object($this->db->query("select c.id,c.name,d.id as dish_id,d.daily_limit from {$pre}category c "
            ."join {$pre}dish d on d.category_id=c.id and ".cls_qindian::DISH_VISIBLE." and ".cls_qindian::DISH_PRICE." > 0 and not (".cls_qindian::DISH_SOLD_OUT.") "
            ."where c.shop_id=$shopId and c.status=1 and c.required=1 order by c.sort,c.id"));
        $sold = $required ? $qindian->soldToday($this->db,$shopId) : [];
        $requiredNames = [];
        $picked = false;
        $available = false;
        foreach ($required as $row){
            $requiredNames[(int)$row->id] = $row->name;
            $picked = $picked || !empty($pickedCategories[(int)$row->id]);
            if((int)$row->daily_limit > 0 && ($sold[(int)$row->dish_id] ?? 0) >= (int)$row->daily_limit){
                continue;
            }
            $available = true;
        }
        if($available && !$picked){
            $this->echo_error('请选择必点项：'.implode('、',array_unique($requiredNames)).'（选一份）');
        }
        $itemsTotal = 0;
        foreach ($lines as $line){
            $itemsTotal += $line['price'] * $line['count'];
        }
        if(!$noDelivery && $itemsTotal < $shop['minOrder']){
            $this->echo_error('未达到起送价');
        }
        //餐盒费按份收：菜品设了餐盒费的按菜品的，没设（null）的按商家的；菜品设 0、0 元的菜（单价含规格加价）不收；
        //到店自取不收；不算进起送价、满减和红包门槛（batch27）
        //商家设了 boxFreeCount=N 的：前 N 份合起来只收一份，超出的每份照收（batch33，见 cls_qindian::boxCharges()）
        $boxCharges = [];
        if(!$noDelivery){
            $fees = [];
            foreach ($lines as $line){
                if($line['price'] > 0){
                    $per = $dishes[$line['dish_id']]->box_fee;
                    array_push($fees,...array_fill(0,$line['count'],$per === null ? $shop['boxFee'] : (int)$per));
                }
            }
            $boxCharges = cls_qindian::boxCharges($fees,$shop['boxFreeCount']);
        }
        $boxFee = array_sum($boxCharges);

        //收货信息：外卖配送要宿舍楼（必须属于商家所在学校）或手动填写的地点（address.place），到店自取只要联系人
        //手动填写的地点：building_id=0、building_name=地点、floor=0、room 为空
        $schoolId = $shop['schoolId'];
        if($dine){
            //堂食不要收货信息，地点记为「堂食 桌号」（后台旧页面显示地址的地方能看到桌号）
            $contact = null;
            $place = ['building_id'=>0,'building_name'=>mb_substr('堂食 '.$table['name'],0,50),'floor'=>0,'room'=>''];
        }elseif($pickup){
            $contact = $input->contact ?? null;
            if(!is_object($contact)){
                $this->echo_error('请填写取餐人');
            }
            $place = ['building_id'=>0,'building_name'=>'到店自取','floor'=>0,'room'=>''];
        }else{
            $contact = $input->address ?? null;
            if(!is_object($contact)){
                $this->echo_error('请填写收货信息');
            }
            if(isset($contact->place)){
                $customPlace = cls_qindian::text($contact->place,50);
                if($customPlace === null || mb_strlen($customPlace) < 2){
                    $this->echo_error('请填写详细地点（2~50 个字）');
                }
            }
            $buildingId = isset($customPlace) ? null : cls_qindian::toId($contact->buildingId ?? null);
            $building = $buildingId ? $this->db->select_one('building',"where id=$buildingId and school_id=$schoolId and status=1",'id,name,floors') : null;
            if(isset($customPlace)){
                $place = ['building_id'=>0,'building_name'=>$customPlace,'floor'=>0,'room'=>''];
            }else{
                if(!$building){
                    $this->echo_error('请选择宿舍楼');
                }
                $floor = $contact->floor ?? null;
                if(!is_int($floor) || $floor < 1 || $floor > (int)$building->floors){
                    $this->echo_error('请选择楼层');
                }
                $room = cls_qindian::text($contact->room ?? null,10);
                if(!$room){
                    $this->echo_error('请填写房间号');
                }
                $place = ['building_id'=>(int)$building->id,'building_name'=>$building->name,'floor'=>$floor,'room'=>$room];
            }
        }
        [$name,$phone] = ['',''];
        if(!$dine){
            $name = cls_qindian::text($contact->name ?? null,20);
            if(!$name){
                $this->echo_error($pickup ? '请填写取餐人' : '请填写联系人');
            }
            $phone = $contact->phone ?? null;
            if(!is_string($phone) || !preg_match('/^1\d{10}$/',$phone)){
                $this->echo_error('请填写正确的手机号');
            }
        }
        //商家休息中也可以下单，但只能预约营业时段内的送达（取餐）时间；堂食只能立即下单（上面已要求商家营业中）
        $deliveryTime = $dine ? 'now' : ($input->deliveryTime ?? 'now');
        if(!is_string($deliveryTime) || !preg_match('/^(now|([01]\d|2[0-3]):[0-5]\d)$/',$deliveryTime)){
            $this->echo_error('送达时间错误');
        }
        $deliveryAt = null;
        //只能预约当天：休息中并且今天已打烊的，businessPeriods 为空（cls_qindian::todayPeriods()）；早上 6 点前休息中的也为空
        if($dine){
            //堂食：不受预约、配送时段、自取时段的限制
        }elseif(!$shop['isOpen'] && !$shop['businessPeriods']){
            $this->echo_error(date('H:i') < cls_qindian::BOOK_FROM ? '早上 '.cls_qindian::BOOK_FROM.' 开始预约，请稍后再来' : '商家今天已打烊，只能预约当天送达，明天再来下单吧');
        }
        if(!$dine && $deliveryTime === 'now' && !$shop['isOpen']){
            $this->echo_error('商家休息中，请选择预约时间');
        }
        $from = $shop['deliveryFrom'];
        if($dine){
            //堂食不受下面的时段限制
        }elseif($shop['pickupOnly']){
            //商户设的自取时段（配送时段以外，2026-11-19）：只能到店自取，取餐时间在这个时段里
            if(!$pickup){
                $this->echo_error($shop['pickupOnlyText']);
            }
            if($deliveryTime !== 'now' && ($deliveryTime <= date('H:i') || $deliveryTime > $shop['pickupUntil'])){
                $this->echo_error("取餐时间最晚到 {$shop['pickupUntil']}，请重新选择");
            }
            $deliveryAt = $deliveryTime === 'now' ? null : $this->deliveryAt($deliveryTime,$input->deliveryDate ?? null,$shop['pickupPeriods'],false);
        }else{
            //外卖每天 deliveryFrom（默认 07:30）开始配送，送达（取餐）时间不能早于它（2026-11-19）
            if($from !== ''){
                if($deliveryTime === 'now' && $shop['deliveryLater']){
                    $this->echo_error($pickup ? "这家店 $from 以后才能自取，请选择取餐时间" : "外卖 $from 开始配送，请选择预约送达时间");
                }
                if($deliveryTime !== 'now' && $deliveryTime < $from){
                    $this->echo_error($pickup ? "取餐时间不能早于 $from，请重新选择" : "外卖 $from 开始配送，请选择 $from 以后的送达时间");
                }
            }
            //预约时间最早是营业开始后 30 分钟（2026-11-19）
            if($deliveryTime !== 'now' && !$qindian->inBookingPeriods($shop['businessPeriods'],$deliveryTime)){
                $this->echo_error('预约时间最早是营业开始后 '.cls_qindian::BOOK_AFTER_OPEN.' 分钟，请重新选择');
            }
            $deliveryAt = $deliveryTime === 'now' ? null : $this->deliveryAt($deliveryTime,$input->deliveryDate ?? null,$shop['businessPeriods'],$shop['bookTomorrow']);
        }
        $remark = cls_qindian::text($input->remark ?? '',50);
        if($remark === null){
            $this->echo_error('备注最多 50 个字');
        }

        //优惠：满减（按菜品金额取最高一档）和本店红包，都由商户承担；实付至少 1 分钱（微信支付的下限）
        $deliveryFee = ($noDelivery || $allFreeDelivery) ? 0 : $shop['deliveryFee'];
        //一单多餐费：按收了几份餐盒费算，第 2 份餐盒费起每份加叠加费；免配送费的不加（2026-11-16）
        if($deliveryFee > 0){
            $deliveryFee += cls_qindian::extraDeliveryFee($boxCharges,$shop['multiFee']);
        }
        $reduce = cls_qindian::reduceFor($shop['fullReduce'],$itemsTotal);
        $couponAmount = 0;
        $couponId = cls_qindian::toId($input->couponId ?? null);
        if($couponId){
            $coupon = $this->db->select_one('user_coupon',"where id=$couponId and user_id=$uid and order_id=0",'id,shop_id,amount,min_amount,expire_at > now() as valid');
            if(!$coupon || (int)$coupon->shop_id !== $shopId || ($coupon->valid ?? 'f') !== 't'){
                $this->echo_error('红包已使用或已过期，请重新选择');
            }
            if($itemsTotal < (int)$coupon->min_amount){
                $this->echo_error('还没达到红包的使用门槛');
            }
            $couponAmount = min((int)$coupon->amount,$itemsTotal + $boxFee + $deliveryFee - $reduce - 1);
        }
        $payTotal = max(1,$itemsTotal + $boxFee + $deliveryFee - $reduce - $couponAmount);

        //订单、明细、红包在同一个事务里写入；有每日限量的菜品先按商户加锁再数今天卖了多少，同时下单不会超卖
        $orderNo = date('YmdHis').$this->RandInt(6);
        $this->db->query('BEGIN');
        $limited = array_filter($dishCounts,fn($n,$id)=>(int)$dishes[$id]->daily_limit > 0,ARRAY_FILTER_USE_BOTH);
        if($limited){
            $this->db->query("select pg_advisory_xact_lock(hashtext('qd_dish_limit'),$shopId)");
            $sold = $qindian->soldToday($this->db,$shopId);
            foreach ($limited as $id=>$n){
                $left = (int)$dishes[$id]->daily_limit - ($sold[$id] ?? 0);
                if($n > $left){
                    $this->db->query('ROLLBACK');
                    $this->echo_error($left > 0 ? $dishes[$id]->name." 今天只剩 $left 份了" : $dishes[$id]->name.' 今天已售罄，请返回重新选择');
                }
            }
        }
        $ok = $this->db->insert('order',$place + [
            'order_no'=>$orderNo,
            'user_id'=>$uid,
            'school_id'=>$schoolId,
            'shop_id'=>$shopId,
            'take_type'=>$pickup ? 2 : 1,
            //堂食单（2026-11-20）：配送端只看 type='takeout'，堂食单不会出现在抢单、派单里
            'type'=>$dine ? 'dinein' : 'takeout',
            'table_no'=>$dine ? mb_substr($table['name'],0,20) : '',
            'items_total'=>$itemsTotal,
            'box_fee'=>$boxFee,
            'delivery_fee'=>$deliveryFee,
            'reduce_amount'=>$reduce,
            'coupon_amount'=>$couponAmount,
            'user_coupon_id'=>$couponId ?? 0,
            'pay_total'=>$payTotal,
            'contact_name'=>$name,
            'contact_phone'=>$phone,
            'delivery_time'=>$deliveryTime,
            'remark'=>$remark,
        //立即送出的单 delivery_at 为 null：不放进 insert，cls_postgresql 会把 null 写成空字符串
        ] + ($deliveryAt === null ? [] : ['delivery_at'=>$deliveryAt]));
        $orderId = (int)$this->db->getInsertId;
        foreach ($lines as $line){
            $ok = $ok && $this->db->insert('order_item',$line + ['order_id'=>$orderId]);
        }
        //红包占用：带 order_id=0 条件，同一张红包同时下两单只有一单能用上
        if($ok && $couponId && $this->db->update('user_coupon',"where id=$couponId and order_id=0",['order_id'=>$orderId,'used_at'=>date('c')]) !== 1){
            $this->db->query('ROLLBACK');
            $this->echo_error('红包已使用，请重新选择');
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
     * 校验顾客选的规格，算出规格文字和加价
     * 按名字匹配（菜单加载后后台改了选项也能发现）：必选的分组必须选，单选的分组只能选一个，选项必须存在
     * @param object $dish 含 name、options
     * @param mixed $specs [{"group": "份量", "items": ["大份"]}, ...]
     * @return array [规格文字（如「大份/微辣/加蛋」，没有规格为空字符串）, 加价（分）]
     */
    private function pickSpecs(object $dish, mixed $specs): array
    {
        $chosen = [];
        foreach (is_array($specs) ? $specs : [] as $spec){
            if(is_object($spec) && is_string($spec->group ?? null) && is_array($spec->items ?? null)){
                $chosen[$spec->group] = array_values(array_unique(array_filter($spec->items,'is_string')));
            }
        }
        $groups = cls_qindian::dishOptions($dish->options ?? []);
        $names = [];
        $extra = 0;
        foreach ($groups as $group){
            $picked = $chosen[$group['name']] ?? [];
            unset($chosen[$group['name']]);
            if(!$picked){
                if($group['required']){
                    $this->echo_error("请选择 {$dish->name} 的{$group['name']}");
                }
                continue;
            }
            if(!$group['multi'] && count($picked) > 1){
                $this->echo_error("{$dish->name} 的{$group['name']}只能选一个");
            }
            //可多选的分组：最少、最多选几个（batch28）
            if($group['max'] > 0 && count($picked) > $group['max']){
                $this->echo_error("{$dish->name} 的{$group['name']}最多选 {$group['max']} 个");
            }
            if(count($picked) < $group['min']){
                $this->echo_error("{$dish->name} 的{$group['name']}至少选 {$group['min']} 个");
            }
            $prices = array_column($group['items'],'price','name');
            foreach ($picked as $itemName){
                if(!isset($prices[$itemName])){
                    $this->echo_error("{$dish->name} 的规格已更新，请返回重新选择");
                }
                $names[] = $itemName;
                $extra += $prices[$itemName];
            }
        }
        if($chosen){
            $this->echo_error("{$dish->name} 的规格已更新，请返回重新选择");
        }
        return [mb_substr(implode('/',$names),0,100),$extra];
    }

    /**
     * 我的订单列表，按下单时间倒序；kw 按店名或菜名搜索；删除了的不显示
     * GET /order/list?status=all|unpaid|doing|done|canceled&page=1&kw=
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
        $kw = cls_qindian::text(get('kw') ?? '',20);
        if($kw){
            //关键词里的 % _ \ 按普通字符匹配
            $like = pg_escape_literal('%'.addcslashes($kw,'%_\\').'%');
            $filter .= " and (s.name ilike $like or exists (select 1 from {$this->db->tablePre}order_item i where i.order_id=o.id and i.name ilike $like))";
        }
        //多取一条判断是否还有下一页
        $limit = self::PAGE_SIZE + 1;
        $rows = $this->db->fetch_object($this->db->query('select '.self::ORDER_FIELDS.' from '.$this->orderFrom()
            ." where o.user_id=$uid and o.type in ".self::USER_TYPES." and o.user_deleted=0 $filter order by o.created_at desc,o.id desc limit $limit offset $offset"));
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
        $data = $this->formatOrder($order,$this->itemsByOrder([(int)$order->id])[(int)$order->id] ?? [],true);
        //我的投诉和处理结果
        $data['complaints'] = array_map(fn($row)=>[
            'target'=>self::COMPLAINT_TARGETS[$row->target] ?? '',
            'content'=>$row->content,
            'images'=>is_array($row->images ?? null) ? $row->images : [],
            'handled'=>(int)$row->status === 1,
            'reply'=>(string)($row->reply ?? ''),
            'createdAt'=>$row->created_at,
        ],$this->db->select('complaint',"where order_id=$order->id order by id","target,content,images,status,reply,to_char(created_at,'YYYY-MM-DD HH24:MI') as created_at"));
        $data['autoRefundHint'] = $this->autoRefundHint($order);
        $this->echo_json($data);
    }

    /**
     * 退款申请中时给顾客的小字提示：商家多少分钟内不处理会自动同意退款（2026-11-16）
     * 自动退款由总后台定时任务做（../global_admin 的 cls_account::autoRefund()），规则要和那边一致：
     * 顾客自己申请的（refund_reason 以「顾客申请：」开头）、微信支付的；分钟数是总后台「订单相关设置」的 refund_auto_agree（没保存过默认 10，0 为关闭）；
     * 申请时间取 refund() 写的「顾客申请退款」日志
     * @param object $order ORDER_FIELDS 查询结果
     * @return string 不会自动退款的返回空串
     */
    private function autoRefundHint(object $order): string
    {
        if((int)$order->refund_status !== 1 || !str_starts_with((string)$order->refund_reason,'顾客申请：')){
            return '';
        }
        $pre = $this->db->tablePre;
        $row = $this->db->fetch_object($this->db->query("select o.pay_type,o.transaction_id,
                (select s.value::jsonb->>'refund_auto_agree' from {$pre}setting s where s.key='order') as minutes, --value 是 text 存的 JSON
                extract(epoch from (select max(l.created_at) from {$pre}order_log l where l.order_id=o.id and l.operator='顾客' and l.content like '顾客申请退款%'))::bigint as apply_ts
            from {$pre}order o where o.id=".(int)$order->id))[0] ?? null;
        $minutes = $row && isset($row->minutes) && $row->minutes !== '' ? (int)$row->minutes : 10;
        if(!$row || $minutes <= 0 || ($row->pay_type ?? '') !== 'wechat' || (string)($row->transaction_id ?? '') === '' || empty($row->apply_ts)){
            return '';
        }
        $deadline = (int)$row->apply_ts + $minutes * 60;
        return $deadline > time()
            ? "商家 {$minutes} 分钟内（".date('H:i',$deadline)." 前）没有处理的，系统将自动同意退款，钱原路退回"
            : '商家超时没有处理，系统正在自动退款，钱将原路退回';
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
            .$this->db->tablePre."order where user_id=$uid and type in ".self::USER_TYPES))[0] ?? null;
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
        $where = "o.user_id=$uid and o.type in ".self::USER_TYPES." and o.status in (0,1,2,3) and o.created_at > now() - interval '24 hours'";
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
            ."join {$pre}order o on o.id=i.order_id where o.user_id=$uid and o.type in ".self::USER_TYPES." and o.paid_at is not null and o.status<>9 "
            ."group by i.dish_id order by times desc,max(o.created_at) desc limit 50"));
        $times = array_column(array_map(fn($row)=>['id'=>(int)$row->dish_id,'times'=>(int)$row->times],$rows),'times','id');
        $cards = [];
        if($times){
            $qindian = inClass('qindian');
            $cards = $qindian->dishCards($this->db,$qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT),'and d.id in ('.implode(',',array_keys($times)).')');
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
     * - 付款后 FREE_CANCEL_SECONDS 秒内、商家已接单（打印机出单自动接单）但骑手还没取餐的：同样取消并全额退款，再给商家打一张「订单已取消」的小票
     * 其余商家接单后的不能取消，只能申请退款（refund()）
     * POST /order/cancel  {"orderNo": "订单号"}
     * 返回 {"refunded": 是否已经原路退款}
     */
    public function cancel(): void
    {
        $order = $this->findOrder(json()->orderNo ?? null,true);
        $n = $this->db->update('order',"where id=$order->id and (status=0 or (status=1 and paid_at is null))",
            ['status'=>9,'canceled_at'=>date('c')]);
        if($n === 1){
            cls_qindian::returnCoupon($this->db,(int)$order->id);
            //微信那边也关单，取消后就付不了款了
            if($this->wxpay->enabled()){
                $this->wxpay->close($order->order_no);
            }
            $this->echo_json(['refunded'=>false]);
            return;
        }
        //已付款待接单，或付款后 FREE_CANCEL_SECONDS 秒内已接单的：带 status 条件，和打印机自动接单、商家手动接单、骑手取餐同时发生时只有一边成功
        $pre = $this->db->tablePre;
        $quick = (int)$order->status === 2;
        $where = $quick ? "status=2 and paid_at > now() - interval '".self::FREE_CANCEL_SECONDS." seconds'" : 'status=1';
        $res = $this->db->query("update {$pre}order set status=9,is_remind=0,canceled_at=now(),refund_status=1,refund_amount=pay_total,"
            ."refund_reason='".($quick ? self::QUICK_CANCEL_REASON : self::USER_CANCEL_REASON)."' where id=$order->id and $where and paid_at is not null and refund_status=0");
        if(!$res || pg_affected_rows($res) !== 1){
            $this->echo_error('商家已接单，不能直接取消，可以申请退款');
        }
        $this->db->query("update {$pre}print_job set status=9,error='订单已取消',updated_at=now() where order_id=$order->id and status in (0,2,3,4)");
        cls_qindian::returnCoupon($this->db,(int)$order->id);
        $this->db->insert('order_log',['order_id'=>(int)$order->id,'content'=>$quick ? '顾客付款后 1 分钟内取消订单（商家已接单），全额退款' : '顾客在商家接单前取消订单，全额退款','operator'=>'顾客']);
        //小票已经打出来了，再打一张取消的，免得商家照着做
        if($quick){
            inClass('printer')->printCancel($this->db,(int)$order->id);
        }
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
     * 可以只退部分菜品：items 为空或选了全部菜品时整单退（含配送费）；部分退款按菜品金额扣掉满减、红包的分摊，不退配送费
     * 记为「退款申请中」，给商家的打印机打一张提醒小票，由商家在商户后台（或平台在代理后台「退款单」）同意（原路退款）或拒绝
     * POST /order/refund  {"orderNo": "订单号", "reason": "退款原因", "items": [{"id": 订单明细 id, "count": 份数}], "images": [图片地址]}
     * 返回 {"amount": 申请退款金额(分)}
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
        $orderItems = array_column($this->itemsByOrder([(int)$order->id])[(int)$order->id] ?? [],null,'id');
        $picked = [];
        foreach (is_array($input->items ?? null) ? $input->items : [] as $item){
            $id = cls_qindian::toId($item->id ?? null);
            $count = $item->count ?? null;
            if(!$id || !isset($orderItems[$id]) || !is_int($count) || $count < 1 || $count > $orderItems[$id]['count']){
                $this->echo_error('请选择要退的菜品');
            }
            $picked[$id] = $count;
        }
        //整单：没选菜品，或者收费的菜全退了（0 元的小料、说明类菜品没勾也算整单，2026-11-15）
        //整单退的是实付全部（含配送费、餐盒费），商家同意后订单取消，不再出现在配送员的待取餐里
        $whole = !$picked;
        if(!$whole){
            $whole = true;
            foreach ($orderItems as $id=>$item){
                if((int)$item['price'] > 0 && ($picked[$id] ?? 0) < (int)$item['count']){
                    $whole = false;
                    break;
                }
            }
        }
        $refundItems = [];
        if($whole){
            $amount = (int)$order->pay_total;
        }else{
            $selected = 0;
            foreach ($picked as $id=>$count){
                $line = $orderItems[$id]['price'] * $count;
                $selected += $line;
                $refundItems[] = ['name'=>$orderItems[$id]['name'],'spec'=>$orderItems[$id]['spec'],'count'=>$count,'amount'=>$line];
            }
            //满减、红包按菜品金额比例分摊，退的是这些菜实际付的钱；最多退到实付减 1 分（部分退款不能退成整单）
            $itemsTotal = max(1,(int)$order->items_total);
            $paidForItems = $itemsTotal - (int)($order->reduce_amount ?? 0) - (int)($order->coupon_amount ?? 0);
            $amount = min((int)$order->pay_total - 1,max(1,(int)round($selected * $paidForItems / $itemsTotal)));
        }
        $images = inClass('photo')->filter($input->images ?? [],'refund');
        $n = $this->db->update('order',"where id=$order->id and status in (2,3,4) and paid_at is not null and refund_status=0",[
            'refund_status'=>1,
            'refund_amount'=>$amount,
            'refund_reason'=>'顾客申请：'.$reason,
            'refund_items'=>json_encode($refundItems,JSON_UNESCAPED_UNICODE),
            'refund_images'=>json_encode($images,JSON_UNESCAPED_SLASHES),
        ]);
        if($n !== 1){
            $this->echo_error('订单当前状态不能申请退款');
        }
        $what = $whole ? '整单' : implode('、',array_map(fn($i)=>$i['name'].($i['spec'] !== '' ? '('.$i['spec'].')' : '').'x'.$i['count'],$refundItems));
        $this->db->insert('order_log',['order_id'=>(int)$order->id,'content'=>mb_substr("顾客申请退款 ¥".number_format($amount / 100,2,'.','')."（{$what}）：$reason",0,255),'operator'=>'顾客']);
        //给商家打一张提醒，请商家在商户后台同意或拒绝
        inClass('printer')->printRefund($this->db,(int)$order->id,$amount,$reason);
        $this->echo_json(['amount'=>$amount]);
    }

    /**
     * 投诉商家、骑手或平台：已付款的订单，每单最多 MAX_COMPLAINTS 条；代理后台处理并回复，回复显示在订单详情
     * POST /order/complain  {"orderNo": "订单号", "target": "shop|rider|platform", "content": "投诉内容", "images": [图片地址]}
     */
    public function complain(): void
    {
        $input = json();
        $order = $this->findOrder($input->orderNo ?? null,true);
        if($order->paid !== 't'){
            $this->echo_error('付款后才能投诉');
        }
        $target = $input->target ?? null;
        if(!is_string($target) || !isset(self::COMPLAINT_TARGETS[$target])){
            $this->echo_error('请选择投诉对象');
        }
        if($target === 'rider' && (int)$order->deliveryer_id <= 0){
            $this->echo_error('这个订单还没有骑手');
        }
        $content = cls_qindian::text($input->content ?? null,500);
        if(!$content){
            $this->echo_error('请填写投诉内容（500 字以内）');
        }
        if($this->db->select_count('complaint',"where order_id=$order->id") >= self::MAX_COMPLAINTS){
            $this->echo_error('这个订单的投诉已经提交过了，请等待处理');
        }
        $this->db->insert('complaint',[
            'order_id'=>(int)$order->id,
            'user_id'=>$this->requireUid(),
            'shop_id'=>(int)$order->shop_id,
            'deliveryer_id'=>(int)$order->deliveryer_id,
            'target'=>$target,
            'content'=>$content,
            'images'=>json_encode(inClass('photo')->filter($input->images ?? [],'complaint'),JSON_UNESCAPED_SLASHES),
        ]);
        $this->echo_json(null);
    }

    /**
     * 删除订单：只是不再在小程序里显示（后台照常可见），已完成或已取消的才能删
     * POST /order/delete  {"orderNo": "订单号"}
     */
    public function delete(): void
    {
        $order = $this->findOrder(json()->orderNo ?? null,true);
        if($this->db->update('order',"where id=$order->id and status in (4,9)",['user_deleted'=>1]) !== 1){
            $this->echo_error('进行中的订单不能删除');
        }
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
            'user_id'=>$this->requireUid(),
            //qd_comment.images 是 text[]（总后台建的），传数组由 cls_postgresql 转成 {...}
            'images'=>inClass('photo')->filter($input->images ?? [],'comment'),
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
     * GET /order/templates?take=pickup  take 为 pickup 时是到店自取订单的，不传是外卖配送的
     */
    public function templates(): void
    {
        $this->echo_json(inClass('notice')->templateIds(get('take') === 'pickup' ? 'pickup' : 'delivery'));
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
     * 付款后 FREE_CANCEL_SECONDS 秒内、商家已接单、骑手还没取餐的订单，可以直接取消全额退款
     * @param object $order ORDER_FIELDS 查询结果
     * @return bool
     */
    private function quickCancel(object $order): bool
    {
        return (int)$order->status === 2 && $order->paid === 't' && (int)$order->refund_status === 0
            && (int)($order->paid_ts ?? 0) > time() - self::FREE_CANCEL_SECONDS;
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

    /**
     * 预约单的完整送达时间（北京时间）
     * 小程序按选的选项传日期 deliveryDate（YYYY-MM-DD，今天/明天/后天）；老版本小程序没传时按下单后最近的这个时间
     * 选好后在页面上停留太久、时间已经过了的，提示重新选（以前会悄悄变成明天的这个时间）
     * 只能预约当天（2026-11-15）：送达日期必须是今天，商家打开了「可以预约明天」的可以是明天；
     * 营业到次日凌晨的时段（如 22:00-02:00），凌晨那部分算前一天晚上，日期可以再晚一天
     * @param string $time HH:MM
     * @param mixed $date
     * @param array $periods 营业时段
     * @param bool $tomorrow 商家是否允许预约明天
     * @return string 'Y-m-d H:i:sP'，直接存 qd_order.delivery_at
     */
    private function deliveryAt(string $time, mixed $date, array $periods, bool $tomorrow): string
    {
        $at = $this->deliveryAtRaw($time,$date);
        $tz = new DateTimeZone('Asia/Shanghai');
        $days = (int)(new DateTimeImmutable('today',$tz))->diff((new DateTimeImmutable($at))->setTimezone($tz)->setTime(0,0))->format('%r%a');
        $max = $tomorrow ? 1 : 0;
        $overnight = (bool)array_filter($periods,fn($p) => $p['start'] > $p['end'] && $time <= $p['end']);
        if($days > $max && !($days === $max + 1 && $overnight)){
            $this->echo_error($tomorrow ? '最多只能预约到明天，请重新选择送达时间' : '只能预约今天送达，请重新选择送达时间');
        }
        return $at;
    }

    private function deliveryAtRaw(string $time, mixed $date): string
    {
        $tz = new DateTimeZone('Asia/Shanghai');
        $now = new DateTimeImmutable('now',$tz);
        if($date === null || $date === ''){
            $at = new DateTimeImmutable($now->format('Y-m-d')." $time",$tz);
            return ($at <= $now ? $at->modify('+1 day') : $at)->format('Y-m-d H:i:sP');
        }
        $at = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i',"$date $time",$tz) : false;
        if(!$at || $at->format('Y-m-d') !== $date || $at > $now->modify('+3 days')){
            $this->echo_error('送达时间错误');
        }
        if($at <= $now){
            $this->echo_error('预约的时间已经过了，请重新选择送达时间');
        }
        return $at->format('Y-m-d H:i:sP');
    }

    //订单查询字段（o=qd_order、s=qd_shop、x=qd_store、d=qd_deliveryer）
    private const ORDER_FIELDS = "o.id,o.order_no,o.shop_id,s.name as shop_name,coalesce(nullif(s.logo_thumb,''),s.logo) as shop_logo,x.phone as shop_phone,"
        ."o.items_total,o.box_fee,o.delivery_fee,o.pay_total,o.building_name,o.floor,o.room,o.contact_name,o.contact_phone,o.delivery_time,o.delivery_at,o.remark,"
        ."o.status,o.deliveryer_id,o.refund_status,o.refund_amount,o.refund_reason,o.remind_count,o.paid_at is not null as paid,"
        ."extract(epoch from o.created_at)::bigint as created_ts,d.realname as rider_name,d.mobile as rider_phone,"
        ."to_char(o.created_at,'YYYY-MM-DD HH24:MI') as created_at,to_char(o.paid_at,'YYYY-MM-DD HH24:MI') as paid_at,"
        ."to_char(o.accepted_at,'YYYY-MM-DD HH24:MI') as accepted_at,to_char(o.picked_at,'YYYY-MM-DD HH24:MI') as picked_at,"
        ."to_char(o.finished_at,'YYYY-MM-DD HH24:MI') as finished_at,to_char(o.canceled_at,'YYYY-MM-DD HH24:MI') as canceled_at,"
        ."o.pay_type,o.transaction_id,extract(epoch from o.finished_at)::bigint as finished_ts,extract(epoch from o.paid_at)::bigint as paid_ts,"
        ."o.take_type,o.type,o.table_no,o.serial_no,o.reduce_amount,o.coupon_amount,o.user_coupon_id,o.refund_items,o.refund_images,o.refund_reply,"
        ."cm.score as cm_score,cm.goods_score as cm_goods_score,cm.delivery_score as cm_delivery_score,cm.content as cm_content,cm.reply as cm_reply,cm.images as cm_images";

    private function orderFrom(): string
    {
        $pre = $this->db->tablePre;
        return "{$pre}order o join {$pre}shop s on s.id=o.shop_id left join {$pre}store x on x.id=o.shop_id left join {$pre}deliveryer d on d.id=o.deliveryer_id and o.deliveryer_id>0"
            ." left join lateral (select score,goods_score,delivery_score,content,reply,images from {$pre}comment where order_id=o.id order by id limit 1) cm on true";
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
        $rows = $this->db->select('order_item',"where order_id in ($ids) order by id",'id,order_id,dish_id,name,spec,combo,price,count');
        //商家填套餐内容之前下的单没存快照（combo 为空），用这道菜现在的套餐内容补上，订单详情才能看到 2026-11-16
        $missing = array_unique(array_map(fn($row) => (int)$row->dish_id,array_filter($rows,fn($row) => !cls_qindian::comboItems($row->combo ?? '') && (int)$row->dish_id > 0)));
        $dishCombo = [];
        if($missing){
            foreach ($this->db->select('dish','where id in ('.implode(',',$missing).") and combo<>''",'id,combo') as $dish){
                $dishCombo[(int)$dish->id] = $dish->combo;
            }
        }
        foreach ($rows as $row){
            $combo = cls_qindian::comboItems($row->combo ?? '') ?: cls_qindian::comboItems($dishCombo[(int)$row->dish_id] ?? '');
            $group[(int)$row->order_id][] = [
                'id'=>(int)$row->id, //申请部分退款时用
                'dishId'=>(int)$row->dish_id,
                'name'=>$row->name,
                'spec'=>(string)($row->spec ?? ''), //规格，如「大份/微辣」，单价已包含规格加价
                'combo'=>$combo, //套餐内容 [{name, count}]（每份套餐里的数量），不是套餐的为空数组
                'comboText'=>cls_qindian::comboText($combo), //显示用的文字「香辣鸡腿堡x1、薯条x1」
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
        $dine = ($order->type ?? '') === 'dinein';
        $pickup = !$dine && (int)($order->take_type ?? 1) === 2;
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
            //delivery 外卖配送 / pickup 到店自取；自取的取餐号就是当日流水号，付款后才有
            //dinein 扫桌码堂食（2026-11-20），tableNo 是桌号
            'takeType'=>$dine ? 'dinein' : ($pickup ? 'pickup' : 'delivery'),
            'tableNo'=>$dine ? (string)($order->table_no ?? '') : '',
            'pickupCode'=>$pickup && $paid && (int)($order->serial_no ?? 0) > 0 ? (string)(int)$order->serial_no : '',
            //已接单并且骑手已接到单（指派或抢单）时显示「骑手取餐中」，与配送端联动
            'statusText'=>$rejected ? '商家已拒单' : ($dine ? (self::DINEIN_STATUS_TEXT[$status] ?? self::STATUS_TEXT[$status] ?? '处理中') : ($pickup ? (self::PICKUP_STATUS_TEXT[$status] ?? self::STATUS_TEXT[$status] ?? '处理中')
                : ($status === 2 && (int)$order->deliveryer_id > 0 ? '骑手取餐中' : (self::STATUS_TEXT[$status] ?? '处理中')))),
            'refundText'=>self::REFUND_TEXT[(int)$order->refund_status] ?? '',
            'createdAt'=>$order->created_at,
            'deliveryTime'=>$order->delivery_time,
            //预约单的日期：今天为空，否则「明天」「后天」或「11-04」，见 cls_qindian::deliveryDay()
            'deliveryDay'=>cls_qindian::deliveryDay($order->delivery_at),
            //可以进行的操作
            'canPay'=>$status === 0 && $this->wxpay->enabled(),
            //待接单的已付款订单、付款后 1 分钟内已接单的订单取消时全额退款（cancel()）
            'canCancel'=>$status === 0 || ($status === 1 && (!$paid || (int)$order->refund_status === 0)) || $this->quickCancel($order),
            'canRemind'=>in_array($status,[1,2,3],true) && (int)$order->remind_count < self::MAX_REMIND,
            'canRefund'=>$this->canRefund($order) && !$this->quickCancel($order),
            'canComment'=>$status === 4 && !isset($order->cm_score),
            //已结束（完成或取消）的订单可以从列表里删除
            'canDelete'=>in_array($status,[4,9],true),
        ];
        if($detail){
            $data += [
                'statusHint'=>$rejected ? '商家暂时无法接单，订单已取消，支付金额将原路退回'
                    : ($dine && in_array($status,[1,2,4],true) ? self::DINEIN_HINT[$status] : ($pickup && in_array($status,[1,2,4],true) ? self::PICKUP_HINT[$status] : $this->statusHint($status,(int)$order->deliveryer_id > 0,(int)$order->created_ts))),
                'itemsTotal'=>(int)$order->items_total,
                'deliveryFee'=>(int)$order->delivery_fee,
                'boxFee'=>(int)($order->box_fee ?? 0), //餐盒费
                'reduceAmount'=>(int)($order->reduce_amount ?? 0), //满减
                'couponAmount'=>(int)($order->coupon_amount ?? 0), //红包
                //申请部分退款时选的菜品 [{name, spec, count, amount}]，整单退款为空；退款凭证图片
                'refundItems'=>is_array($order->refund_items ?? null) ? $order->refund_items : [],
                'refundImages'=>is_array($order->refund_images ?? null) ? $order->refund_images : [],
                'canComplain'=>$paid,
                'refundAmount'=>(int)$order->refund_amount,
                'refundReply'=>(string)($order->refund_reply ?? ''), //拒绝退款的原因，退款被拒绝时显示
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
                    'images'=>cls_qindian::textArray($order->cm_images ?? null),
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
