<?php
/**
 * 定时任务：刷新打印机在线状态，重试没打出来的小票（见 class/cls_printer.php），每分钟一次
 * 打印完顺便发订单通知（订阅消息，见 class/cls_notice.php），出单自动接单的订单当轮就能发接单通知
 *   * * * * * php /www/qindian/api/tools/cron_print.php >> /tmp/qindian_print.log 2>&1
 * 用 daemon 用户的 crontab 执行（与 php-fpm 同一用户，能读 config.local.php）
 * 2026-10-25
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = '';
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';
require 'class/cls_printer.php';
require 'class/cls_notice.php';

//防止上一轮还没跑完时重叠执行
$lock = fopen(sys_get_temp_dir().'/qindian_cron_print.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){
    exit;
}
$db = new cls_postgresql();
$printer = new cls_printer();
$printer->refreshStatus($db);
$n = $printer->retry($db);
if($n){
    echo date('Y-m-d H:i:s')." 处理打印任务 $n 个\n";
}

//通知出错不影响下一轮打印
try{
    $n = (new cls_notice())->run($db);
    if($n){
        echo date('Y-m-d H:i:s')." 发送订单通知 $n 条\n";
    }
}catch(Throwable $e){
    error_log('[notice] '.$e->getMessage());
}
