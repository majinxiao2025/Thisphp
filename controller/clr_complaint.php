<?php
/**
 * 售后 - 顾客投诉：小程序订单详情里投诉商家、骑手或平台（qd_complaint，sql/batch15_takeout_features.sql）
 * 填写处理结果即标为已处理，处理结果显示在顾客的订单详情里
 * 2026-10-31
 */
class clr_complaint extends controller
{
    public const TARGETS = ['shop'=>'商家','rider'=>'骑手','platform'=>'平台'];

    public function __construct()
    {
        parent::__construct();
        $this->need('service/complaint');
        $this->data->active = 'service/complaint';
        $this->data->targets = self::TARGETS;
    }

    public function index()
    {
        $f = $this->filters(['status','target']);
        //多代理（2026-11-17）：投诉的店或订单属于本代理
        $where = 'where (c.shop_id in '.$this->shopIds().' or c.order_id in (select o2.id from qd_order o2 where '.$this->orderScope('o2').'))';
        if(isset($f['status']) && in_array($f['status'],['0','1'],true)){
            $where .= ' and c.status='.(int)$f['status'];
        }
        if(isset($f['target']) && isset(self::TARGETS[$f['target']])){
            $where .= ' and c.target='.$this->db->quote($f['target']);
        }
        $this->data->list = $this->db->select_page(
            'qd_complaint c left join qd_order o on o.id=c.order_id left join qd_shop s on s.id=c.shop_id left join qd_deliveryer d on d.id=c.deliveryer_id and c.deliveryer_id>0',
            $where,"c.*,o.order_no,o.contact_name,o.contact_phone,s.name as shop_name,d.realname as deliveryer_name,to_char(c.created_at,'YYYY-MM-DD HH24:MI') as created_text,"
                ."to_char(c.handled_at,'YYYY-MM-DD HH24:MI') as handled_text",'order by c.status,c.id desc',20);
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->pending = (int)$this->db->select_count('complaint c','where c.status=0 and (c.shop_id in '.$this->shopIds().' or c.order_id in (select o2.id from qd_order o2 where '.$this->orderScope('o2').'))');
        $this->page_view('顾客投诉');
    }

    /**
     * 处理：填写处理结果（顾客能看到），标为已处理；已处理的可以修改结果
     */
    public function handle()
    {
        $this->mustPost();
        $reply = $this->str('remark',500);
        if($reply === ''){
            $this->fail('请填写处理结果');
        }
        $n = $this->db->update('complaint','where id='.$this->int('id').' and id in (select c.id from qd_complaint c where (c.shop_id in '.$this->shopIds().' or c.order_id in (select o2.id from qd_order o2 where '.$this->orderScope('o2').')))',
            ['status'=>1,'reply'=>$reply,'handled_by'=>mb_substr($this->admin()->username,0,50),'handled_at'=>date('c')]);
        $n ? $this->echo_json([],'已处理') : $this->fail('投诉不存在');
    }
}
