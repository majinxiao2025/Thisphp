<?php
/**
 * 定时任务：发订单状态通知（订阅消息，见 class/cls_notice.php），每分钟一次
 *   * * * * * php /www/qindian/api/tools/cron_notice.php >> /tmp/qindian_notice.log 2>&1
 * 用 daemon 用户的 crontab 执行（与 php-fpm 同一用户，能读 config.local.php 里的小程序 secret）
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
