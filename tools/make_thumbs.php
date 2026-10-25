<?php
/**
 * 补齐缩略图：给已有的菜品图(qd_dish.image)、商户 logo(qd_shop.logo) 生成缩略图并写入 thumb / logo_thumb
 * 只处理还没有缩略图的记录，可以重复执行；生成的文件属于执行用户，所以要用 daemon 执行：
 *   sudo -u daemon php tools/make_thumbs.php
 * 2026-10-24
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = '';
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';
require 'class/cls_thumb.php';

$db = new cls_postgresql();
$thumb = new cls_thumb();
foreach ([['dish','image','thumb'],['shop','logo','logo_thumb']] as [$table,$col,$thumbCol]){
    $rows = $db->select($table,"where $col<>'' and $thumbCol='' order by id","id,$col");
    $done = $skip = 0;
    foreach ($rows as $i=>$row){
        $url = $thumb->forUrl($row->$col);
        if($url !== ''){
            $db->update($table,['id'=>(int)$row->id],[$thumbCol=>$url]);
            $done++;
        }else{
            $skip++;
        }
        if(($i + 1) % 100 === 0){
            echo "qd_$table ".($i + 1).'/'.count($rows)."\n";
        }
    }
    echo "qd_$table: 生成 $done 个，跳过 $skip 个（外链或无法处理的图片，顾客端用原图）\n";
}
