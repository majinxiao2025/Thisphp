<?php
/**
 * 本店红包（商户出钱，只能在这家店用）：qd_coupon 是红包活动，qd_user_coupon 是发到用户手里的
 * 三种发法：newbie 新人红包（没下过单的用户打开小程序时自动发，每人只发一次）、claim 领券中心自己领、grant 代理后台发给指定用户
 * 发放时先给活动的 issued 加一（带总量条件，抢最后几张时不会超发），再写用户的红包，两步在同一个事务里
 * 下单使用、取消退回见 clr_order::create() 和 cls_qindian::returnCoupon()
 * 2026-10-31
 */
class cls_coupon
{
    public const TYPES = ['newbie'=>'新人红包','claim'=>'领券中心','grant'=>'后台发放'];
    //进行中的活动（表别名 c=qd_coupon）：开启、在活动时间内、还有余量
    public const ACTIVE = "c.status=1 and (c.start_at is null or c.start_at <= now()) and (c.end_at is null or c.end_at > now()) and (c.total=0 or c.issued < c.total)";

    /**
     * 给用户发一张红包
     * @param cls_postgresql $db
     * @param int $couponId
     * @param int $uid
     * @param string $source 来源说明，如「领券中心」「后台发放 admin」
     * @param bool $checkPerUser 是否检查每人限领（后台发放不检查）
     * @return string 空字符串成功，否则是不能发的原因
     */
    public function issue(cls_postgresql $db, int $couponId, int $uid, string $source, bool $checkPerUser = true): string
    {
        $pre = $db->tablePre;
        $db->query('BEGIN');
        //锁住这个用户领这个红包，同时点两次领取不会多领
        $db->query("select pg_advisory_xact_lock(hashtext('qd_coupon'),$uid)");
        $coupon = $db->fetch_object($db->query("select c.id,c.shop_id,c.name,c.amount,c.min_amount,c.valid_days,c.per_user from {$pre}coupon c where c.id=$couponId and ".self::ACTIVE))[0] ?? null;
        if(!$coupon){
            $db->query('ROLLBACK');
            return '红包已领完或活动已结束';
        }
        if($checkPerUser && (int)$db->select_count('user_coupon',"where coupon_id=$couponId and user_id=$uid") >= max(1,(int)$coupon->per_user)){
            $db->query('ROLLBACK');
            return '已经领过了';
        }
        $res = $db->query("update {$pre}coupon set issued=issued+1 where id=$couponId and (total=0 or issued < total)");
        if(!$res || pg_affected_rows($res) !== 1){
            $db->query('ROLLBACK');
            return '红包已领完';
        }
        $ok = $db->insert('user_coupon',[
            'user_id'=>$uid,
            'coupon_id'=>$couponId,
            'shop_id'=>(int)$coupon->shop_id,
            'name'=>$coupon->name,
            'amount'=>(int)$coupon->amount,
            'min_amount'=>(int)$coupon->min_amount,
            'expire_at'=>date('c',strtotime('today') + 86400 * max(1,(int)$coupon->valid_days) - 1), //有效到第 valid_days 天的 23:59:59
            'source'=>mb_substr($source,0,50),
        ]);
        if(!$ok){
            $db->query('ROLLBACK');
            return '发放失败，请重试';
        }
        $db->query('COMMIT');
        return '';
    }

    /**
     * 用户手里红包的输出格式
     * @param object $row qd_user_coupon 加上 shop_name、used（是否已用）、expired（是否过期）
     * @return array
     */
    public static function format(object $row): array
    {
        return [
            'id'=>(int)$row->id,
            'shopId'=>(int)$row->shop_id,
            'shopName'=>(string)($row->shop_name ?? ''),
            'name'=>(string)($row->name ?? ''),
            'amount'=>(int)$row->amount,
            'minAmount'=>(int)$row->min_amount,
            'expireAt'=>(string)$row->expire_date,
            'status'=>($row->used ?? 'f') === 't' ? 'used' : (($row->expired ?? 'f') === 't' ? 'expired' : 'usable'),
        ];
    }
}
