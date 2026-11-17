<?php
/**
 * 售后 - 用户评价：筛选、回复、审核
 * 2026-10-22
 */
class clr_comment extends controller
{
    private array $statusText = [0=>'待审核',1=>'审核通过',2=>'未通过'];

    public function __construct()
    {
        parent::__construct();
        $this->need('service/comment');
        $this->data->active = 'service/comment';
        $this->data->statusText = $this->statusText;
    }

    public function index()
    {
        $f = $this->filters(['status','score','replied','store_id','start','end']);
        //多代理（2026-11-17）：只看本代理商户的评价
        $where = 'where c.store_id in '.$this->shopIds();
        if(isset($f['status']) && ctype_digit($f['status']) && isset($this->statusText[(int)$f['status']])){
            $where .= ' and c.status='.(int)$f['status'];
        }
        $where .= match($f['score'] ?? ''){
            'good'=>' and c.score>=4',
            'mid'=>' and c.score=3',
            'bad'=>' and c.score<=2',
            default=>'',
        };
        if(($f['replied'] ?? '') === '1'){
            $where .= " and c.reply<>''";
        }elseif(($f['replied'] ?? '') === '0'){
            $where .= " and c.reply=''";
        }
        if(!empty($f['store_id']) && ctype_digit($f['store_id'])){
            $where .= ' and c.store_id='.(int)$f['store_id'];
        }
        if(isset($f['start']) && $this->isDate($f['start'])){
            $where .= ' and c.created_at >= '.$this->db->quote($f['start']);
        }
        if(isset($f['end']) && $this->isDate($f['end'])){
            $where .= ' and c.created_at < '.$this->db->quote($f['end']).'::date + 1';
        }
        $this->data->list = $this->db->select_page(
            'qd_comment c left join qd_shop s on s.id=c.store_id left join qd_deliveryer d on d.id=c.deliveryer_id',$where,
            'c.*,s.name as store_name,d.realname as deliveryer_name','order by c.id desc'
        );
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('用户评价');
    }

    public function reply()
    {
        $this->mustPost();
        $reply = $this->str('remark',500);
        if($reply === ''){
            $this->fail('请填写回复内容');
        }
        $n = $this->db->update('comment','where id='.$this->int('id').' and store_id in '.$this->shopIds(),['reply'=>$reply,'replied_at'=>date('c')]);
        $n ? $this->echo_json([],'已回复') : $this->fail('评价不存在');
    }

    /**
     * 审核：status 1通过 2不通过(不通过的评价不在前台展示)
     */
    public function audit()
    {
        $this->mustPost();
        $status = $this->int('status');
        if(!in_array($status,[1,2],true)){
            $this->fail('状态错误');
        }
        $n = $this->db->update('comment','where id='.$this->int('id').' and store_id in '.$this->shopIds(),['status'=>$status]);
        $n ? $this->echo_json([],'已更新') : $this->fail('评价不存在');
    }
}
