<?php
/**
 * 订单接口
 * 2026-10-22
 */
class clr_order extends controller
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 提交订单。金额全部以数据库中的菜品价格、配送费重新计算，不信任前端传来的金额
     * POST /order/create  请求头 X-Token
     * {
     *   "shopId": 1,
     *   "items": [{"id": 101, "count": 2}],
     *   "address": {"buildingId": 1, "floor": 3, "room": "302", "name": "张同学", "phone": "13800000000"},
     *   "deliveryTime": "now",   // 或 "18:30"
     *   "remark": ""
     * }
     * 返回 {"orderId": 订单号, "payTotal": 应付金额(分)}
     * TODO: 接入微信支付，目前订单创建后为待支付状态
     */
    public function create(): void
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        $input = json();
        if(!is_object($input)){
            $this->echo_error('参数错误');
        }
        $qindian = inClass('qindian');

        //商家
        $shopId = cls_qindian::toId($input->shopId ?? null);
        $shop = $shopId ? $this->db->select_one('shop',"where id=$shopId and status=1",cls_qindian::SHOP_FIELDS) : null;
        if(!$shop){
            $this->echo_error('商家不存在',404);
        }
        if(!$qindian->isOpenNow($shop)){
            $this->echo_error('商家休息中，暂不接单');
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
        $dishes = $this->db->select('dish',"where shop_id=$shopId and status=1 and id in ($dishIds)",'id,name,price');
        if(count($dishes) !== count($counts)){
            $this->echo_error('部分菜品已下架，请返回重新选择');
        }
        $itemsTotal = 0;
        $orderItems = [];
        foreach ($dishes as $dish){
            $count = $counts[(int)$dish->id];
            $itemsTotal += (int)$dish->price * $count;
            $orderItems[] = [
                'dish_id'=>(int)$dish->id,
                'name'=>$dish->name,
                'price'=>(int)$dish->price,
                'count'=>$count,
            ];
        }
        if($itemsTotal < (int)$shop->min_order){
            $this->echo_error('未达到起送价');
        }

        //收货信息：宿舍楼必须属于商家所在学校
        $address = $input->address ?? null;
        if(!is_object($address)){
            $this->echo_error('请填写收货信息');
        }
        $buildingId = cls_qindian::toId($address->buildingId ?? null);
        $schoolId = (int)$shop->school_id;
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
        $deliveryTime = $input->deliveryTime ?? 'now';
        if(!is_string($deliveryTime) || !preg_match('/^(now|([01]\d|2[0-3]):[0-5]\d)$/',$deliveryTime)){
            $this->echo_error('送达时间错误');
        }
        $remark = cls_qindian::text($input->remark ?? '',50);
        if($remark === null){
            $this->echo_error('备注最多 50 个字');
        }

        //订单和明细在同一个事务里写入
        $deliveryFee = (int)$shop->delivery_fee;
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

        $this->echo_json([
            'orderId'=>$orderNo,
            'payTotal'=>$payTotal,
        ]);
    }
}
