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

    public function __construct($params = '')
    {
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
        $q = $db->query("select id,order_no,shop_id,deliveryer_id,status,paid_at,refund_status,is_settled,store_income,deliveryer_fee,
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
        $remark = '订单 '.$o->order_no.' 完成入账';
        $parts = [['store',(int)$o->shop_id,cls_order::yuan($o->store_income)],['agent',1,cls_order::yuan($o->agent_income)]];
        if((int)$o->deliveryer_id > 0){
            $parts[] = ['deliveryer',(int)$o->deliveryer_id,cls_order::yuan($o->deliveryer_fee)];
        }
        if((int)$o->is_settled !== 1){
            foreach ($parts as [$type,$id,$amount]){
                if((float)$amount == 0)continue;
                $err = $this->change($db,$type,$id,(string)$amount,$remark);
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
        $ownerId = $bearer === 'store' ? (int)$o->shop_id : 1;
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
     * 改余额 + 写明细，必须在事务里调用；余额不允许变成负数
     */
    private function change(cls_postgresql $db, string $ownerType, int $ownerId, string $amount, string $remark): string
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
        $q = $db->query("update $table set balance=balance+$amt::numeric where id=$ownerId and balance+$amt::numeric>=0 returning balance");
        $row = $q ? pg_fetch_object($q) : null;
        if(!$row){
            return '账户不存在或余额不足';
        }
        $ok = $db->query('insert into qd_account_log (owner_type,owner_id,amount,balance_after,remark) values ('
            .$db->quote($ownerType).",$ownerId,$amt::numeric,".$db->quote($row->balance).'::numeric,'.$db->quote(mb_substr($remark,0,255)).')');
        return $ok ? '' : '保存失败';
    }
}
