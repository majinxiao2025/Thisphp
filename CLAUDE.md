# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 项目

这是亲点校园外卖微信小程序（`~/WeChatProjects/qindian`）的后端接口，基于下面介绍的 Thisphp 框架。

- 接口：`clr_school`（学校列表/详情，含推荐菜品、宿舍楼、送达时间设置）、`clr_shop`（商家列表/详情/菜单）、`clr_user`（`login`：`wx.login` 的 code 换 token；`profile`：口味偏好 `qd_user.taste`（下单时由 `clr_order::create()` 用备注覆盖保存）和昵称、头像；`nickname`：保存昵称；`avatar`：上传头像，`class/cls_avatar.php` 裁成 200x200 的 JPEG，存在和总后台共用的图片目录 `config->upload`（`../global_admin/external/static/uploads/avatar/年月/`，用 https://super.qindian.link 访问），换头像时删旧文件）、`clr_address`（会员的收货地址簿：列表/保存/删除，构造函数里统一校验登录，每人最多 20 个，最多一个默认）、`clr_order`（订单列表 `list?status=all|unpaid|doing|done|canceled&page=`、详情 `detail?orderNo=`、角标 `summary`、首页状态条 `active`（最近 24 小时内状态 0–3 的订单）、首页「你常吃的」`frequent?school_id=`、取消 `cancel`（未付款的直接取消；已付款、待接单的取消并全额原路退款，`refund_reason` 为 `USER_CANCEL_REASON`，微信没受理的留在总后台退款单）、申请退款 `refund`（已接单、配送中或送达 24 小时内，记为退款申请中，给商家打印机打一张提醒小票（印商户后台网址和这单的二维码，`cls_printer::printRefund()`），由商家在商户后台（或平台在总后台退款单）同意或拒绝，拒绝原因存 `refund_reply`、订单照常进行；付款后 `FREE_CANCEL_SECONDS` 秒内已接单的订单可以直接 `cancel` 全额退款，并补打取消小票）、评价 `comment`（已完成订单每单一次，写入总后台的 `qd_comment`，订单详情返回 `comment` 和商家回复）、订阅消息模板 `templates`、催单 `remind`（写 `is_remind`/`remind_count`，每单最多 3 次）；下单，金额按数据库价格重新计算；商家休息中也能下单，但 `deliveryTime` 不能是 `now`，预约时间 `HH:MM` 要落在营业时段内，表示下单后最近的这个时间）。公用的参数校验和商家查询在 `class/cls_qindian.php`：商家一律通过它的 `shops()`/`shop()` 查询，不要直接查 `qd_shop`。
- 与总后台（`../global_admin`）共用 `qindian` 库：商家以 `qd_shop` 为准，`qd_store` 是后台扩展表（`id` 与 `qd_shop.id` 相同，可能没有记录，所以用 left join）。顾客端可见 = `qd_shop.status=1`，并且扩展记录审核通过（`status=1`）、没有被删除（`deleted_at` 为空）。后台的「显示」开关 `is_show` 暂不使用，因为导入的数据大多是关的。排序是置顶 → `sort` → 热度；首页推荐的是菜品：`qd_dish.is_recommend`，只有总后台「菜品管理」能设置（商户后台不能），每校最多 8 个，按商家排序（`qd_store.is_recommend` 推荐商家和 `qd_recommend` 表都已不再使用）；首页「你常吃的」是 `clr_order::frequent()`，按用户付过款、没取消的订单里点过的次数排，最多 4 个；两者都用 `cls_qindian::dishCards()` 输出，只返回还能点的菜品。打折促销：`qd_dish.promo_price`（分，null 不促销，商户后台和总后台都能设置），低于 `price` 时才生效；实际售价一律用 `cls_qindian::DISH_PRICE` 计算（菜单、下单、首页卡片），输出的 `price` 是实际售价，`originalPrice` 是促销前原价（没促销为 0）；首页促销菜品 `clr_shop::promos?school_id=`，最多 20 个；`show_sales=0` 时 `monthlySales` 返回 null；营业时段优先用后台「营业时间设置」插件的 `qd_business_time`（`store_id` 即商家 id，可以有多段），没有配置时用 `qd_shop` 的 `open_time`/`close_time`。
- 输出字段用驼峰命名，金额单位为分，格式和小程序 `services/api.js` 约定一致。成功用 `echo_json()`，失败用 `echo_error($msg,$status)`（`{"result":"error",...}` + HTTP 状态码）。
- 微信支付（小程序支付，APIv3）：`class/cls_wxpay.php` 负责签名、JSAPI 下单、查单、关单、回调验签解密（用「微信支付公钥」验签，不用平台证书）；`controller/clr_pay.php` 有 `prepay`、`check`（支付后查单）、`notify`（回调，验签失败回 401，数据库出错回 500 让微信重试）。付款成功后订单 `status` 0→1，并写 `paid_at`、`transaction_id`；商户号、AppID、金额对不上时只写日志，不改订单。配置在 `config.php` 的 `wxpay`，APIv3 密钥放 `config.local.php`，私钥和公钥文件放服务器 `/etc/qindian/wxpay/`（root:daemon，不在网站目录）。凭证不全时 `enabled()` 为 false，支付整体关闭，也不会自动取消订单。支付开通后，未付款订单在 `unpaid_minutes`（15）分钟后微信侧不能再付，本地再多等 5 分钟后，由订单相关接口顺带改为已取消（`expireUnpaid()`，不依赖定时任务）。
- 订单状态通知（小程序订阅消息）：`class/cls_notice.php`，模板 id 和字段对应关系配置在 `config.php` 的 `notice`（id 为空的状态不发）。小程序提交订单时请用户授权 `/order/templates` 返回的模板；`tools/cron_notice.php` 每分钟（daemon 的 crontab）给 30 分钟内状态有变化的已付款订单按最新状态（已接单 / 配送中 / 已送达 / 已取消）发一条，发过的记在 `qd_order_notice`（每单每种状态一条，用户没授权的 errcode 43101 也记，不再重试）。access_token 用 `stable_token` 接口获取，缓存在系统临时目录。
- 扫桌码堂食（2026-11-20）：`clr_table::info?id=` 查桌台（`cls_qindian::dineinTable()`：桌台启用、商户 `qd_store.is_dinein`、商户学校的代理 `qd_agent.dinein_on` 都要开）；`clr_order::create()` 的 `takeType: 'dinein'` + `tableId`：商家要营业中（`isOpen`），只能立即下单，不收配送费和餐盒费、不要起送价和收货信息，订单 `type='dinein'`、`table_no`=桌号、`building_name`=「堂食 桌号」。顾客端订单接口按 `type in ('takeout','dinein')`（`USER_TYPES`），未付款超时取消也包括堂食；配送端只看 `type='takeout'`，堂食单不会进抢单。小票见 `cls_printer::ticket()`，商户在商户后台「已上餐」完成（不抽佣，`../global_admin` 的 `cls_account::splitDinein()`）。
- 首页搜索：`clr_shop::search?school_id=&kw=` 按菜名找本校的店，每家最多返回 3 个菜名。
- 小票打印（芯烨云）：订单付款成功（`clr_pay::applyPaid()` 中 status 0→1，只执行一次）时，在 `afterPaid()` 里编当日流水号 `serial_no`（每店每天从 1 开始，按北京时间，加 advisory lock 防止重号），并由 `cls_printer::enqueue()` 给这家店每台启用的芯烨打印机（总后台 `qd_printer`，brand=xinye）各生成一张骑手联任务（`qd_print_job`；2026-10-30 起不再打后厨联，上线前留下的后厨联任务重试时直接作废）。应答发出后（`fastcgi_finish_request()`）立即发给芯烨云：用 `mode=1`，打印机断网时芯烨云缓存小票、一上线马上打印，缓存有效期 `expiresIn` 到付款后 10 分钟为止，`idempotent` 按任务防止重发时打两张。发出后任务为 status 4，用 `queryOrderState` 确认真的打出来了才改为已打印（立即打印时等最多 15 秒，之后由 `tools/cron_print.php` 每分钟确认；发送失败的也由它重试，daemon 的 crontab 每分钟一次），付款超过 10 分钟骑手联还没打出来就放弃并**自动拒单**（预约单放宽到预约送达时间，缓存有效期也到那时为止，见 `cls_printer::DEADLINE`；这样商户营业前打开打印机，休息时收到的预约单马上打出来并自动接单）（`cls_printer::reject()`）：订单改为 9 已取消，`refund_status=1`、`refund_reason` 为 `cls_printer::REJECT_REASON`，再由 `refund()` 调 `cls_wxpay::refund()` 原路全额退款（退款单号为订单号加 R，重复调用只退一次），受理后 `refund_status=2`；没退成的每分钟重试 1 天。顾客端据 `REJECT_REASON` 显示「商家已拒单」，总后台订单列表据它标红（`cls_order::PRINT_REJECT_REASON`，两边文字要一致）。**骑手联确认打出来才自动接单**：订单 1 待接单 → 2 已接单，写 `accepted_at`，并在 `qd_order_log` 记一条，操作人为「打印机」。`cls_xpyun` 封装接口，配置在 `config.php` 的 `xpyun`，UserKEY 放 `config.local.php`，没配置时不生成任务。新打印机用 `sudo -u daemon php tools/xpyun_bind.php` 添加到开发者账号并查看状态。小票里的手机号中间打码。打印机在线状态由 `cron_print.php` 每分钟调 `cls_printer::refreshStatus()` 查芯烨云，写入 `qd_printer_status`；店里启用的芯烨打印机最近 5 分钟查到的都不是「在线正常」时，`cls_qindian` 输出的 `isOpen` 为 false（顾客端显示休息中、只能预约，下单不能选 `now`），没有打印机或状态没刷新的不受影响。
- 图片：菜品图和商户 logo 输出时优先用总后台生成的缩略图（`qd_dish.thumb`、`qd_shop.logo_thumb`，`coalesce(nullif(thumb,''),image)`），为空时用原图。
- 登录态：小程序把 token 放在请求头 `X-Token` 中，控制器用 `tokenUid()` 取用户 id。
- 数据库结构和初始数据在 `sql/schema.sql`、`sql/seed.sql`，表名前缀为 `qd_`。改表结构时要同时更新 `schema.sql`，并在服务器上执行对应的 `alter`。
- 部署：线上地址 https://api.qindian.link（nginx → Apache :9100 → php8.5-fpm，fpm 以 `daemon` 用户运行），代码目录为服务器上的 `/www/qindian/api`，PhpStorm 中 Deployment 的「亲点 › api」开了自动上传。数据库是服务器本机的 PostgreSQL，库名 `qindian`，属主为 `daemon`，通过 unix socket 的 peer 认证连接，不需要密码。
- 密钥（`authSecret`、微信 `secret`）放在 `config.local.php`，由 `config.php` 末尾加载，已加入 `.gitignore`。服务器上这个文件必须是 `root:daemon 640`，否则 fpm 读不到，所有接口都会报错。
- `.user.ini` 关闭了线上的 `display_errors`，错误只写日志（Apache 的 `error_log`）。

