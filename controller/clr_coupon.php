<?php
/**
 * 营销 - 本店红包：给某家店建红包活动（商户出钱，只能在这家店用），发给用户
 * 三种：newbie 新人红包（没下过单的用户打开小程序时自动发）、claim 领券中心（顾客自己领）、grant 后台发放（这里按手机号发给指定用户）
 * 表 qd_coupon / qd_user_coupon（sql/batch15_takeout_features.sql），金额单位分，页面按元填写；发放规则与顾客端 api 的 cls_coupon 一致
 * 商户后台也能给自己的店建红包（不能后台发放）
 * 2026-10-31
 */
class clr_coupon extends controller
{
    public const TYPES = ['newbie'=>'新人红包','claim'=>'领券中心','grant'=>'后台发放'];

    public function __construct()
    {
        parent::__construct();
        $this->need('marketing/coupon');
        $this->data->active = 'marketing/coupon';
        inClass('order'); //cls_order::yuan()/cents() 元分换算
        $this->data->types = self::TYPES;
    }

    /**
     * 红包列表：按店铺、类型、状态筛选；带已用张数
     */
    public function index()
    {
        $f = $this->filters(['shop_id','type','status']);
        //多代理（2026-11-17）：只管本代理商户的红包
        $where = 'where c.shop_id in '.$this->shopIds();
        if(!empty($f['shop_id']) && ctype_digit($f['shop_id'])){
            $where .= ' and c.shop_id='.(int)$f['shop_id'];
        }
        if(isset($f['type']) && isset(self::TYPES[$f['type']])){
            $where .= ' and c.type='.$this->db->quote($f['type']);
        }
        if(isset($f['status']) && in_array($f['status'],['0','1'],true)){
            $where .= ' and c.status='.(int)$f['status'];
        }
        $this->data->list = $this->db->select_page('qd_coupon c left join qd_shop s on s.id=c.shop_id',$where,
            "c.*,s.name as shop_name,(select count(*) from qd_user_coupon u where u.coupon_id=c.id and u.order_id>0) as used_num,"
            ."to_char(c.start_at,'YYYY-MM-DD HH24:MI') as start_text,to_char(c.end_at,'YYYY-MM-DD HH24:MI') as end_text",'order by c.id desc',20);
        $this->data->shops = $this->shops();
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('本店红包');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->db->rows("select *,to_char(start_at,'YYYY-MM-DD\"T\"HH24:MI') as start_local,to_char(end_at,'YYYY-MM-DD\"T\"HH24:MI') as end_local from qd_coupon where id=$id and shop_id in ".$this->shopIds())[0] ?? null : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->shops = $this->shops();
        $this->page_view($row ? '编辑红包' : '添加红包');
    }

