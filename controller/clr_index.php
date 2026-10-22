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
        $today = $db->rows("select count(*) as num,
            count(*) filter (where status=5) as done,
            coalesce(sum(pay_amount) filter (where status=5),0) as turnover,
            coalesce(sum(store_income) filter (where status=5),0) as store_income,
            coalesce(sum(agent_fee+agent_delivery_income-agent_subsidy-platform_fee-deliveryer_fee) filter (where status=5),0) as agent_income
            from bt_order where created_at >= current_date")[0] ?? null;
        $this->data->stats = [
            '今日订单'=>$today->num ?? 0,
            '今日完成'=>$today->done ?? 0,
            '今日营业额(元)'=>$today->turnover ?? '0.00',
            '今日商户收入(元)'=>$today->store_income ?? '0.00',
            '今日代理收入(元)'=>$today->agent_income ?? '0.00',
            '待接单'=>$db->select_count('order','where status=1'),
            '待配送'=>$db->select_count('order','where status in (2,3)'),
            '商户总数'=>$db->select_count('store','where status=1 and deleted_at is null'),
            '营业中商户'=>$db->select_count('store','where status=1 and is_open=1 and deleted_at is null'),
            '入驻待审核'=>$db->select_count('store','where status=0 and deleted_at is null'),
            '7日内新入驻'=>$db->select_count('store',"where created_at > now() - interval '7 days' and deleted_at is null"),
            '配送员总数'=>$db->select_count('deliveryer','where deleted_at is null'),
            '接单中配送员'=>$db->select_count('deliveryer','where work_status=1 and deleted_at is null'),
        ];
        $this->data->todo = [
            ['商家提现','merchant/cash','/merchant/cash',$db->select_count('cash',"where owner_type='store' and status=0")],
            ['配送员提现','deliveryer/cash','/deliveryer/cash',$db->select_count('cash',"where owner_type='deliveryer' and status=0")],
            ['门店审核','merchant/join','/merchant/join',$this->data->stats['入驻待审核']],
            ['催单','order/remind','/order/remind',$db->select_count('order','where is_remind=1')],
            ['退款申请','order/refund','/order/refund',$db->select_count('order','where refund_status=1')],
            ['待审核评价','service/comment','/comment?status=0',$db->select_count('comment','where status=0')],
        ];
        $this->page_view('运营概述');
    }

}
