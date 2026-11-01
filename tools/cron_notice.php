<?php
/**
 * 发订单状态通知（订阅消息，见 class/cls_notice.php）
 * 线上已经由 tools/cron_print.php 每分钟顺便发送，不用再单独装这个定时任务；这里留着手动执行（用 daemon 用户）
 * 2026-10-30
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = '';
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';
require 'class/cls_notice.php';

//防止上一轮还没跑完时重叠执行
$lock = fopen(sys_get_temp_dir().'/qindian_cron_notice.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){
    exit;
}
$n = (new cls_notice())->run(new cls_postgresql());
if($n){
    echo date('Y-m-d H:i:s')." 发送订单通知 $n 条\n";
}
