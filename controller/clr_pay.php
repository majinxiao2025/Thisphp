<?php
/**
 * 微信支付接口：发起支付、支付后查单、支付结果回调
 * 订单付款后：status 0待支付 → 1待接单，写 paid_at、transaction_id，总后台的订单流程从这里接上
 * 2026-10-25
 */
class clr_pay extends controller
{
    private cls_wxpay $wxpay;

    public function __construct()
    {
        parent::__construct();
        inClass('qindian'); //加载 cls_qindian，下面用到它的静态方法
        $this->wxpay = inClass('wxpay');
    }

    /**
     * 发起支付：返回小程序 wx.requestPayment 的参数；同一个订单可以重复发起（用户中途关掉支付窗口后再付）
     * POST /pay/prepay  {"orderNo": "订单号"}  请求头 X-Token
     * 支付没开通时返回 503，小程序直接进入订单详情
     */
    public function prepay(): void
    {
        $order = $this->findOrder();
        if(!$this->wxpay->enabled()){
            $this->echo_error('在线支付暂未开通',503);
        }
        if((int)$order->status !== 0){
            $this->echo_error('订单已支付或已取消');
        }
        //留 30 秒余量，避免用户刚打开支付窗口订单就超时
        $expireAt = (int)$order->created_ts + $this->wxpay->unpaidMinutes() * 60;
        if(time() > $expireAt - 30){
            $this->echo_error('支付已超时，请重新下单');
        }
        $params = $this->wxpay->jsapiPay($order->order_no,'亲点外卖-'.$order->shop_name,(int)$order->pay_total,$order->openid,$expireAt);
        if(!$params){
            $this->echo_error('发起支付失败，请稍后重试',502);
        }
        $this->echo_json(['appId'=>$this->config->wechat->appid] + $params);
    }

    /**
     * 支付后查单：小程序 wx.requestPayment 成功后调用，不用等微信回调就能把订单改为已支付
     * POST /pay/check  {"orderNo": "订单号"}  请求头 X-Token
     * 返回 {"paid": 是否已支付}
     */
    public function check(): void
    {
        $order = $this->findOrder();
        if((int)$order->status === 0 && $this->wxpay->enabled()){
            $tx = $this->wxpay->query($order->order_no);
            if($tx && ($tx['trade_state'] ?? '') === 'SUCCESS'){
                $this->applyPaid($tx);
            }
            $order = $this->findOrder();
        }
        $this->echo_json(['paid'=>$order->paid === 't']);
        $this->printAfterResponse();
    }

