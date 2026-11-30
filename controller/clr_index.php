<?php
/**
 * 首页：本店概况(营业开关、菜品数、资质是否齐全)和常用入口
 * 2026-10-25
 */
class clr_index extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->user();
        $this->data->tab = 'index';
    }

    public function index()
    {
        $sid = $this->data->user->shop->id;
        //扫码点餐（堂食）入口：平台给本店的代理开通了才显示（2026-11-20）
        $this->data->dinein = $this->dineinAgent();
        $this->data->stat = $this->db->rows("select
                (select count(*) from qd_dish where shop_id=$sid and status=1) as dish_on,
                (select count(*) from qd_dish where shop_id=$sid and status<>1) as dish_off,
                (select count(*) from qd_category where shop_id=$sid) as cate_num,
                (select count(*) from qd_dish where shop_id=$sid and status=1 and image='') as no_image")[0];
        //今天(北京时间)的订单：已付款的，取消的不算营业额；营业额不含配送费（配送费归配送员），扣掉已退款的金额 2026-11-16
        $this->data->orders = $this->db->rows("select count(*) filter (where status=1) as new,
                count(*) filter (where refund_status=1) as refund,
                count(*) filter (where paid_at >= current_date and status<>9) as today,
                coalesce(sum(greatest(0,pay_total - delivery_fee - case when refund_status=2 then coalesce(refund_amount,0) else 0 end)) filter (where paid_at >= current_date and status<>9),0) as turnover
            from qd_order where shop_id=$sid and paid_at is not null")[0];
        //外卖配送开关和配送范围内有没有接单中的配送员（has_rider，规则同 api 的 cls_qindian::noRiderShops()，2026-11-30）
        $this->data->shop = $this->db->rows("select to_char(s.open_time,'HH24:MI') as open_time,to_char(s.close_time,'HH24:MI') as close_time,
                coalesce(x.license_img,'') as license_img,coalesce(x.food_license_img,'') as food_license_img,coalesce(x.health_cert_img,'') as health_cert_img,
                x.food_license_end,x.health_cert_end,s.delivery_on,s.direct,s.pickup_allowed,s.pickup_on,
                exists (select 1 from qd_deliveryer d left join qd_school sc on sc.id=s.school_id where d.work_status=1 and d.is_audit=1
                    and d.perm_takeout=1 and d.deleted_at is null and d.password<>'' and ((d.agent_id>0 and d.agent_id=sc.agent_id)
                    or (d.agent_id=0 and qd_distance_km(d.home_lng,d.home_lat,x.lng,x.lat) <= d.range_km))) as has_rider
            from qd_shop s left join qd_store x on x.id=s.id where s.id=$sid")[0];
        $this->data->refundMinutes = $this->autoRefundMinutes();
        $this->page_view($this->data->user->shop->name);
    }
}
