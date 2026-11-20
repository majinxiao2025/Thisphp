<?php
/**
 * 红包接口：领券中心、本店红包、领取、我的红包、下单可用的红包、新人红包
 * 红包都是某一家店的（商户出钱），只能在这家店用；规则见 class/cls_coupon.php
 * 2026-10-31
 */
class clr_coupon extends controller
{
    private cls_qindian $qindian;
    private cls_coupon $coupon;

    public function __construct()
    {
        parent::__construct();
        $this->qindian = inClass('qindian');
        $this->coupon = inClass('coupon');
    }

    /**
     * 领券中心：本校可见的商家正在发的红包（type=claim），按商家排序；登录了会标出已经领了几张
     * GET /coupon/center?school_id=1
     * 返回 [{id, shopId, shopName, shopLogo, name, amount, minAmount, validDays, claimed: 已领张数, canClaim}]
     */
    public function center(): void
    {
        $schoolId = cls_qindian::toId(get('school_id'));
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        $this->echo_json($this->claimable($this->qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT)));
    }

    /**
     * 本店可以领的红包，菜单页顶部显示
     * GET /coupon/shop?shop_id=1
     * 返回格式同 center
     */
    public function shop(): void
    {
        $shopId = cls_qindian::toId(get('shop_id'));
        $shop = $shopId ? $this->qindian->shop($this->db,$shopId) : null;
        $this->echo_json($shop ? $this->claimable([$shop]) : []);
    }

    /**
     * 领红包
     * POST /coupon/claim  {"couponId": 1}  请求头 X-Token
     */
    public function claim(): void
    {
        $uid = $this->requireUid();
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $couponId = cls_qindian::toId(json()->couponId ?? null);
        $coupon = $couponId ? $this->db->select_one('coupon',"where id=$couponId and type='claim'",'shop_id') : null;
        //只能领顾客端看得到的商家的
        if(!$coupon || !$this->qindian->shop($this->db,(int)$coupon)){
            $this->echo_error('红包不存在',404);
        }
        $err = $this->coupon->issue($this->db,$couponId,$uid,cls_coupon::TYPES['claim']);
        if($err !== ''){
            $this->echo_error($err);
        }
        $this->echo_json(null);
    }

    /**
     * 我的红包：可用的按快过期的在前，已用和已过期的只显示最近 30 天的
     * GET /coupon/mine?status=usable|used|expired
     */
    public function mine(): void
    {
        $uid = $this->requireUid();
        $where = match(get('status') ?? 'usable'){
            'usable'=>'uc.order_id=0 and uc.expire_at > now() order by uc.expire_at,uc.id',
            'used'=>"uc.order_id>0 and uc.used_at > now() - interval '30 days' order by uc.used_at desc",
            'expired'=>"uc.order_id=0 and uc.expire_at <= now() and uc.expire_at > now() - interval '30 days' order by uc.expire_at desc",
            default=>null,
        };
        if($where === null){
            $this->echo_error('参数错误');
        }
        $this->echo_json(array_map([cls_coupon::class,'format'],$this->userCoupons("uc.user_id=$uid and $where limit 100")));
    }

    /**
     * 下单时这家店能用的红包：没用过、没过期的，门槛按菜品金额判断；能用的在前，面额大的在前
     * GET /coupon/usable?shop_id=1&amount=菜品金额(分)
     * 返回 [{...我的红包格式, available: 是否达到门槛}]
     */
    public function usable(): void
    {
        $uid = $this->requireUid();
        $shopId = cls_qindian::toId(get('shop_id'));
        $amount = (int)(cls_qindian::toId(get('amount')) ?? 0);
        if(!$shopId){
            $this->echo_error('参数错误');
        }
        $list = array_map(fn($row)=>cls_coupon::format($row) + ['available'=>$amount >= (int)$row->min_amount],
            $this->userCoupons("uc.user_id=$uid and uc.shop_id=$shopId and uc.order_id=0 and uc.expire_at > now() order by uc.amount desc,uc.expire_at"));
        usort($list,fn($a,$b)=>$b['available'] <=> $a['available']);
        $this->echo_json($list);
    }

    /**
     * 新人红包：没下过单（没有付过款的订单）、也没领过新人红包的用户，发本校所有正在发的新人红包；每人只发一次
     * 小程序首页加载学校后调用，有发到的就弹窗提示
     * POST /coupon/newbie  {"schoolId": 1}  请求头 X-Token
     * 返回本次发到的红包（我的红包格式），没有发时为空数组
     */
    public function newbie(): void
    {
        $uid = $this->requireUid();
        $schoolId = cls_qindian::toId(json()->schoolId ?? null);
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        //小程序每次冷启动进首页只调一次这个接口（app.globalData.newbieChecked），顺便记一次「打开」给监控大屏
        //改小程序时别把这个调用去掉或做成缓存，否则打开次数统计会失效
        $this->logVisit(1,$uid,0,$schoolId);
        $source = cls_coupon::TYPES['newbie'];
        if($this->db->select_one('order',"where user_id=$uid and paid_at is not null",'id')
            || $this->db->select_one('user_coupon',"where user_id=$uid and source=".pg_escape_literal($source),'id')){
            $this->echo_json([]);
            return;
        }
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT);
        if(!$shops){
            $this->echo_json([]);
            return;
        }
        $ids = implode(',',array_column($shops,'id'));
        $issued = [];
        foreach ($this->db->select('coupon c',"where c.type='newbie' and c.shop_id in ($ids) and ".cls_coupon::ACTIVE.' order by c.id','c.id') as $c){
            if($this->coupon->issue($this->db,(int)$c->id,$uid,$source) === ''){
                $issued[] = (int)$c->id;
            }
        }
        $this->echo_json($issued ? array_map([cls_coupon::class,'format'],
            $this->userCoupons("uc.user_id=$uid and uc.coupon_id in (".implode(',',$issued).") and uc.order_id=0 order by uc.amount desc")) : []);
    }

    /**
     * 这些商家正在领券中心发的红包
     * @param array $shops cls_qindian::shops() 的结果
     * @return array
     */
    private function claimable(array $shops): array
    {
        if(!$shops){
            return [];
        }
        $shopMap = array_column($shops,null,'id');
        $ids = implode(',',array_keys($shopMap));
        $rows = $this->db->select('coupon c',"where c.type='claim' and c.shop_id in ($ids) and ".cls_coupon::ACTIVE.' order by c.amount desc,c.id',
            'c.id,c.shop_id,c.name,c.amount,c.min_amount,c.valid_days,c.per_user');
        //已领张数：没登录时都是 0
        $uid = $this->tokenUid();
        $claimed = [];
        if($uid && $rows){
            $res = $this->db->query('select coupon_id,count(*) as n from '.$this->db->tablePre."user_coupon where user_id=$uid and coupon_id in ("
                .implode(',',array_map(fn($r)=>(int)$r->id,$rows)).') group by coupon_id');
            foreach ($res ? $this->db->fetch_object($res) : [] as $r){
                $claimed[(int)$r->coupon_id] = (int)$r->n;
            }
        }
        //按商家排序
        $rank = array_flip(array_keys($shopMap));
        usort($rows,fn($a,$b)=>$rank[(int)$a->shop_id] <=> $rank[(int)$b->shop_id]);
        return array_map(fn($r)=>[
            'id'=>(int)$r->id,
            'shopId'=>(int)$r->shop_id,
            'shopName'=>$shopMap[(int)$r->shop_id]['name'],
            'shopLogo'=>$shopMap[(int)$r->shop_id]['logo'],
            'name'=>$r->name,
            'amount'=>(int)$r->amount,
            'minAmount'=>(int)$r->min_amount,
            'validDays'=>(int)$r->valid_days,
            'claimed'=>$claimed[(int)$r->id] ?? 0,
            'canClaim'=>($claimed[(int)$r->id] ?? 0) < max(1,(int)$r->per_user),
        ],$rows);
    }

    /**
     * 用户的红包，带商家名、是否已用、是否过期
     * @param string $where 内部拼好的条件（uc=qd_user_coupon），含排序
     * @return array
     */
    private function userCoupons(string $where): array
    {
        $pre = $this->db->tablePre;
        $res = $this->db->query("select uc.id,uc.shop_id,uc.name,uc.amount,uc.min_amount,to_char(uc.expire_at,'YYYY-MM-DD') as expire_date,"
            ."uc.order_id>0 as used,uc.expire_at <= now() as expired,s.name as shop_name from {$pre}user_coupon uc "
            ."left join {$pre}shop s on s.id=uc.shop_id where $where");
        return $res ? $this->db->fetch_object($res) : [];
    }

    /**
     * 当前登录的用户 id，没登录直接输出 401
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