## 概述

Thisphp 是一个极简、无第三方依赖的 PHP MVC/API 框架（面向 PHP 8.5 和 Apache httpd；不再支持 PHP 5.6）。项目没有 Composer、构建步骤、lint 配置或测试套件。README 和代码注释均为中文。

唯一可用的检查是语法检查：

```sh
php -l path/to/file.php
```

框架直接部署到 Apache（或 nginx）站点根目录即可运行；路由依赖 `.htaccess` 伪静态规则，所以单独使用 `php -S` 无法正确路由。在没有伪静态的情况下，可以直接访问 `index.php?class=<名称>&method=<名称>`。

## 请求流程

1. `.htaccess` 将 `/` 重写为 `class=index&method=index`，`/foo` 重写为 `class=foo&method=index`，`/foo/bar` 重写为 `class=foo&method=bar`（class 段匹配 `[a-z_]{1,20}`，method 段匹配 `[a-zA-Z0-9_]{2,20}`）。
2. `index.php` 将 `config.php` 加载到 `$GLOBALS['config']`（是一个对象，通过 `$GLOBALS['config']->version`、`$this->config->...` 访问），用正则白名单校验 `class`/`method` 后存入 `$GLOBALS['route']`，定位 `controller/clr_<class>.php`（不存在则跳转到 `/`），实例化 `clr_<class>` 并调用 `<method>()`。
   - 只能路由到控制器**自身声明的** public 非静态方法；`__*` 魔术方法和继承来的 `view`/`page`/`not404` 都不可通过 URL 调用，不满足时走 `not404()`（真正的 404 状态码）。
   - `?page=` 在入口统一校验：只接受正整数，空值视为未传，其他一律 404。
   - 视图路径必须用 `$GLOBALS['route']`，不要用 `$_REQUEST['class']`（POST/COOKIE 可覆盖，会造成任意文件包含）。
