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
    //小票打印任务状态（顾客端 qd_print_job，见 api 的 cls_printer）
    public array $printStatus = [0=>'待打印',1=>'已打印',2=>'发送失败待重试',3=>'发送中',4=>'等打印机出单',9=>'打印失败'];
    //后厨联 2026-10-30 起不再打印，保留名称用于显示历史打印记录
    public array $printKind = ['kitchen'=>'后厨联','rider'=>'骑手联'];
    //骑手联付款 10 分钟内（预约单到预约送达时间）没打出来，api 的定时任务自动拒单（取消并原路退款）时记的退款原因，与 api 的 cls_printer::REJECT_REASON 一致
    public const PRINT_REJECT_REASON = '商家未接单（小票打印失败），自动退款';
    //小票打印失败的订单：已被自动拒单的，以及骑手联全部失败、定时任务还没来得及拒单的；o 是 qd_order 的别名
    public const PRINT_FAILED_SQL = "((o.status=9 and o.refund_reason='".self::PRINT_REJECT_REASON."')
        or (o.status=1 and exists (select 1 from qd_print_job j where j.order_id=o.id and j.kind='rider')
        and not exists (select 1 from qd_print_job j where j.order_id=o.id and j.kind='rider' and j.status<>9)))";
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
     * 预约单送达日期的显示：今天为空，明天「明天」，后天「后天」，再远或已经过去的「11-04」；立即送出的单（delivery_at 为空）为空
     * 与 api 的 cls_qindian::deliveryDay() 一致 2026-11-03
     */
    public static function deliveryDay(?string $deliveryAt): string
    {
        if(!$deliveryAt){
            return '';
        }
        $tz = new DateTimeZone('Asia/Shanghai');
        $at = (new DateTimeImmutable($deliveryAt))->setTimezone($tz);
        $days = (int)(new DateTimeImmutable('today',$tz))->diff($at->setTime(0,0))->format('%r%a');
        return match($days){0=>'',1=>'明天',2=>'后天',default=>$at->format('m-d')};
    }

    /**
     * 预约时间：今天的只显示 13:00，别的日子带上日期，如「明天 13:00」
     */
    public static function deliveryText(object $o): string
    {
        $day = self::deliveryDay($o->delivery_at ?? null);
        return ($day === '' ? '' : "$day ").$o->delivery_time;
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

    /**
     * 套餐内容（qd_dish.combo / qd_order_item.combo，batch34/35）整理成 [['name'=>..,'count'=>..], ...]
     * 存的是 JSON 文本 [{"name":"可乐","count":1}]（数据库类读出来已经解成数组）；也认最早的逗号写法「汉堡，薯条，可乐」（每样 1 个）
     * 最多 20 样，名称 20 字以内，数量 1~99；和 api 的 cls_qindian::comboItems() 规则一致 2026-11-16
     * @param mixed $combo
     * @return array
     */
    public static function comboItems(mixed $combo): array
    {
        if(is_string($combo)){
            $combo = trim($combo);
            $combo = str_starts_with($combo,'[') ? (json_decode($combo,true) ?? [])
                : array_map(fn($name) => ['name'=>$name,'count'=>1],preg_split('/[，,、+＋\n]+/u',$combo));
        }
        $items = [];
        foreach (is_array($combo) ? $combo : [] as $item){
            $item = (array)$item;
            $name = mb_substr(trim((string)($item['name'] ?? '')),0,20);
            if($name !== ''){
                $items[] = ['name'=>$name,'count'=>max(1,min(99,(int)($item['count'] ?? 1)))];
            }
        }
        return array_slice($items,0,20);
    }

    /**
     * 套餐内容写进数据库的文本：没有内容存空串
     */
    public static function comboJson(mixed $combo): string
    {
        $items = self::comboItems($combo);
        return $items ? json_encode($items,JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * 页面上显示的套餐内容：「香辣鸡腿堡x1、薯条x1、可乐x1」
     */
    public static function comboText(mixed $combo): string
    {
        return implode('、',array_map(fn($i) => $i['name'].'x'.$i['count'],self::comboItems($combo)));
    }
}
