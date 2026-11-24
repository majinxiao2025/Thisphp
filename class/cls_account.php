<?php
//分账金额换算用到 cls_order::yuan()，定时任务等场景不一定已加载
require_once __DIR__.'/cls_order.php';
/**
 * 商户/配送员/平台账户：提现审核、余额变动、订单分账与退款
 * 余额单位是元(numeric)；订单 qd_order 的金额单位是分，入账时用 cls_order::yuan() 换算
 * 余额只能在这里改：事务 + 行锁，余额和明细同时落库
 * 2026-10-22
 */
class cls_account
{
    //owner_type => 余额所在的表
    private array $owners = ['store'=>'qd_store','deliveryer'=>'qd_deliveryer','agent'=>'qd_agent'];

    /**
     * 订单归哪个代理：订单所在学校的代理（qd_school.agent_id）；没有学校的单（跑腿等）归 1 号代理
     * 多代理 2026-11-17；shop_admin、定时任务也走这里分账
     */
    public static function agentOfOrder(cls_postgresql $db, int $orderId): int
    {
        $id = (int)($db->rows("select sc.agent_id from qd_order o join qd_school sc on sc.id=o.school_id where o.id=$orderId")[0]->agent_id ?? 0);
        return $id > 0 ? $id : 1;
    }

    /**
     * 顾客申请退款的时间（SQL 表达式，订单表别名 o）：qd_order 没有申请时间列，取 api clr_order::refund() 写的「顾客申请退款」日志，
     * 顾客每单只能申请一次（申请时要求 refund_status=0）。商户后台显示自动退款倒计时也用它
     */
    public const REFUND_APPLY_AT = "(select max(l.created_at) from qd_order_log l where l.order_id=o.id and l.operator='顾客' and l.content like '顾客申请退款%')";

    public function __construct($params = '')
    {
    }

    /**
     * 这条退款申请到时间后会不会自动退款：顾客自己申请的（不是平台取消时没退成的那种）、微信支付的
     * @param object $o 含 refund_status、refund_reason、pay_type、transaction_id
     */
    public static function autoRefundable(object $o): bool
    {
        return (int)$o->refund_status === 1 && str_starts_with((string)$o->refund_reason,'顾客申请：')
            && ($o->pay_type ?? '') === 'wechat' && (string)($o->transaction_id ?? '') !== '';
    }