3. 类继承关系：`core`（`core.php`：视图、404、`RandInt`）→ `controller`（`controller.php`：公共辅助方法）→ `clr_*` 控制器。
4. `controller::__construct()` 会设置 `$this->data = new stdClass()` 和 `$this->config`，并且**每个请求都会通过 `$this->db = inClass('postgresql')` 建立 PostgreSQL 连接**，同时回填 `$this->db->owner = $this`（翻页越界时 DB 层借它调 `not404()`）。子类必须调用 `parent::__construct()`。

## 命名约定（由加载器强制要求，不只是风格）

- 控制器：`controller/clr_<名称>.php`，内容为 `class clr_<名称> extends controller`。
- 公用类：`class/cls_<名称>.php`，内容为 `class cls_<名称>`；通过 `inClass('<名称>', $params)` 加载（include 后 `new`）。
- 控制器之间互相调用：`inController('<名称>')`。
- 视图：`view/<config 中的 version>/<class>/<method><view_ext>.php`。`$this->view()` 不传参数时使用当前路由；`$this->view('path/file')` 传入相对于版本目录的路径（不带 `.php`）。视图是在控制器内部 `include` 的，所以可以直接读取 `$this->data`。找不到视图时以 404 状态码回退到 `view/<version>/404.html`。
- 版本控制：修改 `config.php` 中的 `version`，并新建 `view/<新版本>/` 目录，即可切换到一套新视图。

