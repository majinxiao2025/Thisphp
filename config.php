<?php
/**
 * Copyright © 2017-2025 Braveten Technology Co., Ltd.
 * Engineer: Makin
 * Date: 2020/11/22
 * Time: 3:31 下午
 */
/* 多域名(2026-10-22 整合自 btba_www)：同一个站绑定多个根域时，站内链接跟着当前访问的域名走。
   必须用白名单，不能直接拿 $_SERVER['HTTP_HOST'] 拼：Host 是客户端可以伪造的请求头(Host 头注入)，
   直接用它拼链接或 cookie domain，可被用来钓鱼或投毒共享缓存。
   对不上白名单的 Host(以及 CLI 下没有 HTTP_HOST)一律落回 $siteRoots[0]。 */
$siteRoots = ['x.com'];
$siteHost  = strtolower(preg_replace('/:\d+$/','',$_SERVER['HTTP_HOST'] ?? ''));
$siteRoot  = $siteRoots[0];
foreach ($siteRoots as $r) {
    if ($siteHost === $r || str_ends_with($siteHost,'.'.$r)) { $siteRoot = $r; break; }
}
$siteWww = 'https://www.'.$siteRoot.'/';

$config = (object)[
    'version'=>'1.0',
    //视图文件扩展名
    'view_ext'=>'',//.min.php
    'page404'=>'404.html',
    //域名白名单和本次命中的根域，controller::siteLink() 等处共用同一份
    'siteRoots'=>$siteRoots,
    'siteRoot'=>$siteRoot,
    //登录态签名密钥，controller::signUid()/verifyUid() 使用；只在服务器端使用，部署时务必改成随机长字符串
    //生成方式：php -r 'echo bin2hex(random_bytes(32));'
    'authSecret'=>'',
    //信任的反向代理IP，只有来自这些IP的请求才读取 X-Forwarded-For
    'trusted_proxies'=>['127.0.0.1','::1'],
    //Meilisearch 前台检索：key 请使用只有 search 权限的 key，不要用 master key
    'meilisearch'=>(object)[
        'url'=>'http://127.0.0.1:7700',
        'key'=>'',
        'index'=>'index_db'
    ],
    'cookie'=>(object)[
        'domain'=>'',
        'nickname'=>''
    ],
    'session'=>(object)[
        'register_ver'=>'register_ver',
        'resetpwd_ver'=>'resetpwd_ver',
        'id_name'=>'user_id'
    ],
    'send'=>(object)array(
        'mobile_url'=>'' //未使用
        ,'email'=>(object)array(
            'smtp'=>array('smtpdm.aliyun.com'),
            'user'=>array(''),
            'pwd'=>array('')
        )
    ),
    //自定义后端服务器接口
    'http'=>(object)[
        'admin'=>'',
        'image'=>'',
        'file'=>''
    ],
    'https'=>(object)[
        'index'=>$siteWww,
        //静态资源 CDN 前缀，controller::asset() 使用
        'cdn'=>'/external/static/',
    ],
    'info'=>(object)array(
        'sitename'=>'亲点商户后台'
    ),
    //代理后台目录：到店自取的单「顾客已取餐」时用它的 cls_account::settleOrder() 完成订单并分账（与配送端送达、后台「完成」同一套逻辑）
    //服务器上两个站点是 /www/qindian/ 下的兄弟目录
    'admin_dir'=>__DIR__.'/../global_admin',
    //顾客端接口目录：订单「打印小票」用它的 cls_printer::reprint()，和付款后自动打印同一套小票版式（2026-11-28）
    'api_dir'=>__DIR__.'/../api',
    //图片上传(clr_upload)：和代理后台共用一个图片目录和访问地址，缩略图规则也一致(cls_thumb)
    //两个站点在服务器上是 /www/qindian/ 下的兄弟目录
    'upload'=>(object)[
        'dir'=>__DIR__.'/../global_admin/external/static/uploads/',
        'url'=>'https://super.qindian.link/external/static/uploads/',
        'max_bytes'=>5*1024*1024,
    ],
    //微信支付(与 ../api 同一个商户号)：商户拒单时原路退款，见 cls_wxpay；APIv3 密钥在 config.local.php 中设置
    'wxpay'=>(object)[
        'mchid'=>'1751933169',
        'serial'=>'128992BC35D99FF9920223B6488ABEABFB6493B6',
        'api_v3_key'=>'',
        'key_path'=>'/etc/qindian/wxpay/apiclient_key.pem',
        'pub_key_path'=>'/etc/qindian/wxpay/pub_key.pem',
        'pub_key_id'=>'PUB_KEY_ID_0117519331692026102500381666001203',
    ],
    //微信小程序(与 ../api 同一个小程序)：桌台的桌码（小程序码，cls_wechat::wxaCode()）；secret 在 config.local.php 中设置
    'wechat'=>(object)[
        'appid'=>'wxce0b2ea36a6e6efd',
        'secret'=>'',
        //扫桌码打开的小程序页面，onLoad 的 options.scene 为「t=桌台id」
        'table_page'=>'pages/dinein/index',
        //release 正式版、trial 体验版、develop 开发版
        'env_version'=>'release',
        //普通二维码的内容前缀，后面接桌台 id（2026-11-21）；要在小程序后台配「扫普通链接二维码打开小程序」规则（前缀 https://qindian.link/t），留空不提供普通二维码
        'table_link'=>'https://qindian.link/t?id=',
    ],
    //芯烨云打印开放平台(与 ../api 同一个开发者账号)：商户保存打印机时自动添加到这个账号下，才能打印订单小票
    'xpyun'=>(object)[
        'user'=>'790709592@qq.com',
        //开发者 UserKEY，在 config.local.php 中设置
        'user_key'=>'',
    ],
];

/* 密钥等不能进 git 的配置放在 config.local.php(只存在于服务器上，已加入 .gitignore)，在这里覆盖上面的值，例如：
   <?php
   $config->xpyun->user_key = '...';
   $config->wxpay->api_v3_key = '...';
   .htaccess 禁止直接访问 index.php 以外的 .php */
if (is_file(__DIR__.'/config.local.php')) {
    require __DIR__.'/config.local.php';
}
return $config;
