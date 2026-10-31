<?php
/**
 * 本店红包：商户给自己的店建红包（本店出钱，只能在本店用，抵扣金额从本店收入里扣）
 * 只能建新人红包和领券中心红包；「后台发放」（按手机号发给指定用户）在代理后台做，这里只能看和停用
 * 表 qd_coupon / qd_user_coupon（../global_admin/sql/batch15_takeout_features.sql），金额单位分，页面按元填写
 * 已经发出去的红包不受修改影响（用户手里的是领取时的快照）
 * 2026-10-31
 */
class clr_coupon extends controller
{
    private const TYPES = ['newbie'=>'新人红包','claim'=>'领券中心','grant'=>'平台发放'];
    private int $sid;

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'index';
        $this->data->types = self::TYPES;
    }

    public function index()
    {
        $this->data->list = $this->db->rows("select c.*,(select count(*) from qd_user_coupon u where u.coupon_id=c.id and u.order_id>0) as used_num,
                to_char(c.end_at,'MM-DD HH24:MI') as end_text
            from qd_coupon c where c.shop_id=$this->sid order by c.status desc,c.id desc limit 100");
        $this->page_view('本店红包');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->row($id) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->page_view($row ? '编辑红包' : '添加红包');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $old = $id ? $this->row($id) : null;
        if($id && !$old){
            $this->fail('红包不存在');
        }
        $data = [
            'name'=>$this->str('name',50),
            'amount'=>self::cents($this->money('amount')),
            'min_amount'=>self::cents($this->money('min_amount')),
            'valid_days'=>max(1,min(365,$this->int('valid_days'))),
            'total'=>max(0,$this->int('total')),
            'per_user'=>max(1,min(100,$this->int('per_user'))),
            'end_at'=>$this->str('end_at',20) !== '' && strtotime($this->str('end_at',20)) ? date('c',strtotime($this->str('end_at',20))) : null,
            'status'=>$this->int('status') ? 1 : 0,
        ];
        //平台发放的红包类型不能改
        if(!$old || $old->type !== 'grant'){
            $data['type'] = $this->str('type',10);
            if(!in_array($data['type'],['newbie','claim'],true)){
                $this->fail('请选择发放方式');
            }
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
        if($old){
            $this->db->update('coupon',"where id=$id and shop_id=$this->sid",$data);
        }else{
            $u = $this->data->user;
            $this->db->insert('coupon',$data + ['shop_id'=>$this->sid,'created_by'=>mb_substr('商户 '.($u->name !== '' ? $u->name : $u->phone),0,50)]);
        }
        $this->echo_json(['url'=>'/coupon'],'已保存');
    }

    /**
     * 开启/停止
     */
    public function toggle()
    {
        $this->mustPost();
        $n = $this->db->update('coupon','where id='.$this->int('id')." and shop_id=$this->sid",['status'=>$this->int('value') ? 1 : 0]);
        $n ? $this->echo_json([],'已保存') : $this->fail('红包不存在');
    }

    private function row(int $id): ?object
    {
        return $this->db->rows("select *,to_char(end_at,'YYYY-MM-DD\"T\"HH24:MI') as end_local from qd_coupon where id=$id and shop_id=$this->sid")[0] ?? null;
    }
}