## 全局辅助函数（定义在 `index.php`）

- `get($name)` / `post($name)` 读取 `$_GET` / `$_POST`；不传参数时以对象形式返回整个数组（`get()` 会去掉 `class`/`method`）。传入第二个参数则为设置值。
- `json()` 解析请求体中的原始 JSON 数据。

## 控制器辅助方法（`controller.php`）

`json()` / `echo_json()` 输出 `{"result":"success","msg":...,"data":...}`（`echo_json` 会设置 JSON Content-Type）；`bejson()` 返回 JSONP 风格的 `(...)`；`page()` 根据 `$GLOBALS['total']` / `$GLOBALS['limit']` 生成分页 `<li>` HTML；另有 `location()`、`not404()`（在 `core` 中）。

- `token()`/`deToken()`/`tokenPath()` 只是可逆编码（字母表在源码里），不能用于防伪造；登录态 cookie 用 `signUid()`/`verifyUid()`（HMAC，依赖 `config->authSecret`，为空时 `signUid` 直接退出、`verifyUid` 返回 null）。
- `getIp()` 只有在 `REMOTE_ADDR` 属于 `config->trusted_proxies` 时才采信 `X-Forwarded-For`。
- `asset($path)`：`config->https->cdn` + 路径 + `?v=filemtime`（本地文件位于 `external/static/`）。
- `siteLink($url)`：按 `config->siteRoots` 白名单把自家根域换成当前访问的根域（多域名站点）；`config.php` 顶部按 Host 白名单派生 `siteRoot`，不要直接使用 `HTTP_HOST`。
- `RandInt()` 使用 `random_int`，可用于验证码等场景。
- 验证码：`issueMailCode($key,$target)` 签发并记下发送目标，`checkMailCode($key,$target,$code,$consume)` 校验（绑定目标、10 分钟有效、错 5 次作废、默认用后作废）。不要用 `$code == $_SESSION[...]` 直接比较——没发过验证码时两边都是 null。
- `isSiteUrl($url)`：用户传入的跳转地址必须先过它（只允许相对路径和 `config->siteRoots` 白名单域名）。
- `rateLimited($key,$max,$windowSec)`：按 IP 限流，依赖 `cls_redis`（Redis 连不上时 `cls_redis` 会直接 exit）。

