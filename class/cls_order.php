<?php
/**
 * 订单相关的字典(状态/支付方式/渠道等)，订单、统计、财务页共用
 * 订单数据在顾客端的 qd_order / qd_order_item，金额单位是"分"，页面显示用 yuan() 换算
 * 2026-10-22
 * update 2026-10-23 状态改用顾客端编号：0待支付 1待接单 2已接单 3配送中 4已完成 9已取消
 */
class cls_order
{
    public array $status = [0=>'待支付',1=>'待接单',2=>'已接单',3=>'配送中',4=>'已完成',9=>'已取消'];
    public array $statusTag = [0=>'',1=>'warn',2=>'',3=>'',4=>'ok',9=>'danger'];
    //未完成(可接单/指派/完成/取消)的状态
    public array $open = [1,2,3];
    public array $refund = [0=>'',1=>'退款申请中',2=>'已退款',3=>'退款已拒绝'];
    public array $payType = [
        'wechat'=>'微信支付','alipay'=>'支付宝支付','helipay_wechat'=>'合利宝微信支付','helipay_alipay'=>'合利宝支付宝支付',
        'balance'=>'余额支付','offline_wechat'=>'线下微信','offline_alipay'=>'线下支付宝','pos'=>'POS刷卡','cash'=>'现金支付',
    ];
    public array $type = ['takeout'=>'外卖','dinein'=>'店内','errand'=>'跑腿'];
    public array $errandFrom = [1=>'顾客发单',2=>'商户发单'];
    //订单类型 => 查看/操作需要的权限
    public array $typePerm = ['takeout'=>'order/takeout','dinein'=>'order/dinein','errand'=>'plugin/errand_order'];
    public array $channel = ['wxmp'=>'微信公众号','wxapp'=>'微信小程序','alipay'=>'支付宝小程序','app'=>'顾客APP','cashier'=>'收银台'];

    public function __construct($params = '')
    {
    }

    /**
     * 订单状态文字：已接单且已指派配送员的显示为"待取货"
     */
    public function statusText(object $o): string
    {
        $s = (int)$o->status;
        if($s === 2 && (int)($o->deliveryer_id ?? 0) > 0){
            return '待取货';
        }
        return $this->status[$s] ?? (string)$s;
    }

    /**
     * 分 → 元(两位小数的字符串)
     */
    public static function yuan(mixed $cents): string
    {
        return number_format((int)$cents / 100,2,'.','');
    }

    /**
     * 元 → 分
     */
    public static function cents(mixed $yuan): int
    {
        return (int)round((float)$yuan * 100);
    }
}
