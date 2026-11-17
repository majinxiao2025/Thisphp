<?php
/**
 * 数据统计：订单统计 / 支付方式统计 / 配送统计
 * 口径：营业额、收入类按"已完成(status=4)"订单统计，时间按下单时间；qd_order 金额单位分，SQL 里换算成元
 * 多代理（2026-11-17）：range() 返回的 where 已带本代理范围（订单按学校）；访问、顾客、配送员另外限定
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

    /**
     * 经营指标（2026-11-16）：日单量、GMV、客单价、复购率、骑手人效、准时率、退款率，按付款时间统计，默认近 7 天
     * 有效订单：已付款且没整单取消（status<>9）；GMV：有效订单实付合计（部分退款另算在退款金额里）
     * 复购率：区间内下单 2 次及以上的顾客 ÷ 下单顾客
     * 骑手人效：骑手送达的单数 ÷ 在途小时；在途时间是每个骑手各单「接单→送达」时间段的并集（同时送几单只算一次），没有排班记录，不算空闲等单的时间
     * 准时率：送达的外卖单（不含自取）送达时间不晚于承诺时间；预约单承诺时间是预约送达时间，立即送出的是付款时间 + 商家送达时长（默认 30 分钟）
     * 退款率：付款订单里整单取消退款或部分退款的单数占比；退款金额率：退款金额 ÷ 付款金额
     */
    public function kpi()
    {
        $this->need('stat/kpi');
        $this->data->active = 'stat/kpi';
        [$where,$f] = $this->range(['school_id'],'o.paid_at','7');
        if(!empty($f['school_id']) && ctype_digit($f['school_id'])){
            $where .= ' and o.school_id='.(int)$f['school_id'];
        }
        $days = max(1,(int)((strtotime($f['end']) - strtotime($f['start'])) / 86400) + 1);
        $promised = "coalesce(o.delivery_at,o.paid_at + make_interval(mins => coalesce(nullif(s.delivery_minutes,0),30)))";
        $valid = 'o.status<>9';
        $cols = "count(*) filter (where $valid) as orders,
            coalesce(sum(o.pay_total) filter (where $valid),0) as gmv,
            count(*) as paid,
            coalesce(sum(o.pay_total),0) as paid_amount,
            count(*) filter (where o.status=9 or o.refund_status=2) as refunds,
            coalesce(sum(o.refund_amount) filter (where o.refund_status=2),0) as refund_amount,
            count(*) filter (where o.status=4 and o.take_type<>2 and o.finished_at is not null) as delivered,
            count(*) filter (where o.status=4 and o.take_type<>2 and o.finished_at <= $promised) as on_time";
        $base = "from qd_order o left join qd_shop s on s.id=o.shop_id $where and o.paid_at is not null";
        $this->data->total = $this->db->rows("select $cols,
            count(distinct o.user_id) filter (where $valid) as buyers $base")[0] ?? null;
        $this->data->buyers2 = (int)($this->db->rows("select count(*) as n from (select o.user_id $base and $valid
            group by o.user_id having count(*) >= 2) t")[0]->n ?? 0);
        $this->data->days = $this->db->rows("select o.paid_at::date as day,$cols $base group by 1 order by 1 desc");
        // 骑手在途时间：按开始时间排好，开始时间晚于前面所有单最晚的送达时间就算新的一段
        $riders = $this->db->rows("with t as (select o.deliveryer_id as d,o.dispatched_at as s,o.finished_at as e,
                (o.take_type<>2 and o.finished_at <= $promised) as ok $base and o.status=4 and o.deliveryer_id>0
                and o.dispatched_at is not null and o.finished_at > o.dispatched_at),
            m as (select *,max(e) over (partition by d order by s,e rows between unbounded preceding and 1 preceding) as prev from t),
            g as (select *,sum(case when prev is null or s > prev then 1 else 0 end) over (partition by d order by s,e) as grp from m),
            seg as (select d,min(s) as s,max(e) as e,count(*) as n,count(*) filter (where ok) as ok from g group by d,grp)
            select seg.d as id,r.realname,sum(seg.n) as orders,sum(seg.ok) as on_time,
                round(sum(extract(epoch from seg.e - seg.s))/3600.0,2) as hours
            from seg left join qd_deliveryer r on r.id=seg.d group by seg.d,r.realname order by orders desc");
        $this->data->riders = $riders;
        $this->data->schools = $this->db->select('school','where '.$this->agentWhere().' order by sort,id','id,name');
        $this->data->dayCount = $days;
        $this->data->f = $f;
        $this->page_view('经营指标');
    }

    /**
     * 顾客统计（2026-11-16，顶部导航「顾客」）：按付款时间统计，默认近 7 天，可按学校筛
     * 下单顾客：区间内有有效订单(已付款且没整单取消)的顾客；新顾客：这一单是他第一次有效下单(不分学校)
     * 复购顾客：区间内下单 2 次及以上；访问人数：qd_visit 里带登录态的不同顾客(2026-11-14 起才有记录)
     * 新注册顾客按 qd_user.created_at，用户表没有学校，不受学校筛选影响
     */
    public function customer()
    {
        $this->need('customer/stat');
        $this->data->active = 'customer/stat';
        [$where,$f] = $this->range(['school_id'],'o.paid_at','7');
        $start = $this->db->quote($f['start']);
        $end = $this->db->quote($f['end']);
        $vWhere = "where v.created_at >= $start and v.created_at < $end::date + 1 and v.user_id>0 and v.school_id in ".$this->schoolIds();
        if(!empty($f['school_id']) && ctype_digit($f['school_id'])){
            $where .= ' and o.school_id='.(int)$f['school_id'];
            $vWhere .= ' and v.school_id='.(int)$f['school_id'];
        }
        $valid = 'o.paid_at is not null and o.status<>9';
        $base = "from qd_order o $where and $valid";
        // 每个顾客第一次有效下单的时间（不分学校）
        $first = "(select p.user_id,min(p.paid_at) as first_at from qd_order p where p.paid_at is not null and p.status<>9 group by p.user_id)";
        //本代理的顾客：在本代理学校下过单或有收货地址的（用户表不记学校）
        //1 号代理还包括没下过单、没填地址、分不出学校的顾客（和以前的口径一样）
        $mine = $this->isMain() ? '(select id from qd_user)'
            : '(select o2.user_id from qd_order o2 where o2.school_id in '.$this->schoolIds().' union select a2.user_id from qd_address a2 where a2.school_id in '.$this->schoolIds().')';

        $this->data->total = $this->db->rows("select count(*) as orders,coalesce(sum(o.pay_total),0) as gmv,
            count(distinct o.user_id) as buyers,
            count(distinct o.user_id) filter (where fi.first_at >= $start) as new_buyers
            from qd_order o left join $first fi on fi.user_id=o.user_id $where and $valid")[0] ?? null;
        $this->data->all = $this->db->rows("select (select count(*) from qd_user where id in $mine) as users,
            (select count(distinct user_id) from qd_order where paid_at is not null and status<>9 and school_id in ".$this->schoolIds().") as ordered,
            (select count(*) from qd_user u where u.created_at >= $start and u.created_at < $end::date + 1 and u.id in $mine) as registered,
            (select count(distinct v.user_id) from qd_visit v $vWhere) as visitors")[0] ?? null;
        // 下单次数分布
        $this->data->freq = $this->db->rows("select case when n=1 then '1 单' when n=2 then '2 单' when n<=5 then '3-5 单'
                when n<=10 then '6-10 单' else '10 单以上' end as label,min(n) as k,count(*) as users,sum(n) as orders,sum(amount) as amount
            from (select o.user_id,count(*) as n,sum(o.pay_total) as amount $base group by o.user_id) t group by 1 order by k");

        // 每日：下单顾客/新顾客/订单/实付 + 新注册 + 访问人数
        $days = [];
        for($d = strtotime($f['end']); $d >= strtotime($f['start']); $d -= 86400){
            $days[date('Y-m-d',$d)] = (object)['day'=>date('Y-m-d',$d),'registered'=>0,'visitors'=>0,'buyers'=>0,'new_buyers'=>0,'orders'=>0,'gmv'=>0];
        }
        $merge = function(array $rows) use (&$days){
            foreach ($rows as $r){
                if(!isset($days[$r->day]))continue;
                foreach ($r as $k => $v){
                    if($k !== 'day')$days[$r->day]->$k = (int)$v;
                }
            }
        };
        $merge($this->db->rows("select o.paid_at::date as day,count(*) as orders,coalesce(sum(o.pay_total),0) as gmv,
            count(distinct o.user_id) as buyers,
            count(distinct o.user_id) filter (where fi.first_at::date = o.paid_at::date) as new_buyers
            from qd_order o left join $first fi on fi.user_id=o.user_id $where and $valid group by 1"));
        $merge($this->db->rows("select u.created_at::date as day,count(*) as registered from qd_user u
            where u.created_at >= $start and u.created_at < $end::date + 1 and u.id in $mine group by 1"));
        $merge($this->db->rows("select v.created_at::date as day,count(distinct v.user_id) as visitors from qd_visit v $vWhere group by 1"));
        $this->data->days = array_values($days);

        // 消费排行前 50
        $this->data->top = $this->db->rows("select o.user_id,u.nickname,u.avatar,count(*) as orders,sum(o.pay_total) as amount,
            to_char(min(o.paid_at),'YYYY-MM-DD HH24:MI') as first_at,to_char(max(o.paid_at),'YYYY-MM-DD HH24:MI') as last_at,
            (array_agg(o.contact_name order by o.paid_at desc))[1] as contact_name,
            (array_agg(o.contact_phone order by o.paid_at desc))[1] as contact_phone
            from qd_order o left join qd_user u on u.id=o.user_id $where and $valid
            group by o.user_id,u.nickname,u.avatar order by amount desc,orders desc limit 50");
        $this->data->schools = $this->db->select('school','where '.$this->agentWhere().' order by sort,id','id,name');
        $this->data->f = $f;
        $this->page_view('顾客统计');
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
        $agent = $this->db->select_one('agent',['id'=>$this->agentId()],'pickup_timeout,deliver_timeout');
        $pick = (int)($agent->pickup_timeout ?? 30);
        $deliver = (int)($agent->deliver_timeout ?? 50);
        $cols = "count(*) as total,
            count(*) filter (where o.picked_at - o.dispatched_at > interval '$pick minutes') as pick_late,
            count(*) filter (where o.finished_at - o.picked_at > interval '$deliver minutes') as deliver_late,
            coalesce(round(avg(extract(epoch from o.finished_at - o.dispatched_at))/60,2),0) as avg_minutes";
        $this->data->total = $this->db->rows("select $cols from qd_order o $where")[0] ?? null;
        $this->data->rank = $this->db->rows("select d.realname,o.deliveryer_id,$cols from qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id
            $where group by o.deliveryer_id,d.realname order by total desc limit 100");
        $this->data->deliveryers = $this->db->select('deliveryer','where deleted_at is null and '.$this->agentWhere().' order by id','id,realname');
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
        $this->db->update('agent',['id'=>$this->agentId()],['pickup_timeout'=>$pick,'deliver_timeout'=>$deliver]);
        $this->echo_json([],'已保存');
    }

    /**
     * 时间范围：range=today|7|30|custom(配合 start/end)，默认今天
     * @param array $extra 额外的筛选参数名
     * @param string $col 时间列(代码里的常量)
     * @param string $default 没传 range 时的默认值
     * @return array [where 子句, 筛选参数]
     */
    private function range(array $extra, string $col = 'created_at', string $default = 'today'): array
    {
        $f = $this->filters(array_merge(['range','start','end'],$extra));
        $range = $f['range'] ?? $default;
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
        $where = "where $col >= ".$this->db->quote($start)." and $col < ".$this->db->quote($end).'::date + 1'
            .' and '.$this->orderScope(str_starts_with($col,'o.') ? 'o' : 'qd_order');
        return [$where,$f];
    }
}
