# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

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

主要的数据库封装类。连接参数硬编码在类中（`localhost:5432`，数据库 `btba`），使用 `pg_pconnect` 复用连接，每次连接后执行一次 `ROLLBACK` 清理残留事务。`user()` 切到 `btba_user`，`master()` 切回主库，`switchDb($db)` 是统一入口（已在目标库则不切），`$currentDb` 记录当前库。所有表名会自动加上 `$tablePre = 'bt_'` 前缀——传入时不要带前缀。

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

## 商户后台约定（2026-10-25 起）

本项目是亲点外卖的**商户后台**（https://shop.qindian.link，服务器 `/www/qindian/shop_admin`，Apache 端口 9102，nginx 反代并转发访客 IP），面向手机浏览器。与代理后台（`../global_admin`）、顾客端接口（`../api`）共用 PostgreSQL `qindian` 库，表前缀 `qd_`；表结构变更的 SQL 放在 `../global_admin/sql/`。

- 登录账号是 `qd_shop_user`（手机号 + 密码），由代理后台「商户 → 商户后台账号」开通；一家店可有多个账号。登录态用 PHP session（cookie `SADMIN`），会话里存账号 id 和密码指纹（`pwdMark()`），每次请求由 `controller::user()` 回库核对，账号停用、店铺进回收站、密码被改都会立即失效。登录失败按 IP 和手机号分别限流（临时目录计数文件）。
- 每个控制器在构造函数里调 `$this->user()`，所有查询和修改都要带 `shop_id = $this->user()->shop->id` 条件，只能操作自己店铺的数据。
- 自取开关和自取时段（2026-11-19，`qd_shop.pickup_period_on`、`pickup_periods`，batch40，代理后台编辑商户也能改，规则相同）：店铺资料里打开自取开关、填「06:00-07:30, 19:40-22:00」，只能在外卖配送时段（`clr_shop::deliveryWindow()`，代理后台系统设置，默认 07:30-19:40）以外，这些时段里小程序只能下自取单。
- 营业结束时间上限（2026-11-19，`global_admin/sql/batch39_close_limit.sql` 的 `qd_shop.close_limit`）：代理后台设的结束时间同时写 `close_limit`，商户只能改得更早（`clr_shop::save()` 校验，凌晨 5 点前算第二天）。
- 商户能改：店名、logo、标签、门店描述、店铺公告(及是否显示)、营业时间/营业状态、电话、地址、资质（营业执照名/图、餐饮许可证及到期日、健康证及到期日）、分类和菜品（含打折促销价 `promo_price`，留空不促销、必须低于原价；不含免配送费和首页推荐 `is_recommend`，这两个只有代理后台能设置）。学校、食堂楼层、配送费、起送价、预计送达时间、上下架、免配送费由平台在代理后台设置，这里只显示。
- 金额单位**分**，页面用 `$this->yuan()` 显示、`self::cents()` 存库。
- 图片上传 `/upload/image?dir=dish|shop` 和代理后台存同一个目录（`config->upload->dir` 指向 `../global_admin/external/static/uploads/`，地址用 super.qindian.link），保存菜品/logo 时用 `cls_thumb` 生成小程序缩略图（`qd_dish.thumb`、`qd_shop.logo_thumb`）。
- 页面用 `$this->page_view('标题')`（`common/header` 顶栏 + `common/footer` 底部导航），控制器设 `$this->data->tab` 高亮底部导航、`$this->data->back` 显示返回。视图是在 `core::view()` 里 include 的，视图里调用控制器方法用 `$this->`，不要用 `self::`。
- 前端交互 `external/static/js/shop.js` 与代理后台 `admin.js` 相同：`data-ajax`、`data-post`、`data-toggle`、`data-upload`、`data-preview`；样式 `external/static/css/shop.css`（手机优先）。
- 打印机（`clr_printer`，`qd_printer.store_id` = 店铺 id）：商户可增删改、启停本店打印机；机器号(sn)全库唯一，防止绑走别家的打印机；密钥编辑时留空不改。自动打印由顾客端 api 负责（`../api` 的 `cls_printer`，只支持芯烨云 brand=xinye），芯烨云打印机保存时由 `clr_printer::bind()` 自动添加到平台的芯烨开发者账号（`cls_xpyun`，与 api 同一账号；UserKEY 在服务器的 `config.local.php`，不进 git），再查一次状态，结果用一次性提示 `$_SESSION['flash']` 显示在列表页顶部（`page_view()` 取出、`common/header` 显示）。
- 订单（`clr_order`）：只显示本店已付款（`paid_at is not null`）的订单，页签 待接单/进行中/退款申请/已完成/已取消/全部，待接单页 30 秒自动刷新。商户可接单（1→2）、拒单（1→9，全额退款）；所有状态更新都带当前状态条件（小票打出来 api 会自动接单，两边同时发生不冲突），并写 `qd_order_log`（操作人「商户 xxx」）。拒单时先改订单为「退款申请中」并作废未打印的小票，再用 `cls_wxpay::refund()` 原路退款（退款单号「订单号R」，与 api 自动拒单退款同号，微信只退一次），微信受理后改为已退款；没受理的留给平台在代理后台退款单处理。微信支付配置与 api 相同，APIv3 密钥在服务器 `config.local.php`。顾客手机号中间打码显示。顾客付款 1 分钟后申请的退款由商户处理：「退款申请」页签，订单详情里同意（`refund_agree`，原路退款，已分账的从本店余额扣回）或拒绝（`refund_reject`，原因存 `qd_order.refund_reply`，顾客端显示，订单照常进行）；顾客申请时店里的打印机会打一张提醒小票，二维码是这单的详情页，没登录时登录后回到这个页面（`$_SESSION['login_back']`）。
- 打印小票（2026-11-28，缺纸、小票弄丢时补打）：订单列表和详情的「打印小票」（`clr_order::reprint()`）调 api 的 `cls_printer::reprint()`（`config->api_dir`），和自动打印同一套骑手联版式，顶部印「补打 时间」；只打一张，不记 `qd_print_job`、不自动接单，写订单日志；芯烨云缓存 10 分钟，缺纸、离线时装好纸、上线就打出来。店里多台打印机时列表跳详情页选打印机。按钮用 `data-stay`（成功后不刷新，只显示提示）。

