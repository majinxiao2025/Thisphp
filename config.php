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
//营业时间判断、订单号等都按北京时间
date_default_timezone_set('Asia/Shanghai');

$config = (object)[
    'version'=>'1.0',
    //视图文件扩展名
    'view_ext'=>'',//.min.php
    'page404'=>'404.html',
    //域名白名单和本次命中的根域，controller::siteLink() 等处共用同一份
    'siteRoots'=>$siteRoots,
    'siteRoot'=>$siteRoot,
    //登录态签名密钥，controller::signUid()/verifyUid() 使用；只在服务器端使用，在 config.local.php 中设置为随机长字符串
    //生成方式：php -r 'echo bin2hex(random_bytes(32));'
    'authSecret'=>'',
    //信任的反向代理IP，只有来自这些IP的请求才读取 X-Forwarded-For
    'trusted_proxies'=>['127.0.0.1','::1'],
    //PostgreSQL 连接，cls_postgresql 使用；prefix 为表名前缀，代码里传表名时不带前缀
    //host 为 socket 目录时走本机 peer 认证：php-fpm 以 daemon 运行，对应数据库角色 daemon，不需要密码
    'db'=>(object)[
        'host'=>'/var/run/postgresql',
        'port'=>5432,
        'name'=>'qindian',
        'user'=>'daemon',
        'password'=>'',
        'prefix'=>'qd_',
    ],
    //微信小程序，user/login 用 wx.login 的 code 换 openid；secret 只能放在服务器端，在 config.local.php 中设置
    'wechat'=>(object)[
        'appid'=>'wxce0b2ea36a6e6efd',
        'secret'=>'',
    ],
    //订单状态通知（小程序订阅消息，cls_notice）：在小程序后台「订阅消息」里选好模板后，把模板 id 和字段对应关系填在这里
    //data 的键是模板里的字段名（如 thing2、phrase3，后面的数字以模板详情为准），值里可以用：
    //  {orderNo} 订单号  {shopName} 商家  {status} 状态（如 商家已接单）  {hint} 说明  {time} 状态变化时间  {amount} 实付金额  {items} 菜品  {remark} 备注  {pickupCode} 取餐号  {pickupRemark} 取餐号加备注（如 取餐号12，不要香菜）
    //id 为空的状态不发；几种状态可以共用一个模板（同一个 id 只请求一次授权，一次授权只能发一条）
    'notice'=>(object)[
        //点通知打开哪个版本：formal 正式版、trial 体验版、developer 开发版
        'state'=>'formal',
        'kinds'=>[
            //外卖配送的订单商家已接单（打印机出单自动接单或商家手动接单）：外卖接单成功通知
            'accepted'=>['id'=>'dEZ-6ITh-nMBlH1YrfrRrSYJsvkwChIdpdijjmxDlWg','data'=>['thing1'=>'{shopName}','thing2'=>'{items}','character_string6'=>'{orderNo}','thing5'=>'{remark}']],
            //到店自取的订单商家已接单：下单成功通知，没有取餐号字段，取餐号写在备注前面
            'pickup'=>['id'=>'QTHV4Sp4tKEhhnX3n5qnus1U3wT_6HDwgGg3uQUa3VA','data'=>['thing22'=>'{shopName}','thing5'=>'{items}','amount12'=>'{amount}','character_string37'=>'{orderNo}','thing26'=>'{pickupRemark}']],
            //骑手已取餐，配送中：订单配送通知，送出时间是骑手取餐的时间，订单状态为「骑手配送中」
            'delivering'=>['id'=>'D_mD69AHnidWea2TalAD2mdQMw2MF_aWz1zOzCjp_qE','data'=>['thing1'=>'{shopName}','thing6'=>'{items}','time4'=>'{time}','phrase15'=>'{status}']],
            //已送达，或到店自取的订单商家确认已取餐：订单完成通知，订单状态为「订单已送达」或「已取餐」
            'done'=>['id'=>'A_VDfVHc-Tubz0ZQAetu2Ww7bJTL15fDz88CjHsVKj8','data'=>['thing1'=>'{shopName}','thing9'=>'{items}','character_string2'=>'{orderNo}','phrase14'=>'{status}','date7'=>'{time}']],
            //已付款后取消（顾客取消、商家拒单、打印失败自动拒单、后台取消）（没有模板，不发）
            'canceled'=>['id'=>'','data'=>[]],
        ],
    ],
    //顾客头像（cls_avatar）：和总后台、商户后台共用一个图片目录和访问地址，服务器上是 /www/qindian/ 下的兄弟目录
    'upload'=>(object)[
        'dir'=>__DIR__.'/../global_admin/external/static/uploads/',
        'url'=>'https://super.qindian.link/external/static/uploads/',
        'max_bytes'=>5*1024*1024,
    ],
    //微信支付（小程序支付，APIv3）：凭证没配齐时支付功能整体关闭，见 cls_wxpay::enabled()
    //APIv3 密钥只放 config.local.php；私钥和公钥文件放服务器 /etc/qindian/wxpay/（root:daemon 640，不在网站目录）
    'wxpay'=>(object)[
        'mchid'=>'1751933169',
        //商户 API 证书序列号：商户平台 → 账户中心 → API 安全 → 管理证书
        'serial'=>'128992BC35D99FF9920223B6488ABEABFB6493B6',
        //APIv3 密钥（32 位），在 config.local.php 中设置
        'api_v3_key'=>'',
        'key_path'=>'/etc/qindian/wxpay/apiclient_key.pem',
        //微信支付公钥和公钥 ID，用来验证微信支付的响应和回调签名
        'pub_key_path'=>'/etc/qindian/wxpay/pub_key.pem',
        'pub_key_id'=>'PUB_KEY_ID_0117519331692026102500381666001203',
        'notify_url'=>'https://api.qindian.link/pay/notify',
        //下单后多少分钟内未支付自动取消，微信那边同时不再接受支付
        'unpaid_minutes'=>15,
    ],
    //商户后台地址：顾客申请退款时打印的提醒小票上印这个网址和订单的二维码（cls_printer::printRefund()）
    'shop_admin_url'=>'https://shop.qindian.link',
    //芯烨云打印：付款成功后给商户的打印机打骑手联（cls_printer）；UserKEY 只放 config.local.php
    'xpyun'=>(object)[
        //芯烨云开放平台的开发者账号（原站用的是 3349855400@qq.com，打印机要添加到本账号下才能打印）
        'user'=>'790709592@qq.com',
        //开发者 UserKEY，在 config.local.php 中设置
        'user_key'=>'',
    ],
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
        'sitename'=>'站点名称'
    )
];

/* 密钥等不能进 git 的配置放在 config.local.php(只存在于服务器上，已加入 .gitignore)，在这里覆盖上面的值，例如：
   <?php
   $config->authSecret = '...';
   $config->wechat->secret = '...';
   本地没有这个文件，PhpStorm 自动上传不会覆盖服务器上的版本；.htaccess 禁止直接访问 index.php 以外的 .php */
if (is_file(__DIR__.'/config.local.php')) {
    require __DIR__.'/config.local.php';
}
return $config;