    /**
     * 微信支付结果回调（notify_url），不需要登录，靠验签保证来源
     * 处理成功回 204；验签失败回 401，数据库出错回 500，微信会按间隔重试
     * POST /pay/notify
     */
    public function notify(): void
    {
        $headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [],CASE_LOWER);
        $tx = $this->wxpay->enabled() ? $this->wxpay->parseNotify($headers,(string)file_get_contents('php://input')) : null;
        if(!$tx){
            error_log('[wxpay] 回调验签或解密失败');
            $this->notifyFail(401,'签名错误');
        }
        if(($tx['trade_state'] ?? '') === 'SUCCESS' && !$this->applyPaid($tx)){
            $this->notifyFail(500,'处理失败');
        }
        http_response_code(204);
        $this->printAfterResponse();
    }

    /**
     * 把微信确认付款成功的订单改为待接单。回调和查单共用，可以重复调用
     * 商户号、小程序、金额都要对得上；异常情况写日志并返回 true（重试也没用，需要人工处理）
     * @param array $tx 微信支付订单（查单结果或回调解密结果）
     * @return bool 数据库出错时返回 false
     */
    private function applyPaid(array $tx): bool
    {
        $orderNo = $tx['out_trade_no'] ?? '';
        if(!is_string($orderNo) || !preg_match('/^\d{1,32}$/',$orderNo)){
            error_log('[wxpay] 订单号异常: '.json_encode($tx,JSON_UNESCAPED_UNICODE));
            return true;
        }
        $order = $this->db->select_one('order',['order_no'=>$orderNo],'id,shop_id,status,pay_total');
        if(!$order){
            error_log("[wxpay] 收到付款但订单不存在: $orderNo");
            return true;
        }
        if(($tx['mchid'] ?? '') !== $this->config->wxpay->mchid || ($tx['appid'] ?? '') !== $this->config->wechat->appid
            || (int)($tx['amount']['total'] ?? -1) !== (int)$order->pay_total){
            error_log("[wxpay] 付款信息与订单不符，需要人工核对: $orderNo ".json_encode($tx,JSON_UNESCAPED_UNICODE));
            return true;
        }
        $status = (int)$order->status;
        if($status === 0){
            $paidAt = isset($tx['success_time']) && strtotime($tx['success_time']) ? date('c',strtotime($tx['success_time'])) : date('c');
            //带上 status=0 条件，回调和查单同时到达时只会改一次
            $n = $this->db->update('order',"where id=$order->id and status=0",[
                'status'=>1,
                'paid_at'=>$paidAt,
                'pay_type'=>'wechat',
                'transaction_id'=>(string)($tx['transaction_id'] ?? ''),
            ]);
            if($n === 1){
                $this->afterPaid((int)$order->id,(int)$order->shop_id);
                return true;
            }
            //没改到：可能刚被另一个请求改掉了，重新看一下状态
            $status = (int)$this->db->select_one('order',['id'=>(int)$order->id],'status');
            if($status === 0){
                return false;
            }
        }
        if($status === 9){
            //下单时设了支付截止时间，正常不会发生；发生了需要在商户平台给用户退款
            error_log("[wxpay] 已取消的订单收到付款，需要退款: $orderNo transaction_id=".($tx['transaction_id'] ?? ''));
        }
        return true;
    }

    /**
     * 订单刚付款成功（每单只会执行一次）：编当日流水号，生成小票打印任务
     * 打印要等应答发出后再做（printAfterResponse），不让微信回调和小程序等着
     * @param int $orderId
     * @param int $shopId
     */
    private function afterPaid(int $orderId, int $shopId): void
    {
        $order = $this->db->tablePre.'order';
        //流水号：每家店每天（北京时间）从 1 开始；按商户加事务锁，同时付款的两单不会拿到同一个号
        $this->db->query('BEGIN');
        $this->db->query("select pg_advisory_xact_lock(hashtext('qd_serial_no'),$shopId)");
        $this->db->query("update $order set serial_no=(select coalesce(max(serial_no),0)+1 from $order where shop_id=$shopId and id<>$orderId "
            ."and paid_at at time zone 'Asia/Shanghai' >= date_trunc('day',now() at time zone 'Asia/Shanghai')) where id=$orderId");
        $this->db->query('COMMIT');
        if(inClass('printer')->enqueue($this->db,$orderId)){
            $this->printOrderId = $orderId;
        }
    }

    //本次请求里刚付款、有打印任务的订单
    private int $printOrderId = 0;

    /**
     * 应答发出去之后再打印小票：先把响应交给 php-fpm 结束请求，再调用芯烨云
     * 打印失败的由 tools/cron_print.php 重试
     */
    private function printAfterResponse(): void
    {
        if(!$this->printOrderId){
            return;
        }
        if(function_exists('fastcgi_finish_request')){
            fastcgi_finish_request();
        }
        inClass('printer')->printOrder($this->db,$this->printOrderId);
    }

    /**
     * 当前用户的订单（POST 的 orderNo），找不到直接输出错误；先把超时未付的订单取消掉
     * @return object
     */
    private function findOrder(): object
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        $orderNo = json()->orderNo ?? null;
        if(!is_string($orderNo) || !preg_match('/^\d{1,32}$/',$orderNo)){
            $this->echo_error('参数错误');
        }
        $this->wxpay->expireUnpaid($this->db);
        $pre = $this->db->tablePre;
        //order_no 已校验为纯数字
        $order = $this->db->fetch_object($this->db->query("select o.id,o.order_no,o.status,o.pay_total,o.paid_at is not null as paid,"
            ."extract(epoch from o.created_at)::bigint as created_ts,s.name as shop_name,u.openid "
            ."from {$pre}order o join {$pre}shop s on s.id=o.shop_id join {$pre}user u on u.id=o.user_id "
            ."where o.order_no='$orderNo' and o.user_id=$uid"))[0] ?? null;
        if(!$order){
            $this->echo_error('订单不存在',404);
        }
        return $order;
    }

    /**
     * 回调处理失败时的应答，微信收到 4xx/5xx 会重试
     * @param int $status
     * @param string $message
     */
    private function notifyFail(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['code'=>'FAIL','message'=>$message],JSON_UNESCAPED_UNICODE);
        exit;
    }
}