## 外卖功能（2026-10-31）

- 菜品：规格/口味编辑器（`external/static/js/dish-options.js`，与代理后台同一份）、每日限量、列表「今日售罄」开关。
- 店铺资料：满减（本店出钱，「20-3, 40-8」）；代理后台允许后可以打开「到店自取」（`pickup_on`）。
- 本店红包（`clr_coupon`，首页入口）：建新人红包、领券中心红包，开启/停止；后台发放的只能看和停用。
- 订单：显示规格、满减/红包；到店自取的单显示取餐号，已接单后点「顾客已取餐」（`clr_order::picked_up`）用代理后台的 `cls_account::settleOrder()` 完成并分账（`config->admin_dir`）。

## 记住账号与推送凭证（2026-11-18，同配送端）
- 登录页「记住账号」：30 天 cookie `SADMIN_R`，会话没了时 `controller::user()`/登录页用 `restoreRemember()` 恢复；退出登录清掉；手机号记在 localStorage `shop_phone`。
- 「我的 → 修改密码」改完：本机换新指纹和记住账号 cookie，其他设备的登录、记住账号、商户 App 提醒都失效。
- 商户 App 推送凭证 `u账号id.过期.签名`（`signPush()`，签名带密码指纹），配送端 `tools/ws_server.php` 按账号状态和密码核对；密钥 `pushSecret()` 读配送端 config。
- 登录页在商户 App 里显示 App 版本号（`QindianApp.version()`）。
- 已出餐（2026-11-18，`global_admin/sql/batch37_meal_ready.sql` 的 `qd_order.meal_ready_at`）：已接单、配送员没取餐的外卖单，订单列表/详情有「已出餐」按钮（`clr_order::ready()`，每单一次）；已派配送员的 `pg_notify('qd_order_event', {"type":"ready"...})`，配送端 ws_server 只推给这单的配送员（App 1.0.11 语音），配送端待取餐/待抢单卡片标「已出餐 时:分」。
- 营业统计、账户明细（2026-11-18）：「我的 → 营业统计」（`clr_account::stat()`，按付款时间：订单数、营业额＝实付-配送费-已退款、已到账＝已分账订单的 store_income、退款、每日明细）和「我的 → 账户明细」（`clr_account::log()`，`qd_account_log` 本店余额变动），时间选今天/昨天/近7天/本月/上月/自定义（`view/1.0/common/range.php`）。