    /**
     * 保存：已经发出去的红包不受影响（用户手里的是领取时的快照）
     */
    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->db->select_one('coupon','where id='.$id.' and shop_id in '.$this->shopIds(),'id')){
            $this->fail('红包不存在');
        }
        $data = [
            'shop_id'=>$this->int('shop_id'),
            'type'=>$this->str('type',10),
            'name'=>$this->str('name',50),
            'amount'=>cls_order::cents($this->money('amount')),
            'min_amount'=>cls_order::cents($this->money('min_amount')),
            'valid_days'=>max(1,min(365,$this->int('valid_days'))),
            'total'=>max(0,$this->int('total')),
            'per_user'=>max(1,min(100,$this->int('per_user'))),
            'start_at'=>$this->datetime('start_at'),
            'end_at'=>$this->datetime('end_at'),
            'status'=>$this->int('status') ? 1 : 0,
        ];
        if(!isset(self::TYPES[$data['type']])){
            $this->fail('请选择发放方式');
        }
        if(!$this->db->rows('select s.id from qd_shop s left join qd_store x on x.id=s.id where s.id='.$data['shop_id'].' and x.deleted_at is null and s.school_id in '.$this->schoolIds())){
            $this->fail('请选择店铺');
        }
        if($data['name'] === ''){
            $this->fail('请填写红包名称');
        }
        if($data['amount'] <= 0){
            $this->fail('请填写红包金额');
        }
        if($data['min_amount'] > 0 && $data['amount'] >= $data['min_amount']){
            $this->fail('有门槛时，红包金额要小于门槛');
        }
        if($data['start_at'] && $data['end_at'] && $data['end_at'] <= $data['start_at']){
            $this->fail('结束时间要晚于开始时间');
        }
        if($id){
            $this->db->update('coupon',['id'=>$id],$data);
        }else{
            $this->db->insert('coupon',$data + ['created_by'=>mb_substr($this->admin()->username,0,50)]);
        }
        $this->echo_json(['url'=>'/coupon'],'已保存');
    }

    /**
     * 停止/开启
     */
    public function toggle()
    {
        $this->mustPost();
        $n = $this->db->update('coupon','where id='.$this->int('id').' and shop_id in '.$this->shopIds(),['status'=>$this->int('value') ? 1 : 0]);
        $n ? $this->echo_json([],'已保存') : $this->fail('红包不存在');
    }

    /**
     * 后台发放：按手机号找用户（收货地址和订单里填过的），每个用户发一张；不检查每人限领，检查总量和活动状态
     * 手机号一行一个，或用逗号、空格隔开，一次最多 200 个
     */
    public function grant()
    {
        $this->mustPost();
        $id = $this->int('id');
        $coupon = $this->db->select_one('coupon','where id='.$id.' and shop_id in '.$this->shopIds(),'id,name');
        if(!$coupon){
            $this->fail('红包不存在');
        }
        preg_match_all('/1\d{10}/',$this->str('phones',5000),$m);
        $phones = array_slice(array_values(array_unique($m[0])),0,200);
        if(!$phones){
            $this->fail('请填写手机号');
        }
        $list = implode(',',array_map(fn($p)=>$this->db->quote($p),$phones));
        $users = $this->db->rows("select distinct user_id from (select user_id from qd_address where phone in ($list) union select user_id from qd_order where contact_phone in ($list)) t");
        $ok = 0;
        $err = '';
        $source = mb_substr(self::TYPES['grant'].' '.$this->admin()->username,0,50);
        foreach ($users as $u){
            $e = $this->issue($id,(int)$u->user_id,$source);
            if($e === ''){
                $ok++;
            }else{
                $err = $e;
                if($e === '红包已发完或活动已停止'){
                    break;
                }
            }
        }
        $msg = '找到 '.count($users).' 个用户，发出 '.$ok.' 张'.($err !== '' ? "（{$err}）" : '');
        $this->echo_json([],$msg);
    }

    /**
     * 领取记录
     */
    public function records()
    {
        $id = (int)get('id');
        $coupon = $this->db->rows("select c.*,s.name as shop_name from qd_coupon c left join qd_shop s on s.id=c.shop_id where c.id=$id and c.shop_id in ".$this->shopIds())[0] ?? null;
        if(!$coupon){
            $this->not404();
        }
        $this->data->coupon = $coupon;
        $this->data->list = $this->db->select_page('qd_user_coupon uc left join qd_user u on u.id=uc.user_id left join qd_order o on o.id=uc.order_id and uc.order_id>0',
            "where uc.coupon_id=$id","uc.*,u.nickname,o.order_no,uc.expire_at <= now() as expired",'order by uc.id desc',30);
        $this->data->query = http_build_query(['id'=>$id]);
        $this->page_view('领取记录 - '.$coupon->name);
    }

    /**
     * 给用户发一张，和顾客端 api 的 cls_coupon::issue() 一样：先给 issued 加一（带总量条件），再写用户的红包
     * @return string 空字符串成功，否则是原因
     */
    private function issue(int $couponId, int $uid, string $source): string
    {
        $this->db->query('BEGIN');
        $c = $this->db->rows("select id,shop_id,name,amount,min_amount,valid_days from qd_coupon where id=$couponId and status=1 "
            ."and (start_at is null or start_at <= now()) and (end_at is null or end_at > now()) and (total=0 or issued < total) for update")[0] ?? null;
        if(!$c){
            $this->db->query('ROLLBACK');
            return '红包已发完或活动已停止';
        }
        $this->db->query("update qd_coupon set issued=issued+1 where id=$couponId");
        $ok = $this->db->insert('user_coupon',[
            'user_id'=>$uid,
            'coupon_id'=>$couponId,
            'shop_id'=>(int)$c->shop_id,
            'name'=>$c->name,
            'amount'=>(int)$c->amount,
            'min_amount'=>(int)$c->min_amount,
            'expire_at'=>date('c',strtotime('today') + 86400 * max(1,(int)$c->valid_days) - 1),
            'source'=>$source,
        ]);
        if(!$ok){
            $this->db->query('ROLLBACK');
            return '发放失败';
        }
        $this->db->query('COMMIT');
        return '';
    }

    /**
     * 表单里的 datetime-local（如 2026-11-01T10:00），为空返回 null
     */
    private function datetime(string $name): ?string
    {
        $v = $this->str($name,20);
        return $v !== '' && strtotime($v) ? date('c',strtotime($v)) : null;
    }

    /**
     * 店铺(未进回收站)
     */
    private function shops(): array
    {
        return $this->db->rows('select s.id,s.name from qd_shop s left join qd_store x on x.id=s.id where x.deleted_at is null and s.school_id in '.$this->schoolIds().' order by s.sort,s.id');
    }
}
