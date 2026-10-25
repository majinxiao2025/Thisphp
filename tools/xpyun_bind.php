<?php
/**
 * 把总后台录入的芯烨云打印机（qd_printer，brand=xinye，启用中）添加到开发者账号下，并显示在线状态
 * 新增打印机后执行一次：sudo -u daemon php tools/xpyun_bind.php
 * 2026-10-25
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = '';
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';
require 'class/cls_xpyun.php';

$xpyun = new cls_xpyun();
if(!$xpyun->enabled()){
    exit("芯烨云没有配置开发者账号或 UserKEY（config.php / config.local.php 的 xpyun）\n");
}
$db = new cls_postgresql();
$printers = $db->select('printer',"where brand='xinye' and status=1 order by id",'id,sn,name,store_id');
if(!$printers){
    exit("没有启用中的芯烨云打印机，请先在总后台「打印机」里添加\n");
}
$res = $xpyun->addPrinters(array_map(fn($p)=>['sn'=>$p->sn,'name'=>$p->name !== '' ? $p->name : '商户'.$p->store_id],$printers));
echo '添加结果：'.json_encode($res,JSON_UNESCAPED_UNICODE)."\n";
$statusText = [0=>'离线',1=>'在线正常',2=>'在线异常（缺纸等）'];
foreach ($printers as $p){
    $s = $xpyun->status($p->sn);
    echo "#$p->id $p->sn 商户 {$p->store_id}：".($s === null ? '查询失败' : $statusText[$s] ?? "未知($s)")."\n";
}
