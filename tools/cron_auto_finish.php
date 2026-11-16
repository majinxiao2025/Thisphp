<?php
/**
 * 定时任务：按"订单相关设置"自动完成订单并分账
 * crontab 每分钟一次（自动退款要按分钟算，服务器上就是每分钟）：
 *   (星号) * * * * php /站点目录/tools/cron_auto_finish.php >> /tmp/auto_finish.log 2>&1
 *
 * 规则：
 *  - 外卖/店内分别读 takeout_auto_finish / dinein_auto_finish(分钟)，0 表示不自动完成
 *  - 只处理商家已接单(accepted_at 有值)、已支付、没有待处理退款申请的未完成订单
 *  - 外卖单从骑手取餐（配送中，picked_at）起算，还没取餐的（未出餐也自动完成时）从接单起算；店内单从接单起算 2026-11-01
 *  - 状态按顾客端编号：2已接单 3配送中；"未出餐是否自动完成"为否时，外卖单只完成配送中(3)的
 *  - 完成走 cls_account::settleOrder()，与后台"完成"按钮同一套分账逻辑，is_settled 防重复入账
 *  - 每轮先处理退款申请：顾客申请退款后商家超过"订单相关设置"的 refund_auto_agree 分钟（默认 10）没处理的自动同意并原路退款（cls_account::autoRefund()）
 * 2026-10-23
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';
require 'class/cls_setting.php';
require 'class/cls_account.php';

//防止上一轮还没跑完时重叠执行
$lock = fopen(sys_get_temp_dir().'/gadmin_auto_finish.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){
    echo date('Y-m-d H:i:s')." 上一轮仍在执行，跳过\n";
    exit;
}

$db = new cls_postgresql();
$set = (new cls_setting())->get($db,'order');
$account = new cls_account();
//顾客申请退款后商家超时没处理的自动退款（2026-11-16，见 cls_account::autoRefund()），放在这里是因为这个任务已经每分钟跑一次
foreach ($account->autoRefund($db,(int)($set['refund_auto_agree'] ?? 0)) as $msg){
    echo date('Y-m-d H:i:s')." 自动退款：$msg\n";
}
$plans = [
    'takeout'=>[(int)$set['takeout_auto_finish'], (string)$set['auto_finish_unmade'] === '1' ? '2,3' : '3','coalesce(picked_at,accepted_at)'],
    'dinein'=>[(int)$set['dinein_auto_finish'], '2,3','accepted_at'],
];
foreach ($plans as $type => [$minutes,$statuses,$since]){
    if($minutes <= 0){
        continue;
    }
    //每轮最多 500 单，处理不完下一轮继续
    $rows = $db->rows("select id,order_no from qd_order where type='$type' and status in ($statuses) and paid_at is not null and refund_status<>1
        and accepted_at is not null and $since < now() - interval '$minutes minutes' order by id limit 500");
    $ok = 0;
    foreach ($rows as $o){
        $err = $account->settleOrder($db,(int)$o->id,'系统自动完成');
        if($err === ''){
            $ok++;
        }else{
            echo date('Y-m-d H:i:s')." 订单 {$o->order_no} 自动完成失败：$err\n";
        }
    }
    if($rows){
        echo date('Y-m-d H:i:s')." $type 超过 {$minutes} 分钟的订单 ".count($rows)." 单，完成 $ok 单\n";
    }
}
flock($lock,LOCK_UN);
