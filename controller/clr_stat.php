<?php
/**
 * 数据统计：订单统计 / 支付方式统计 / 配送统计
 * 口径：营业额、收入类按"已完成(status=4)"订单统计，时间按下单时间；qd_order 金额单位分，SQL 里换算成元
 * 2026-10-22
 */
class clr_stat extends controller
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->need('stat/order');
        $this->data->active = 'stat/order';
        [$where,$f] = $this->range(['type','store_id']);
        $y = fn($expr) => "round(coalesce($expr,0)/100.0,2)";
        if(in_array($f['type'] ?? '',['takeout','dinein'],true)){
            $where .= ' and type='.$this->db->quote($f['type']);
        }
        if(!empty($f['store_id']) && ctype_digit($f['store_id'])){
            $where .= ' and shop_id='.(int)$f['store_id'];
        }
        $done = 'filter (where status=4)';
        $sum = $y("sum(pay_total) $done")." as turnover,
            ".$y("sum(store_income) $done")." as store_income,
            ".$y("sum(agent_fee) $done")." as agent_fee,
            ".$y("sum(agent_delivery_income) $done")." as delivery_income,
            ".$y("sum(deliveryer_fee) $done")." as deliveryer_fee,
            ".$y("sum(agent_subsidy) $done")." as subsidy,
            ".$y("sum(platform_fee) $done")." as platform_fee,
            ".$y("sum(agent_fee+agent_delivery_income-agent_subsidy-platform_fee-deliveryer_fee) $done")." as agent_income,
            ".$y("sum(refund_amount) filter (where refund_status=2 and status<>9)")." as part_refund,
            count(*) $done as valid,
            count(*) filter (where status=9) as invalid";
        $this->data->total = $this->db->rows("select $sum from qd_order $where")[0] ?? null;
        $this->data->days = $this->db->rows("select created_at::date as day,$sum from qd_order $where group by 1 order by 1");
        $this->data->f = $f;
        $this->page_view('订单统计');
    }

    public function pay()
    {
        $this->need('stat/pay');
        $this->data->active = 'stat/pay';
        [$where,$f] = $this->range([]);
        $this->data->list = $this->db->rows("select pay_type,count(*) as num,round(coalesce(sum(pay_total),0)/100.0,2) as amount
            from qd_order $where and status=4 group by pay_type order by amount desc");
        $this->data->dict = inClass('order');
        $this->data->f = $f;
        $this->page_view('支付方式统计');
    }

    /**
     * 配送统计：只统计有配送员的外卖单
     * 接单→取货超过 pickup_timeout、取货→送达超过 deliver_timeout 分钟算超时
     */
    public function delivery()
    {
        $this->need('stat/delivery');
        $this->data->active = 'stat/delivery';
        [$where,$f] = $this->range(['deliveryer_id'],'o.created_at');
        $where .= " and o.type='takeout' and o.deliveryer_id>0 and o.status=4";
        if(!empty($f['deliveryer_id']) && ctype_digit($f['deliveryer_id'])){
            $where .= ' and o.deliveryer_id='.(int)$f['deliveryer_id'];
        }
        $agent = $this->db->select_one('agent',['id'=>1],'pickup_timeout,deliver_timeout');
        $pick = (int)($agent->pickup_timeout ?? 30);
        $deliver = (int)($agent->deliver_timeout ?? 50);
        $cols = "count(*) as total,
            count(*) filter (where o.picked_at - o.dispatched_at > interval '$pick minutes') as pick_late,
            count(*) filter (where o.finished_at - o.picked_at > interval '$deliver minutes') as deliver_late,
            coalesce(round(avg(extract(epoch from o.finished_at - o.dispatched_at))/60,2),0) as avg_minutes";
        $this->data->total = $this->db->rows("select $cols from qd_order o $where")[0] ?? null;
        $this->data->rank = $this->db->rows("select d.realname,o.deliveryer_id,$cols from qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id
            $where group by o.deliveryer_id,d.realname order by total desc limit 100");
        $this->data->deliveryers = $this->db->select('deliveryer','where deleted_at is null order by id','id,realname');
        $this->data->pick = $pick;
        $this->data->deliver = $deliver;
        $this->data->f = $f;
        $this->page_view('配送统计');
    }

    public function timeout_save()
    {
        $this->need('stat/delivery');
        $this->mustPost();
        $pick = $this->int('pickup_timeout');
        $deliver = $this->int('deliver_timeout');
        if($pick < 1 || $pick > 600 || $deliver < 1 || $deliver > 600){
            $this->fail('超时时间应在 1-600 分钟之间');
        }
        $this->db->update('agent',['id'=>1],['pickup_timeout'=>$pick,'deliver_timeout'=>$deliver]);
        $this->echo_json([],'已保存');
    }

    /**
     * 时间范围：range=today|7|30|custom(配合 start/end)，默认今天
     * @param array $extra 额外的筛选参数名
     * @param string $col 时间列(代码里的常量)
     * @return array [where 子句, 筛选参数]
     */
    private function range(array $extra, string $col = 'created_at'): array
    {
        $f = $this->filters(array_merge(['range','start','end'],$extra));
        $range = $f['range'] ?? 'today';
        if($range === 'custom' && isset($f['start'],$f['end']) && $this->isDate($f['start']) && $this->isDate($f['end'])){
            $start = $f['start'];
            $end = $f['end'];
        }else{
            $range = in_array($range,['7','30'],true) ? $range : 'today';
            $start = $range === 'today' ? date('Y-m-d') : date('Y-m-d',strtotime('-'.((int)$range-1).' days'));
            $end = date('Y-m-d');
        }
        $f['range'] = $range;
        $f['start'] = $start;
        $f['end'] = $end;
        $where = "where $col >= ".$this->db->quote($start)." and $col < ".$this->db->quote($end).'::date + 1';
        return [$where,$f];
    }
}
