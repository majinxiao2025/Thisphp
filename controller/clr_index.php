<?php
/**
 * Copyright © 2017-2021 Braveten Technology Co., Ltd.
 * Engineer: Makin
 * Date: 2021/11/21
 * Time: 09:36
 * update 2026-10-22 改为后台运营概述
 */
class clr_index extends controller
{
    public function __construct()
    {
        parent::__construct();
    }
    public function index()
    {
        $this->need('dashboard');
        $this->data->active = 'dashboard';
        $db = $this->db;
        //多代理（2026-11-17）：全部数字只算本代理的学校/商户/配送员
        $os = $this->orderScope('o');
        $ss = 's.school_id in '.$this->schoolIds();
        $dw = $this->agentWhere();
        //qd_order 金额单位分，这里直接换算成元；状态 4 已完成，9 已取消
        //分两组：「今日已下单」是今天下单、已付款没取消的（顾客一付款就算），「今日已完成」只算已完成的，和点进去的各商户报表、配送费明细一致
        //金额都减去已退的部分退款；商户、平台收入要订单完成分账后才有
        $paid = 'filter (where paid_at is not null and status<>9)';
        $done = 'filter (where status=4)';
        $net = 'pay_total-case when refund_status=2 then refund_amount else 0 end';
        $today = $db->rows("select count(*) as num,
            count(*) $paid as paid,
            count(*) filter (where paid_at is null) as unpaid,
            count(*) filter (where paid_at is not null and status=9) as canceled,
            count(*) $done as done,
            round(coalesce(sum($net) $paid,0)/100.0,2) as paid_amount,
            round(coalesce(sum($net) $done,0)/100.0,2) as turnover,
            round(coalesce(sum(delivery_fee) $done,0)/100.0,2) as delivery_fee,
            round(coalesce(sum(store_income) $done,0)/100.0,2) as store_income,
            round(coalesce(sum(agent_fee+agent_delivery_income-agent_subsidy-platform_fee-deliveryer_fee) $done,0)/100.0,2) as agent_income
            from qd_order o where created_at >= current_date and $os")[0] ?? null;
        $this->data->groups = [
            '今日已下单（已付款、没取消）'=>[
                '今日订单(含未付款)'=>$today->num ?? 0,
                '已付款订单'=>$today->paid ?? 0,
                //今天下单还没付款的（待支付的和没付款就关掉的都算）2026-11-16
                '未付款订单'=>$today->unpaid ?? 0,
                //付款后又取消的（顾客取消、商家拒单、整单退款），没付款就关掉的算在未付款里；已付款 + 未付款 + 已取消 = 今日订单 2026-11-16
                '已取消订单'=>$today->canceled ?? 0,
                '下单金额(元)'=>$today->paid_amount ?? '0.00',
            ],
            '今日已完成'=>[
                '完成订单'=>$today->done ?? 0,
                '营业额(元)'=>$today->turnover ?? '0.00',
                '配送费(元)'=>$today->delivery_fee ?? '0.00',
                '商户收入(元)'=>$today->store_income ?? '0.00',
                '平台收入(元)'=>$today->agent_income ?? '0.00',
            ],
            '实时'=>[
                '待接单'=>$db->select_count('order o',"where status=1 and $os"),
                '待配送'=>$db->select_count('order o',"where status=2 and $os"),
                //商户以 qd_shop 为准，扩展表 qd_store 没有记录的视为已审核
                '商户总数'=>$db->select_count('shop s left join qd_store x on x.id=s.id',"where coalesce(x.status,1)=1 and x.deleted_at is null and $ss"),
                '营业中商户'=>$db->select_count('shop s left join qd_store x on x.id=s.id',"where coalesce(x.status,1)=1 and x.deleted_at is null and s.is_open and s.status=1 and $ss"),
                '入驻待审核'=>$db->select_count('store','where status=0 and deleted_at is null and id in '.$this->shopIds()),
                '7日内新入驻'=>$db->select_count('shop s',"where created_at > now() - interval '7 days' and $ss"),
                '配送员总数'=>$db->select_count('deliveryer',"where deleted_at is null and $dw"),
                '接单中配送员'=>$db->select_count('deliveryer',"where work_status=1 and deleted_at is null and $dw"),
            ],
        ];
        //打印机提醒：和「商户总数」同一批商户（没删除、已审核），每家店的小票打印机状态（定时任务每分钟查一次芯烨云，记在 qd_printer_status）
        $this->data->printers = $this->printerShops();
        $ok = count(array_filter($this->data->printers,fn($p) => $p['state'] === 'online'));
        $this->data->groups['实时'] = array_slice($this->data->groups['实时'],0,4,true)
            + ['打印机在线商户'=>$ok.' / '.count($this->data->printers)]
            + array_slice($this->data->groups['实时'],4,null,true);
        //点了跳到明细的数字（各商户报表按下单时间、只算已完成的金额；配送费明细只算已完成的）
        $this->data->links = ['今日订单(含未付款)'=>'/index/today','未付款订单'=>'/order?pay_status=0&start='.date('Y-m-d').'&end='.date('Y-m-d'),
            '已取消订单'=>'/order?pay_status=1&status=9&start='.date('Y-m-d').'&end='.date('Y-m-d'),'完成订单'=>'/index/today','营业额(元)'=>'/index/today','配送费(元)'=>'/index/delivery'];
        $this->data->todo = [
            ['商家提现','merchant/cash','/merchant/cash',$db->select_count('cash',"where owner_type='store' and status=0 and owner_id in ".$this->ownerIds('store'))],
            ['配送员提现','deliveryer/cash','/deliveryer/cash',$db->select_count('cash',"where owner_type='deliveryer' and status=0 and owner_id in ".$this->ownerIds('deliveryer'))],
            ['门店审核','merchant/join','/merchant/join',$this->data->groups['实时']['入驻待审核']],
            ['催单','order/remind','/order/remind',$db->select_count('order o',"where is_remind=1 and $os")],
            ['退款申请','order/refund','/order/refund',$db->select_count('order o',"where refund_status=1 and $os")],
            ['待审核评价','service/comment','/comment?status=0',$db->select_count('comment','where status=0 and store_id in '.$this->shopIds())],
        ];
        $this->page_view('运营概述');
    }

    /**
     * 概述页的打印机提醒：商户总数里的每家店（没删除、已审核）的打印机状态，有问题的排前面
     * state：online 在线正常 / abnormal 在线但异常（缺纸、开盖等） / offline 离线 / unknown 超过 5 分钟没查到（定时任务没跑或芯烨云查不通） / none 没有启用的打印机
     * 有一台在线正常就算 online（和 api cls_qindian::printerOfflineShops() 判断「休息中」的口径一致：都离线才让顾客只能预约）
     * 已删除商户的打印机不在这里（监控大屏照样显示全部启用的打印机）
     * @return array [['id','name','open'(营业开关),'state','text','printers'(启用的台数)], ...]
     */
    private function printerShops(): array
    {
        $rows = $this->db->rows("select s.id,s.name,s.is_open::int as is_open,
                count(p.id) as n,
                count(p.id) filter (where t.online=1) as ok,
                count(p.id) filter (where t.online=2) as abnormal,
                count(p.id) filter (where t.online is not null) as fresh
            from qd_shop s left join qd_store x on x.id=s.id
            left join qd_printer p on p.store_id=s.id and p.status=1 and p.brand='xinye'
            left join qd_printer_status t on t.printer_id=p.id and t.checked_at > now() - interval '5 minutes'
            where coalesce(x.status,1)=1 and x.deleted_at is null and s.school_id in ".$this->schoolIds()."
            group by s.id,s.name,s.is_open order by s.id");
        $text = ['online'=>'在线','abnormal'=>'在线但异常（缺纸或开盖）','offline'=>'离线（没开机或没联网）','unknown'=>'状态未知（超过 5 分钟没查到）','none'=>'没有绑定打印机'];
        $order = ['offline'=>0,'none'=>1,'abnormal'=>2,'unknown'=>3,'online'=>4];
        $out = [];
        foreach ($rows as $r){
            $state = (int)$r->n === 0 ? 'none' : ((int)$r->ok > 0 ? 'online' : ((int)$r->abnormal > 0 ? 'abnormal' : ((int)$r->fresh > 0 ? 'offline' : 'unknown')));
            $out[] = ['id'=>(int)$r->id,'name'=>$r->name,'open'=>(int)$r->is_open === 1,'state'=>$state,'text'=>$text[$state],'printers'=>(int)$r->n];
        }
        usort($out,fn($a,$b) => [$order[$a['state']],$a['id']] <=> [$order[$b['state']],$b['id']]);
        return $out;
    }

    /**
     * 概述页点「今日订单」进来：一段日期内（默认今天，按下单时间）各商户的订单数、完成数和完成的营业额
     * 营业额：已完成订单的实付金额减去配送费和已退款金额，配送费单独列，总收入 = 营业额 + 配送费；商户收入为完成分账后商户实得
     * GET /index/today?start=2026-11-01&end=2026-11-07（只看一天也可以传 date=2026-11-01），最长一年，见 range()
     */
    public function today()
    {
        $this->need('dashboard');
        $this->data->active = 'dashboard/report';
        [$start,$end] = $this->todayData();
        $this->page_view(self::rangeTitle($start,$end).'各商户订单');
    }

    /**
     * 报表导出 Excel：跟 /index/today 同一个日期区间、同一份数据，一行一个商户，最后一行合计
     * GET /index/todayExport?start=2026-11-01&end=2026-11-07
     * 2026-11-14
     */
    public function todayExport()
    {
        $this->need('dashboard');
        [$start,$end] = $this->todayData();
        $n = fn($v) => round((float)$v,2);
        $rows = [
            ['各商户收入报表（'.($start === $end ? $start : "$start 至 $end").'，按下单时间统计）'],
            ['只算已完成订单：营业额 = 实付 - 配送费 - 已退款；总收入 = 营业额 + 配送费；金额单位：元'],
            [],
            ['商户ID','商户','订单数','已完成','已取消','营业额(元)','商户收入(元)','配送费(元)','总收入(元)'],
        ];
        foreach ($this->data->shops as $s){
            $rows[] = [(int)$s->shop_id ?: null,$s->name ?? ((int)$s->shop_id ? '#'.$s->shop_id : '其他（跑腿等）'),
                (int)$s->num,(int)$s->done,(int)$s->canceled,$n($s->turnover),$n($s->store_income),$n($s->delivery_fee),$n($s->total_income)];
        }
        $t = $this->data->total;
        $rows[] = [null,'合计',(int)($t->num ?? 0),(int)($t->done ?? 0),(int)($t->canceled ?? 0),
            $n($t->turnover ?? 0),$n($t->store_income ?? 0),$n($t->delivery_fee ?? 0),$n($t->total_income ?? 0)];
        $name = '各商户收入_'.($start === $end ? $start : $start.'_'.$end).'.xlsx';
        inClass('xlsx')->download($name,'各商户收入',$rows,
            ['bold'=>[0,3,count($rows) - 1],'widths'=>[10,28,10,10,10,16,16,14,16],'money'=>[5,6,7,8]]);
    }

    /**
     * 报表页和导出共用：日期区间内各商户的订单数、完成数、取消数、营业额(不含配送费)、商户收入、配送费、总收入，以及合计
     * 结果放进 $this->data->shops / total
     * @return array [开始日期, 结束日期]
     */
    private function todayData(): array
    {
        [$start,$end,$where] = $this->range();
        $y = fn($expr) => "round(coalesce($expr,0)/100.0,2)";
        $done = 'filter (where o.status=4)';
        //总收入 = 实付 - 已退款；营业额 = 总收入里去掉配送费（配送费归配送员，单独显示）；配送费 = 两者之差，三项总能对上 2026-11-16
        $income = 'greatest(0,o.pay_total-case when o.refund_status=2 then coalesce(o.refund_amount,0) else 0 end)';
        $goods = 'greatest(0,o.pay_total-o.delivery_fee-case when o.refund_status=2 then coalesce(o.refund_amount,0) else 0 end)';
        $sum = "count(*) as num,count(*) $done as done,count(*) filter (where o.status=9) as canceled,"
            .$y("sum($goods) $done").' as turnover,'
            .$y("sum(o.store_income) $done").' as store_income,'
            .$y("sum($income - $goods) $done").' as delivery_fee,'
            .$y("sum($income) $done").' as total_income';
        $this->data->shops = $this->db->rows("select o.shop_id,s.name,$sum from qd_order o left join qd_shop s on s.id=o.shop_id $where "
            ."group by o.shop_id,s.name order by turnover desc,done desc,num desc");
        $this->data->total = $this->db->rows("select $sum from qd_order o $where")[0] ?? null;
        return [$start,$end];
    }

    /**
     * 概述页点「今日配送费」进来：一段日期内（默认今天，按下单时间）已完成订单的配送费和分账，以及每个配送员的单数和收入
     * 配送费：顾客付的配送费（含一单多餐费的叠加费）；配送员收入、平台配送收入是订单完成分账的结果（cls_account）
     * GET /index/delivery?start=2026-11-01&end=2026-11-07
     */
    public function delivery()
    {
        $this->need('dashboard');
        $this->data->active = 'dashboard';
        [$start,$end,$where] = $this->range();
        $y = fn($expr) => "round(coalesce($expr,0)/100.0,2)";
        $where .= ' and o.status=4 and o.take_type<>2';
        $sum = 'count(*) as num,'.$y('sum(o.delivery_fee)').' as delivery_fee,'.$y('sum(o.deliveryer_fee)').' as deliveryer_fee,'
            .$y('sum(o.agent_delivery_income)').' as agent_delivery_income,'.$y('sum(o.agent_delivery_income-o.deliveryer_fee)').' as agent_delivery_net';
        $this->data->total = $this->db->rows("select $sum from qd_order o $where")[0] ?? null;
        $this->data->riders = $this->db->rows("select o.deliveryer_id,d.realname,d.mobile,$sum from qd_order o left join qd_deliveryer d on d.id=o.deliveryer_id $where "
            ."group by o.deliveryer_id,d.realname,d.mobile order by deliveryer_fee desc,num desc");
        $this->page_view(self::rangeTitle($start,$end).'配送费');
    }

    /**
     * 统计页的日期区间（GET start、end，只看一天也可以传 date），默认今天，最长一年；结果也放进 $this->data 给 index/range 视图用
     * @return array [开始日期, 结束日期, where 条件（表别名 o=qd_order，按下单时间）]
     */
    private function range(): array
    {
        $date = (string)get('date');
        $start = $this->isDate($date) ? $date : (string)get('start');
        $end = $this->isDate($date) ? $date : (string)get('end');
        $start = $this->isDate($start) ? $start : date('Y-m-d');
        $end = $this->isDate($end) ? $end : $start;
        if($end < $start){
            [$start,$end] = [$end,$start];
        }
        if(strtotime($end) - strtotime($start) > 366 * 86400){
            $start = date('Y-m-d',strtotime($end.' -365 days'));
        }
        $this->data->start = $start;
        $this->data->end = $end;
        return [$start,$end,'where o.created_at >= '.$this->db->quote($start).'::date and o.created_at < '.$this->db->quote($end).'::date + 1 and '.$this->orderScope('o')];
    }

    /**
     * 页面标题前缀：今日 / 2026-10-31 / 2026-10-01 至 2026-10-31
     */
    private static function rangeTitle(string $start, string $end): string
    {
        return $start === $end ? ($start === date('Y-m-d') ? '今日' : $start.' ') : "$start 至 $end ";
    }

}
