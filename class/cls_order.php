<?php
/**
 * 订单相关的字典(状态/支付方式/渠道等)，订单、统计、财务页共用
 * 2026-10-22
 */
class cls_order
{
    public array $status = [1=>'待接单',2=>'已确认',3=>'待配送',4=>'配送中',5=>'已完成',6=>'已取消'];
    public array $statusTag = [1=>'warn',2=>'',3=>'warn',4=>'',5=>'ok',6=>'danger'];
    public array $kind = [1=>'普通单',2=>'预订单',3=>'秒杀订单'];
    public array $takeType = [1=>'外卖单',2=>'自提单'];
    public array $deliveryType = [1=>'平台配送',2=>'商家配送'];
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
}