## 数据库层（`class/cls_postgresql.php`）

主要的数据库封装类。连接参数读取 `config.php` 中的 `db`（host、port、name、user、password、prefix），没有配置时用类中的默认值（`localhost:5432`，数据库 `btba`）。使用 `pg_pconnect` 复用连接，每次连接后执行一次 `ROLLBACK` 清理残留事务。`user()` 切到 `btba_user`，`master()` 切回主库，`switchDb($db)` 是统一入口（已在目标库则不切），`$currentDb` 记录当前库。所有表名会自动加上 `$tablePre` 前缀（本项目为 `qd_`，默认值为 `bt_`），传入时不要带前缀。

- `select($table, $where, $field)`（结果经 `fetch_object()`）、`select_one(...)`（当 `$field` 为单个字段时直接返回该值，查不到返回 null）、`insert`（通过 `RETURNING id` 设置 `$getInsertId`）、`update`、`delete`、`select_join`（结果经 `fetch_row()`）、`select_count`（别名 `selectCount`）。
- `$where` / insert / update 的**数组或对象形式**是安全的：字段名必须匹配 `^[a-zA-Z_][a-zA-Z0-9_]*$`（否则退出），值经 `pg_escape_literal` 转义（int 原样输出）。**字符串形式**的 `$where` 原样拼接，绝不能拼入用户输入。`$table`/`$field` 参数也是原样拼接。
- 分页：在 `select()`/`select_join()` 之前设置 `$this->db->limit = N`；先执行 count 写入 `$GLOBALS['total']`/`$GLOBALS['limit']` 并把 `limit` 重置为 0，再由 `checkPage()` 校验页码，超出实际页数（封顶 `$zpage`）直接 404。`controller::page()` 使用这些全局变量。
- insert/update 数据中的 PHP 数组会被 `pg_array()` 转换为 PG 数组字面量（`{...}`）；`fetch_row()` 会自动解码结果中看起来像 JSON 的字符串。
- 查询失败时只写 `error_log`（不输出给访客）；`$queryString` 保存最后一次执行的 SQL。

`class/` 下的其他封装（MongoDB、MySQLi、Redis、Meilisearch、cURL、PHPMailer、拼音、验证码 `cls_verCode`）都是可选的，只在通过 `inClass()` 加载时使用，连接参数大多硬编码在各自类中（Meilisearch 读取 `config->meilisearch`，应配置 search-only key）。

- `cls_curl` 默认校验 HTTPS 证书（`$verify_ssl = false` 可关闭），且限制只能使用 http/https 协议；cookie jar 存放在系统临时目录，不在网站目录下。
- `cls_verCode::captcha()` 输出图片验证码，`checkCaptcha($input)` 校验（一次性、5 分钟有效）。

## 部署注意

