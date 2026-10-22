<?php
/**
 * 命令行创建/重置超级管理员
 * 用法：php tools/create_admin.php <登录账号>
 * 密码从终端交互输入(不出现在命令历史里)，已存在的账号会重置密码并设为超级管理员
 * 2026-10-22
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';

$username = $argv[1] ?? '';
if(!preg_match('/^[a-zA-Z0-9_]{3,50}$/',$username)){
    fwrite(STDERR,"用法：php tools/create_admin.php <登录账号>（3-50 位字母数字下划线）\n");
    exit(1);
}
fwrite(STDOUT,'密码(至少 8 位)：');
system('stty -echo');
$password = trim((string)fgets(STDIN));
system('stty echo');
fwrite(STDOUT,"\n");
if(strlen($password) < 8){
    fwrite(STDERR,"密码至少 8 位\n");
    exit(1);
}

$db = new cls_postgresql();
$hash = password_hash($password,PASSWORD_DEFAULT);
if($db->select_one('admin',['username'=>$username],'id')){
    $db->update('admin',['username'=>$username],['password'=>$hash,'is_super'=>1,'status'=>1]);
    echo "已重置 $username 的密码\n";
}else{
    $db->insert('admin',['username'=>$username,'realname'=>$username,'password'=>$hash,'is_super'=>1,'status'=>1]);
    echo "已创建超级管理员 $username\n";
}