    /**
     * 顾客申请退款后商家超过 $minutes 分钟没同意也没拒绝的，自动同意，按申请的金额原路退款（2026-11-16）
     * 定时任务 tools/cron_auto_finish.php 每分钟调一次，分钟数是「订单相关设置」的 refund_auto_agree
     * - 没分账的：锁住订单 → 微信退款 → 改状态（整单退款同时取消订单），和商家后台「同意退款」相同；锁住期间商家同意/拒绝会等这边做完再判断，不会退了钱又被拒
     * - 已分账的：走 refundSettled()，由商户承担、从商户余额扣回（商户余额不够时留给平台在退款单里处理）
     * 微信没受理的这一轮不改，下一分钟再试；退款单号固定「订单号R」，重复请求微信只退一次
     * @param cls_postgresql $db
     * @param int $minutes
     * @return string[] 每单一行结果，给定时任务写日志
     */
    public function autoRefund(cls_postgresql $db, int $minutes): array
    {
        if($minutes <= 0){
            return [];
        }
        if(!class_exists('cls_wxpay')){
            require_once __DIR__.'/cls_wxpay.php';
        }
        $wxpay = new cls_wxpay();
        if(!$wxpay->enabled()){
            return ['微信支付没有配置好，跳过自动退款'];
        }
        $rows = $db->rows("select o.id,o.order_no,o.refund_status,o.refund_reason,o.pay_type,o.transaction_id,o.is_settled from qd_order o
            where o.refund_status=1 and o.paid_at is not null and o.refund_reason like '顾客申请：%' and o.pay_type='wechat' and o.transaction_id<>''
            and ".self::REFUND_APPLY_AT." < now() - make_interval(mins => $minutes) order by o.id limit 100");
        $operator = "系统（商家 {$minutes} 分钟内没处理）";
        $refund = fn($o) => $wxpay->refund($o->order_no,(int)$o->pay_total,(int)$o->refund_amount,'商家超时未处理，自动退款');
        $out = [];
        foreach ($rows as $r){
            $id = (int)$r->id;
            if((int)$r->is_settled === 1){
                $err = $this->refundSettled($db,$id,'store',$operator,$refund);
                $out[] = "订单 $r->order_no ".($err === '' ? '已自动退款（已分账，从商户余额扣回）' : "自动退款失败：$err");
                continue;
            }
            $db->query('BEGIN');
            $q = $db->query("select id,order_no,pay_total,refund_amount,refund_status,refund_reason,pay_type,transaction_id,is_settled from qd_order where id=$id for update");
            $o = $q ? pg_fetch_object($q) : null;
            if(!$o || !self::autoRefundable($o) || (int)$o->is_settled !== 0){
                $db->query('ROLLBACK');
                continue; //刚好被商家或平台处理了、或者刚分账（下一轮走分账的路子）
            }
            if((int)$o->refund_amount <= 0 || (int)$o->refund_amount > (int)$o->pay_total){
                $db->query('ROLLBACK');
                $out[] = "订单 $o->order_no 退款金额不正确，留给平台处理";
                continue;
            }
            if(!$refund($o)){
                $db->query('ROLLBACK');
                $out[] = "订单 $o->order_no 微信退款没有受理，下一分钟再试";
                continue;
            }
            $ok = $db->query("update qd_order set refund_status=2,status=case when refund_amount>=pay_total then 9 else status end,
                canceled_at=case when refund_amount>=pay_total then now() else canceled_at end,is_remind=case when refund_amount>=pay_total then 0 else is_remind end where id=$id")
                && $db->query("insert into qd_order_log (order_id,content,operator) values ($id,"
                    .$db->quote("商家 {$minutes} 分钟内没有处理退款申请，系统自动同意，已原路退款 ¥".cls_order::yuan($o->refund_amount)).",'系统')");
            $db->query($ok ? 'COMMIT' : 'ROLLBACK');
            //微信已经受理了但状态没保存上：下一轮会再请求一次（同一个退款单号微信不会重复退），再保存状态
            $out[] = "订单 $o->order_no ".($ok ? '已自动退款 ¥'.cls_order::yuan($o->refund_amount) : '微信已受理退款，但保存状态失败，下一分钟重试');
        }
        return $out;
    }

    /**
     * 处理一条提现申请
     * 申请时已从余额扣款，所以"已打款"只改状态；"驳回"要把钱退回余额并记明细
     * @param cls_postgresql $db
     * @param string $ownerType store|deliveryer
     * @param int $cashId
     * @param bool $pass true已打款 false驳回
     * @param string $remark
     * @return string 空串成功，否则是错误信息
     */
    public function handleCash(cls_postgresql $db, string $ownerType, int $cashId, bool $pass, string $remark): string
    {
        if(!isset($this->owners[$ownerType])){
            return '类型错误';
        }
        $db->query('BEGIN');
        $q = $db->query("select id,owner_id,amount,status from qd_cash where id=$cashId and owner_type=".$db->quote($ownerType).' for update');
        $cash = $q ? pg_fetch_object($q) : null;
        if(!$cash || (int)$cash->status !== 0){
            $db->query('ROLLBACK');
            return '该申请不存在或已处理';
        }
        if(!$pass){
            $err = $this->change($db,$ownerType,(int)$cash->owner_id,$cash->amount,'提现驳回退回'.($remark!==''?'：'.$remark:''));
            if($err !== ''){
                $db->query('ROLLBACK');
                return $err;
            }
        }
        $ok = $db->query('update qd_cash set status='.($pass ? 1 : 2).', remark='.$db->quote($remark).", handled_at=now() where id=$cashId");
        if(!$ok){
            $db->query('ROLLBACK');
            return '保存失败';
        }
        $db->query('COMMIT');
        return '';
    }

    /**
     * 提现打款到支付宝（cls_alipay 单笔转账），收款账户是支付宝的待处理申请才能用
     * 到账金额 = 提现金额 - 手续费；同一笔提现的支付宝单号固定为 qdcash+id，重复点不会重复打款，结果不确定时再点会查询
     * 转账请求期间锁住这条申请，并发点击只有一个在打款
     * @param cls_postgresql $db
     * @param string $ownerType store|deliveryer
     * @param int $cashId
     * @return string 空串表示已到账，否则是原因（申请仍是待处理，可以重试或驳回）
     */
    public function payAlipay(cls_postgresql $db, string $ownerType, int $cashId): string
    {
        if(!isset($this->owners[$ownerType])){
            return '类型错误';
        }
        require_once __DIR__.'/cls_alipay.php';
        $alipay = new cls_alipay($db);
        if(!$alipay->enabled()){
            return '支付宝转账没有开启或没配置好，请到「系统设置 → 支付宝转账」配置';
        }
        $db->query('BEGIN');
        $q = $db->query("select id,amount,fee,account_type,account_no,account_name,status from qd_cash where id=$cashId and owner_type=".$db->quote($ownerType).' for update');
        $cash = $q ? pg_fetch_object($q) : null;
        if(!$cash || (int)$cash->status !== 0){
            $db->query('ROLLBACK');
            return '该申请不存在或已处理';
        }
        if($cash->account_type !== 'alipay' || trim($cash->account_no) === '' || trim($cash->account_name) === ''){
            $db->query('ROLLBACK');
            return '收款账户不是支付宝，或没有填支付宝账号和真实姓名';
        }
        $amount = number_format((float)$cash->amount - (float)$cash->fee,2,'.','');
        if((float)$amount < 0.1){
            $db->query('ROLLBACK');
            return '到账金额不足 0.1 元，支付宝不能转账';
        }
        $res = $alipay->transfer('qdcash'.$cashId,$amount,trim($cash->account_no),trim($cash->account_name),'亲点提现 #'.$cashId);
        if($res['status'] === 'success'){
            $ok = $db->query("update qd_cash set status=1,transfer_no=".$db->quote($res['orderId']).",transfer_error='',remark=".$db->quote('支付宝转账 '.$amount.' 元').",handled_at=now() where id=$cashId");
            $db->query($ok ? 'COMMIT' : 'ROLLBACK');
            //钱已经转出去了，状态没改成功时提示人工核对
            return $ok ? '' : '支付宝已到账，但保存状态失败，请点「已打款」标记';
        }
        $db->query("update qd_cash set transfer_error=".$db->quote(mb_substr($res['msg'],0,255))." where id=$cashId");
        $db->query('COMMIT');
        return $res['msg'];
    }

    /**
     * 调整余额(后台手动加减款)，自带事务
     * @param cls_postgresql $db
     * @param string $ownerType
     * @param int $ownerId
     * @param string $amount 正数加款 负数扣款
     * @param string $remark
     * @return string 空串成功，否则是错误信息
     */
    public function adjust(cls_postgresql $db, string $ownerType, int $ownerId, string $amount, string $remark): string
    {
        if(!isset($this->owners[$ownerType])){
            return '类型错误';
        }
        $db->query('BEGIN');
        $err = $this->change($db,$ownerType,$ownerId,$amount,$remark);
        $db->query($err === '' ? 'COMMIT' : 'ROLLBACK');
        return $err;
    }

    /**
     * 订单完成并分账：商户、配送员、代理三方入账，同一个事务里完成，is_settled 防重复
     * 外卖单入账前先按设置算出分账金额写回订单（split()），顾客端下单时不算这些字段
     * @param cls_postgresql $db
     * @param int $orderId
     * @param string $operator
     * @return string 空串成功，否则是错误信息
     * 2026-10-22
     */
    public function settleOrder(cls_postgresql $db, int $orderId, string $operator): string
    {
        $db->query('BEGIN');
        //qd_order 金额单位是分，入账前换算成元
        $q = $db->query("select id,order_no,type,shop_id,deliveryer_id,status,paid_at,refund_status,refund_amount,is_settled,items_total,box_fee,delivery_fee,pay_total,store_income,deliveryer_fee,
            agent_fee+agent_delivery_income-agent_subsidy-platform_fee-deliveryer_fee as agent_income
            from qd_order where id=$orderId for update");
        $o = $q ? pg_fetch_object($q) : null;
        if(!$o || !in_array((int)$o->status,[1,2,3],true)){
            $db->query('ROLLBACK');
            return '订单不存在或已完成/已取消';
        }
        if($o->paid_at === null){
            $db->query('ROLLBACK');
            return '订单未支付，不能完成';
        }
        if((int)$o->refund_status === 1){
            $db->query('ROLLBACK');
            return '订单有未处理的退款申请，请先处理';
        }
        if((int)$o->is_settled !== 1 && in_array($o->type,['takeout','dinein'],true)){
            $o = $o->type === 'dinein' ? $this->splitDinein($db,$o) : $this->split($db,$o);
            if(!$o){
                $db->query('ROLLBACK');
                return '计算分账金额失败';
            }
        }
        $remark = '订单 '.$o->order_no.' 完成入账';
        //代理收入记到订单所在学校的代理名下（多代理 2026-11-17，以前固定 1 号）
        $parts = [['store',(int)$o->shop_id,cls_order::yuan($o->store_income)],['agent',self::agentOfOrder($db,$orderId),cls_order::yuan($o->agent_income)]];
        if((int)$o->deliveryer_id > 0){
            $parts[] = ['deliveryer',(int)$o->deliveryer_id,cls_order::yuan($o->deliveryer_fee)];
        }
        if((int)$o->is_settled !== 1){
            foreach ($parts as [$type,$id,$amount]){
                if((float)$amount == 0)continue;
                //平台付给配送员的配送费可能多于平台这单的收入，平台账户允许为负
                $err = $this->change($db,$type,$id,(string)$amount,$remark,$type === 'agent');
                if($err !== ''){
                    $db->query('ROLLBACK');
                    return ['store'=>'商户','agent'=>'平台','deliveryer'=>'配送员'][$type].'入账失败：'.$err;
                }
            }
        }
        if(!$db->query("update qd_order set status=4,is_settled=1,is_remind=0,finished_at=now() where id=$orderId")){
            $db->query('ROLLBACK');
            return '保存失败';
        }
        $db->query("insert into qd_order_log (order_id,content,operator) values ($orderId,'订单完成，已分账入账',".$db->quote($operator).')');
        $db->query('COMMIT');
        return '';
    }

    /**
     * 堂食单的分账金额（单位分）：不抽佣、没有配送费和配送员，见 splitDinein() 里的说明
     */
    private function splitDinein(cls_postgresql $db, object $o): ?object
    {
        //堂食单（商户后台桌码扫码点餐，2026-11-20）：平台不抽佣、没有配送，实付（减去完成前已退的）全部归商户
        $refunded = (int)$o->refund_status === 2 ? min((int)$o->pay_total,(int)($o->refund_amount ?? 0)) : 0;
        $storeIncome = max(0,(int)$o->pay_total - $refunded);
        $ok = $db->query("update qd_order set agent_fee=0,agent_delivery_income=0,deliveryer_fee=0,"
            ."store_income=$storeIncome,agent_subsidy=0,platform_fee=0 where id=".(int)$o->id);
        if(!$ok){
            return null;
        }
        $o->store_income = $storeIncome;
        $o->deliveryer_fee = 0;
        $o->agent_income = 0;
        return $o;
    }

    /**
     * 外卖单的分账金额（单位分），按总后台「商户批量设置」「配送员批量设置」写在商户、配送员上的设置计算，没设置的用默认值
     * - 平台抽佣 agent_fee：商户佣金设置，按商品金额百分比或每单固定金额，不低于最低抽成，不超过商品金额
     *   （抽成项目勾了餐盒费时餐盒费也参与百分比抽成；顾客端没有包装费；勾了配送费时，店内配送模式的配送费也参与百分比抽成）
     * - 平台配送费收入 agent_delivery_income：平台配送模式下顾客付的配送费，加上商家额外承担的配送费；店内配送模式配送费归商户
     * - 配送员配送费 deliveryer_fee：配送员的「平台给配送员每单支付金额」，加上商户设置里平台额外补贴配送员的金额；
     *   没设置的按订单配送费提成 100%（配送费归骑手，2026-11-01）
     * - 商户收入 store_income = 实付 - 平台抽佣 - 平台配送费收入，不小于 0
     * 平台实际到账 = agent_fee + agent_delivery_income - agent_subsidy - platform_fee - deliveryer_fee
     * @param cls_postgresql $db 调用方已开启事务
     * @param object $o settleOrder() 查出的订单
     * @return object|null 写回订单后重新查出的订单（字段同 settleOrder()），失败返回 null
     */
    private function split(cls_postgresql $db, object $o): ?object
    {
        $fen = fn($yuan) => (int)round((float)$yuan * 100);
        $q = $db->query('select delivery_mode,settings from qd_store where id='.(int)$o->shop_id);
        $store = $q ? pg_fetch_object($q) : null;
        $ss = ($store && $store->settings) ? (json_decode($store->settings,true) ?: []) : [];
        $ds = [];
        if((int)$o->deliveryer_id > 0){
            $q = $db->query('select settings from qd_deliveryer where id='.(int)$o->deliveryer_id);
            $d = $q ? pg_fetch_object($q) : null;
            $ds = ($d && $d->settings) ? (json_decode($d->settings,true) ?: []) : [];
        }
        //完成前已经部分退款（顾客申请退部分菜品并已退款）的，退掉的钱不再分给商户，抽佣也按退款后的菜品金额算 2026-10-31
        $refunded = (int)$o->refund_status === 2 ? min((int)$o->pay_total,(int)($o->refund_amount ?? 0)) : 0;
        $items = max(0,(int)$o->items_total - $refunded);
        $delivery = (int)$o->delivery_fee;
        $pay = (int)$o->pay_total - $refunded;
        $storeDelivers = (int)($store->delivery_mode ?? 1) === 2;

        //平台抽佣
        if(($ss['commission_type'] ?? 'percent') === 'fixed'){
            $commission = $fen($ss['commission_rate'] ?? 0);
        }else{
            $base = 0;
            $chosen = (array)($ss['commission_items'] ?? ['goods']);
            if(in_array('goods',$chosen,true)){
                $base += $items;
            }
            if(in_array('box',$chosen,true)){
                $base += (int)($o->box_fee ?? 0);
            }
            if($storeDelivers && in_array('delivery',$chosen,true)){
                $base += $delivery;
            }
            $commission = (int)round($base * (float)($ss['commission_rate'] ?? 0) / 100);
        }
        //不超过参与抽成的金额：商品金额，抽成项目勾了餐盒费时再加上餐盒费
        $cap = $items + (in_array('box',(array)($ss['commission_items'] ?? ['goods']),true) ? (int)($o->box_fee ?? 0) : 0);
        $commission = min($cap,max($commission,$fen($ss['commission_min'] ?? 0)));

        //平台配送费收入
        $deliveryIncome = ($storeDelivers ? 0 : $delivery) + $fen($ss['store_extra_fee'] ?? 0);

        //配送员配送费：没有配送员（店内配送等）就没有
        $rider = 0;
        if((int)$o->deliveryer_id > 0){
            $value = (float)($ds['fee_value'] ?? 100);
            $rider = match($ds['fee_mode'] ?? 'delivery_percent'){
                'delivery_percent'=>(int)round($delivery * $value / 100),
                'order_percent'=>(int)round($pay * $value / 100),
                default=>$fen($value),
            } + $fen($ss['rider_subsidy'] ?? 0);
        }

        $storeIncome = max(0,$pay - $commission - $deliveryIncome);
        $ok = $db->query("update qd_order set agent_fee=$commission,agent_delivery_income=$deliveryIncome,deliveryer_fee=$rider,"
            ."store_income=$storeIncome,agent_subsidy=0,platform_fee=0 where id=".(int)$o->id);
        if(!$ok){
            return null;
        }
        $o->store_income = $storeIncome;
        $o->deliveryer_fee = $rider;
        $o->agent_income = $commission + $deliveryIncome - $rider;
        return $o;
    }

    /**
     * 已完成分账订单的退款：退款金额由商户或平台承担，从承担方余额扣回
     * 配送员已完成配送，配送费不扣回；承担方余额不足时整笔不执行
     * $refund 在扣款之后、提交之前调用(原路退给顾客)，返回 false 时整笔回滚，承担方余额不会白扣
     * @param cls_postgresql $db
     * @param int $orderId
     * @param string $bearer store 商户承担 | agent 平台承担
     * @param string $operator
     * @param callable|null $refund fn(object $order): bool，order 含 order_no/pay_total/refund_amount/pay_type/transaction_id
     * @return string 空串成功，否则是错误信息
     * 2026-10-23
     * update 2026-10-25 加 $refund，接入微信原路退款
     */
    public function refundSettled(cls_postgresql $db, int $orderId, string $bearer, string $operator, ?callable $refund = null): string
    {
        if(!in_array($bearer,['store','agent'],true)){
            return '请选择退款承担方';
        }
        $db->query('BEGIN');
        $q = $db->query("select id,order_no,shop_id,pay_total,refund_amount,refund_status,is_settled,pay_type,transaction_id from qd_order where id=$orderId for update");
        $o = $q ? pg_fetch_object($q) : null;
        if(!$o || (int)$o->refund_status !== 1 || (int)$o->is_settled !== 1){
            $db->query('ROLLBACK');
            return '退款申请不存在、已处理，或订单尚未分账';
        }
        if((int)$o->refund_amount <= 0 || (int)$o->refund_amount > (int)$o->pay_total){
            $db->query('ROLLBACK');
            return '退款金额不正确(应大于 0 且不超过实付金额)';
        }
        $who = $bearer === 'store' ? '商户' : '平台';
        $ownerId = $bearer === 'store' ? (int)$o->shop_id : self::agentOfOrder($db,$orderId);
        $amount = cls_order::yuan($o->refund_amount);
        if($ownerId <= 0){
            $db->query('ROLLBACK');
            return '该订单没有商户，请选择平台承担';
        }
        $err = $this->change($db,$bearer,$ownerId,'-'.$amount,'订单 '.$o->order_no.' 退款('.$who.'承担)');
        if($err !== ''){
            $db->query('ROLLBACK');
            return $who.'扣款失败：'.$err;
        }
        if(!$db->query("update qd_order set refund_status=2 where id=$orderId")){
            $db->query('ROLLBACK');
            return '保存失败';
        }
        if($refund && !$refund($o)){
            $db->query('ROLLBACK');
            return '微信退款没有受理，余额没有扣，请稍后重试';
        }
        $db->query("insert into qd_order_log (order_id,content,operator) values ($orderId,".$db->quote('同意退款 ¥'.$amount.'，由'.$who.'承担，已从'.$who.'余额扣回').','.$db->quote($operator).')');
        $db->query('COMMIT');
        return '';
    }

    /**
     * 商户（商户后台）、配送员（配送端）申请提现到自己的支付宝，规则按代理后台的提现设置：
     *   商户：qd_store 的 cash_min、cash_fee_rate、cash_cycle_days 列，settings 的 cash_fee_min、cash_fee_max（商户批量设置 → 商户账户提现设置）
     *   配送员：settings 的 cash_min、cash_fee_rate、cash_fee_min、cash_fee_max、cash_audit（配送员批量设置 → 配送员提现设置）
     * 同一时间只能有一笔待处理的申请；配送员设置为「极速到账」并且支付宝转账已开启时，申请后马上打款
     * @param cls_postgresql $db
     * @param string $ownerType store|deliveryer
     * @param int $ownerId
     * @param string $amount 提现金额（元）
     * @return string 空串成功，否则是原因
     */
    public function applyAlipayCash(cls_postgresql $db, string $ownerType, int $ownerId, string $amount): string
    {
        $table = ['store'=>'qd_store','deliveryer'=>'qd_deliveryer'][$ownerType] ?? null;
        if(!$table || !preg_match('/^\d{1,8}(\.\d{1,2})?$/',$amount) || (float)$amount <= 0){
            return '请填写正确的提现金额';
        }
        $cols = $ownerType === 'store' ? 'balance,alipay_account,alipay_name,settings,cash_min,cash_fee_rate,cash_cycle_days' : 'balance,alipay_account,alipay_name,settings';
        $q = $db->query("select $cols from $table where id=$ownerId");
        $o = $q ? pg_fetch_object($q) : null;
        if(!$o){
            return '账户不存在';
        }
        if(trim($o->alipay_account) === '' || trim($o->alipay_name) === ''){
            return '请先填写支付宝收款账号和真实姓名';
        }
        $set = json_decode((string)$o->settings,true) ?: [];
        $min = (float)($o->cash_min ?? $set['cash_min'] ?? 0);
        $rate = (float)($o->cash_fee_rate ?? $set['cash_fee_rate'] ?? 0);
        $feeMin = (float)($set['cash_fee_min'] ?? 0);
        $feeMax = (float)($set['cash_fee_max'] ?? 0);
        if((float)$amount < max($min,0.1)){
            return '最低提现 '.number_format(max($min,0.1),2,'.','').' 元';
        }
        if((float)$amount > (float)$o->balance){
            return '余额不足，可提现 '.number_format((float)$o->balance,2,'.','').' 元';
        }
        if($db->select_count('cash',"where owner_type='$ownerType' and owner_id=$ownerId and status=0")){
            return '还有一笔提现在处理中，处理完再申请';
        }
        $days = (int)($o->cash_cycle_days ?? 0);
        if($days > 0 && $db->select_count('cash',"where owner_type='$ownerType' and owner_id=$ownerId and status<>2 and created_at > now() - interval '$days days'")){
            return "每 $days 天只能提现一次";
        }
        $fee = round((float)$amount * $rate / 100,2);
        $fee = max($fee,$feeMin);
        if($feeMax > 0){
            $fee = min($fee,$feeMax);
        }
        if($fee >= (float)$amount){
            return '提现金额要大于手续费 '.number_format($fee,2,'.','').' 元';
        }
        $err = $this->applyCash($db,$ownerType,$ownerId,$amount,number_format($fee,2,'.',''),
            ['type'=>'alipay','no'=>trim($o->alipay_account),'name'=>trim($o->alipay_name)]);
        if($err !== '' || $ownerType !== 'deliveryer' || ($set['cash_audit'] ?? 'audit') !== 'instant'){
            return $err;
        }
        //极速到账：马上打款，打款失败的留在待处理，平台在代理后台处理
        $id = (int)pg_fetch_result($db->query("select max(id) from qd_cash where owner_type='deliveryer' and owner_id=$ownerId and status=0"),0,0);
        $this->payAlipay($db,'deliveryer',$id);
        return '';
    }

    /**
     * 申请提现：扣余额 + 写提现记录(待处理)，同一个事务
     * @param cls_postgresql $db
     * @param string $ownerType
     * @param int $ownerId
     * @param string $amount 提现金额(正数)
     * @param string $fee 手续费
     * @param array $account ['type'=>,'no'=>,'name'=>]
     * @return string 空串成功，否则是错误信息
     * 2026-10-22
     */
    public function applyCash(cls_postgresql $db, string $ownerType, int $ownerId, string $amount, string $fee, array $account): string
    {
        if(!isset($this->owners[$ownerType]) || (float)$amount <= 0){
            return '金额不正确';
        }
        $db->query('BEGIN');
        $err = $this->change($db,$ownerType,$ownerId,'-'.$amount,'申请提现');
        if($err !== ''){
            $db->query('ROLLBACK');
            return $err;
        }
        $ok = $db->query('insert into qd_cash (owner_type,owner_id,amount,fee,account_type,account_no,account_name) values ('
            .$db->quote($ownerType).",$ownerId,".$db->quote($amount).'::numeric,'.$db->quote($fee).'::numeric,'
            .$db->quote($account['type']).','.$db->quote($account['no']).','.$db->quote($account['name']).')');
        $db->query($ok ? 'COMMIT' : 'ROLLBACK');
        return $ok ? '' : '保存失败';
    }

    /**
     * 改余额 + 写明细，必须在事务里调用；余额不允许变成负数（订单分账给平台账户入账时 $allowNegative 允许）
     */
    private function change(cls_postgresql $db, string $ownerType, int $ownerId, string $amount, string $remark, bool $allowNegative = false): string
    {
        if(!is_numeric($amount) || (float)$amount == 0){
            return '金额不正确';
        }
        $table = $this->owners[$ownerType];
        if($ownerType === 'store'){
            //qd_store 是 qd_shop 的扩展表(同 id)，顾客端新建的店铺可能还没有扩展记录
            $db->query("insert into qd_store (id,status) select id,1 from qd_shop where id=$ownerId on conflict (id) do nothing");
        }
        $amt = $db->quote(number_format((float)$amount,2,'.',''));
        $check = $allowNegative ? '' : " and balance+$amt::numeric>=0";
        $q = $db->query("update $table set balance=balance+$amt::numeric where id=$ownerId$check returning balance");
        $row = $q ? pg_fetch_object($q) : null;
        if(!$row){
            return '账户不存在或余额不足';
        }
        $ok = $db->query('insert into qd_account_log (owner_type,owner_id,amount,balance_after,remark) values ('
            .$db->quote($ownerType).",$ownerId,$amt::numeric,".$db->quote($row->balance).'::numeric,'.$db->quote(mb_substr($remark,0,255)).')');
        return $ok ? '' : '保存失败';
    }
}