`.htaccess` 会拒绝访问隐藏文件（`.git`、`.idea` 等，`.well-known` 除外）和除 `index.php` 以外的所有 `.php` 文件。使用 nginx 时需要配置等效规则。

## 外卖功能（2026-10-31，表结构见 ../global_admin/sql/batch15_takeout_features.sql）

- 下单 `clr_order::create()`：菜品规格（`qd_dish.options`，`pickSpecs()` 按名字校验并算加价，明细记 `spec`）、今日售罄（`sold_out_date`）和每日限量（`daily_limit`，按商户加 advisory lock 后用 `cls_qindian::soldToday()` 数，不会超卖）、满减（`qd_shop.full_reduce`，`cls_qindian::reduceFor()`）、红包（`qd_user_coupon`，带 `order_id=0` 条件占用）、到店自取（`take_type=2`，`building_id=0`，不收配送费、不要求起送价，`shop.pickup` = 代理后台允许并且商户打开）。实付至少 1 分。满减和红包都由商户承担（结算时商户收入 = 实付 − 抽佣 − 平台配送费收入）。
- 订单取消（未付款、超时、商家接单前）用 `cls_qindian::returnCoupon()` 退回红包；后台取消、退款不退回。
- 申请退款可只退部分菜品：按菜品金额扣掉满减、红包的分摊，不退配送费，记 `refund_items`、`refund_images`；代理后台同意后（部分退款不改订单状态），结算时 `cls_account::split()` 会扣掉已退的钱。
- 红包：`class/cls_coupon.php`（发放规则）、`controller/clr_coupon.php`（领券中心、本店可领、领取、我的、下单可用、新人红包）。
- 评价：`clr_shop::comments`（商家页的评价列表，昵称打码），`qd_comment.user_id`、`images`；投诉 `clr_order::complain` 写 `qd_complaint`，代理后台处理；`clr_order::delete` 只是 `user_deleted=1`。
- 照片：`clr_user::image?type=comment|refund|complaint`，`class/cls_photo.php` 缩到 1280px 存在共用图片目录，提交时 `cls_photo::filter()` 只认本站地址。
- 微信手机号：`clr_user::phone`，`class/cls_wechat.php`（access_token 和 getuserphonenumber，cls_notice 也用它）。
- 预约、配送时段与自取时段（2026-11-19）：早上 `cls_qindian::BOOK_FROM`（06:00）前休息中的商家不能下单（`closedText`/`closedLabel` 给小程序显示）；预约时间最早是营业开始后 `BOOK_AFTER_OPEN`（30）分钟（`inBookingPeriods()`）。外卖每天的配送时段是代理后台「系统设置 → 订单相关设置」的 `delivery_start`/`delivery_end`（`qd_setting` key=order，默认 07:30/19:40，`deliveryWindow()`）：开始前外卖不能立即送出、送达时间不能早于它（`deliveryFrom`、`deliveryLater`）。商户后台或代理后台编辑商户里设自取开关 `qd_shop.pickup_period_on` 和自取时段 `qd_shop.pickup_periods`（开关关着时不生效；`global_admin/sql/batch40_early_pickup.sql`，只能在配送时段以外，如 06:00-07:30、19:40-22:00）：在时段里、营业开关打开、打印机在线时只能自取（`pickupOnly`、`pickupOnlyText`，取餐时间最晚到 `pickupUntil`，`isOpen` 为 true），卡片营业时间显示「自取 06:00-07:30」；其他时候 `businessHours` 显示配送的时间（开始时间不早于开始配送时间）。

## 平台直签商户（2026-11-21）
- `qd_shop.direct=1` 的商户不属于代理、只做扫桌码堂食：按学校列商户（首页、搜索、促销、领券、你常吃的、学校推荐）都加 `cls_qindian::NOT_DIRECT`；商家输出带 `direct`（`pickup` 恒为 false）；`clr_order::create()` 拒绝直签商户的非堂食单；`dineinTable()` 对直签商户不看代理的 `dinein_on`，只看 `qd_store.is_dinein`。