## 堂食扫码点餐（2026-11-20）
- 桌台与桌码（`clr_table`，`global_admin/sql/batch42_shop_table.sql` 的 `qd_shop_table`，首页入口）：增删改、启停、批量添加（前缀+编号）；每张桌一个小程序码（`cls_wechat::wxaCode()`，scene `t=桌台id`，页面 `config->wechat->table_page`，缓存在临时目录），`/table/codes` 是 A4 一页 6 张的打印页，`?type=link` 改打普通二维码（2026-11-21，内容 `config->wechat->table_link` + 桌台 id，即 `https://qindian.link/t?id=`，页面上用 cdnjs 的 qrcodejs 画；要小程序后台配「扫普通链接二维码打开小程序」规则才能直接跳进 `pages/dinein/index`，没配好时落到官网 `clr_t` 提示页）。小程序 secret 在 `config.local.php`（`$config->wechat->secret`，与 api 相同）。
- 两层开关：平台总后台按代理开通（`qd_agent.dinein_on`，`platform/sql/batch4_agent_dinein.sql`），没开通的代理下的商户首页没有入口、`/table` 直接 404（`controller::dineinAgent()`）；代理开通后再由代理后台给商户开「堂食店」（`qd_store.is_dinein`），没开时桌台页顶部提示。顾客端 api 做堂食下单时两个都要校验。
- 堂食单 `qd_order.type='dinein'`、`table_no`=桌号（由 api 下单时写入）：订单列表/详情显示「堂食 桌号」，没有配送和已出餐；接单后「已上餐」（`clr_order::served()`）用 `cls_account::settleOrder()` 完成分账（堂食不抽佣：`splitDinein()` 把实付减已退款全部记为 `store_income`）。api 的 `cls_printer::ticket()` 堂食单印「堂食 桌号」、不印配送费和地址。
- 平台直签商户（`qd_shop.direct=1`，2026-11-21）：不属于代理，`dineinAgent()` 直接放行「桌台与桌码」；退款、提现由平台总后台「直签商户」处理。
- 通用菜品库（2026-11-21，`global_admin/sql/batch43`、`batch44`）：两级分类树 `qd_dish_lib_category`（业态 → 品类）+ `qd_dish_library`（766 道，参考价区间 `price_min/price_max`、带入价 `price`、规格、`tags`、`aliases`、`image`），平台在总后台「菜品库」维护。商户后台「菜品 → 从菜品库添加」（`clr_dish::library()`）按业态、品类、标签筛选，搜索匹配别名（全部一次输出，前端筛选）；点「选用」进添加菜品页带入（`edit?lib=`，分类按品类名对上本店的）；勾选几道「加入本店」（`library_add`，ids[]，按品类名找或建本店分类，跳过同名，默认下架，有图连缩略图一起带入）。数据库层会把 `[...]` 解码成对象数组、`{...}` 拆成数组。数据是按常见价位整理的，没有抓美团、饿了么、大众点评（平台禁止抓取，图片有版权）。
