# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 概述

Thisphp 是一个极简、无第三方依赖的 PHP MVC/API 框架（面向 PHP 8.5 和 Apache httpd；不再支持 PHP 5.6）。项目没有 Composer、构建步骤、lint 配置或测试套件。README 和代码注释均为中文。

唯一可用的检查是语法检查：

```sh
php -l path/to/file.php
# 全量检查
find . -name '*.php' -not -path './.idea/*' -exec php -l {} \;
```

框架直接部署到 Apache（或 nginx）站点根目录即可运行；路由依赖 `.htaccess` 伪静态规则，所以单独使用 `php -S` 无法正确路由。在没有伪静态的情况下，可以直接访问 `index.php?class=<名称>&method=<名称>`。

## 请求流程

1. `.htaccess` 将 `/` 重写为 `class=index&method=index`，`/foo` 重写为 `class=foo&method=index`，`/foo/bar` 重写为 `class=foo&method=bar`（两段式规则里 class 段匹配 `[a-z_]{1,20}`、method 段匹配 `[a-zA-Z0-9_]{2,20}`；单段规则用的是更宽的 `[\w_]{1,20}`）。文件末尾“框架伪静态规则 不准更改”下的 `RewriteCond` 按原作者要求不要改动。
2. `index.php` 将 `config.php` 加载到 `$GLOBALS['config']`（是一个对象，通过 `$GLOBALS['config']->version`、`$this->config->...` 访问），用正则白名单（class `^[a-z_]{1,20}$`，method `^[a-zA-Z0-9_]{1,20}$`，不符合时在加载控制器前直接输出纯文本 404）校验 `class`/`method` 后存入 `$GLOBALS['route']`，定位 `controller/clr_<class>.php`（不存在则跳转到 `/`），实例化 `clr_<class>` 并调用 `<method>()`。
   - 只能路由到控制器**自身声明的** public 非静态方法；`__*` 魔术方法和继承来的 `view`/`page`/`not404` 都不可通过 URL 调用，不满足时走 `not404()`（真正的 404 状态码）。
   - `?page=` 在入口统一校验：只接受正整数，空值视为未传，其他一律 404。
   - 视图路径必须用 `$GLOBALS['route']`，不要用 `$_REQUEST['class']`（POST/COOKIE 可覆盖，会造成任意文件包含）。
3. 类继承关系：`core`（`core.php`：视图、404、`RandInt`）→ `controller`（`controller.php`：公共辅助方法）→ `clr_*` 控制器。
4. `controller::__construct()` 会设置 `$this->data = new stdClass()` 和 `$this->config`，并且**每个请求都会通过 `$this->db = inClass('postgresql')` 建立 PostgreSQL 连接**，同时回填 `$this->db->owner = $this`（翻页越界时 DB 层借它调 `not404()`）。子类必须调用 `parent::__construct()`。

## 命名约定（由加载器强制要求，不只是风格）

- 控制器：`controller/clr_<名称>.php`，内容为 `class clr_<名称> extends controller`。
- 公用类：`class/cls_<名称>.php`，内容为 `class cls_<名称>`；通过 `inClass('<名称>', $params)` 加载（include 后 `new`）。
- 控制器之间互相调用：`inController('<名称>')`。
- 视图：`view/<config 中的 version>/<class>/<method><view_ext>.php`。`$this->view()` 不传参数时使用当前路由；`$this->view('path/file')` 传入相对于版本目录的路径（不带 `.php`，此时也不会追加 `view_ext`）。视图是在控制器内部 `include` 的，所以可以直接读取 `$this->data`。找不到视图时以 404 状态码回退到 `view/<version>/<config->page404>`（默认 `404.html`）。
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
- 图片上传：`POST /upload/image?dir=dish|shop|common`（`clr_upload`，需登录+CSRF，按文件内容只收 jpg/png/webp/gif，存到 `config->upload->dir/<dir>/<年月>/`，返回完整 URL）。页面上用 `<button type="button" data-upload="dish" data-target="输入框id">`，`admin.js` 会把 1.8MB 以上的图先在浏览器压缩。线上 uploads 目录需属 `daemon`。
- `rateLimited($key,$max,$windowSec)`：按 IP 限流，依赖 `cls_redis`（Redis 连不上时 `cls_redis` 会直接 exit）。

## 数据库层（`class/cls_postgresql.php`）

主要的数据库封装类。连接参数硬编码在类中（`localhost:5432`，数据库 `qindian`，与顾客端 api 共用；后台和顾客端的表都是 `qd_` 前缀；后台独有的表与顾客端同名会冲突，新建表前先确认 `qd_` 下没有同名表），使用 `pg_pconnect` 复用连接，每次连接后执行一次 `ROLLBACK` 清理残留事务。`user()` 切到 `btba_user`，`master()` 切回主库，`switchDb($db)` 是统一入口（已在目标库则不切），`$currentDb` 记录当前库。所有表名会自动加上 `$tablePre = 'qd_'` 前缀——传入时不要带前缀。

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

## 代理后台约定（2026-10-22 起）

本项目是按功能重写的外卖/配送代理后台，对照的原系统功能清单分批实现（第一批：登录与权限、商户、配送员；第二批：订单、售后评价、代理财务、数据统计，建表见 `sql/batch2.sql`；第三批：设置、小程序管理，建表见 `sql/batch3.sql`；第四批：应用插件，建表见 `sql/batch4.sql`；第五批：剩余应用插件，建表见 `sql/batch5.sql`）。

- 建表 SQL 在 `sql/`（`psql -h localhost -U daemon -d btba -f sql/batch1.sql`），超级管理员用 `php tools/create_admin.php <账号>` 创建；`.htaccess` 禁止外网访问 `sql/`、`tools/`。
- 登录态用 PHP session（cookie 名 `GADMIN`），不用 `signUid()`。后台控制器在每个方法开头调 `$this->need('<权限key>')`，权限 key 和菜单都定义在 `class/cls_menu.php`；角色的 `perms`（text[]）存这些 key，`is_super=1` 不受限。
- 页面用 `$this->page_view('标题'[, '视图路径'])` 渲染（自动套 `common/header`、`common/footer`），并设置 `$this->data->active` 高亮菜单。视图里输出变量一律用 `h()` 转义。
- 改数据的方法开头调 `$this->mustPost()`（校验 POST + CSRF），取参数用 `$this->str()`/`int()`/`money()`，出错用 `$this->fail()`（返回 `result:fail`），成功用 `echo_json()`。前端 `external/static/js/admin.js` 约定：`<form data-ajax>`、`data-post`、`data-toggle`。
- 列表用 `$this->db->select_page($from,$where,$field,$order)`；拼 `$where` 时用户输入必须经过 `$this->db->quote()`/`like()`；GET 筛选参数用 `$this->filters([...])` 取。
- 余额只能通过 `cls_account`（事务 + 行锁，同时写 `qd_account_log`）修改；提现申请在申请时已扣余额，驳回时退回。
- 删除商户/配送员是软删除（`deleted_at`），回收站里有余额或账户记录的不能彻底删除。
- 订单状态：1待接单 2已确认 3待配送(已指派即待取货) 4配送中 5已完成 6已取消；状态变更一律用带当前状态条件的 update（见 `clr_order::changeStatus()`），字典在 `class/cls_order.php`。
- 订单完成时由 `cls_account::settleOrder()` 在一个事务里给商户、代理(`qd_agent` id=1)、配送员入账，`is_settled` 防重复；代理到账 = `agent_fee + agent_delivery_income - agent_subsidy - platform_fee - deliveryer_fee`。已分账订单退款由商户或平台承担（`cls_account::refundSettled()`）。取消订单、同意退款都会用 `cls_wxpay::refund()` 微信原路退款（退款单号「订单号R」，与 api、商户后台同号，微信只退一次）：取消时先记为退款申请中、微信受理后改为已退款；同意退款先退钱再改状态，已分账的扣款和退款在同一事务里，微信没受理就回滚；非微信支付的订单只改状态、提示线下退款。微信支付配置同 api，APIv3 密钥在服务器的 `config.local.php`（`config.php` 末尾加载，不进 git）。
- 完整 SQL 用 `$this->db->rows($sql)`（失败返回 `[]`），不要直接把 `query()` 的结果传给 `fetch_object()`。
- 设置类页面全部由 `class/cls_setting.php` 声明字段（`pages()` 普通设置页，`batch()` 商户/配送员批量设置分组），控制器用 `renderSetting()`/`saveSetting()`，视图用 `$this->field()` 渲染；新增设置项只改 `cls_setting`。设置值存 `qd_setting`（每页一行 JSON），读取必须用 `cls_setting::get()`。
- 批量设置里带 `col` 的字段写商户/配送员表的列，其余合并进 `settings`（jsonb）。新增门店会套用"商户默认配置"（`cls_setting::applyStoreDefault()`）。
- 控制器私有方法不要和 `core`/`controller` 里的公开方法同名（如 `page()`、`view()`），PHP 会因访问级别冲突直接 Fatal，`php -l` 查不出来。
- 应用插件在 `class/cls_plugin.php` 声明：列表类插件(`resources()`)由 `clr_plugin` 通用增删改查（`/plugin/items?r=资源`），设置类插件(`settings()`)复用 `cls_setting` 页面（`/plugin/setting?p=页面`），"应用"菜单由 `cls_plugin::menu()` 生成；新增列表类插件 = 加声明 + 建表（列名与字段 key 一致，带 `created_at`/`updated_at`）。
- 设置字段类型 `secret` 不回显、留空提交沿用旧值（`saveSetting()` 会把旧值传给 `clean()`）；`ref` 字段在 `clr_plugin` 里校验关联记录存在。
- 跑腿订单复用 `qd_order`（`type='errand'`），订单类型对应的权限见 `cls_order::$typePerm`。商品库存只能经 `clr_inventory::change()`（事务 + 行锁 + `qd_stock_log`）修改。
- 菜单项可带 `perm`：同一权限下的另一个入口（如「概述 → 报表」= `/index/today`，用 `dashboard` 权限），侧栏按 `perm` 判断显示，角色授权里不单独列出。
- 导出 Excel 用 `inClass('xlsx')->download($文件名,$工作表名,$rows,$opt)`（`class/cls_xlsx.php`，只依赖 ZipArchive，数字写成数字单元格、字符串内联不会被当公式），例：`clr_index::todayExport()` 导出各商户收入。
- 后台配色集中在 `external/static/css/admin.css` 顶部的 `:root` 变量（当前为粉色主题）。
- 列表类插件的 `ref` 字段可用 `ref_label`（显示列）、`ref_top`（只能选一级）；资源声明 `tree` 表示两级结构，有下级不能删。"应用"菜单项带 `group`，侧栏按组显示小标题。
- 站点名称在 `config.php` 的 `info->sitename`（当前"亲点外卖系统代理后台"），登录页、浏览器标题、左上角都读它。
- 定时任务 `tools/cron_auto_finish.php`：按"订单相关设置"的自动完成分钟数完成订单并分账（走 `settleOrder()`），需在服务器 crontab 里每 5 分钟执行一次，带文件锁防重叠。

## 与顾客端共用的数据（2026-10-23 起）

- 商户以顾客端的 `qd_shop` 为准（店名、学校、食堂、营业时间、配送费、起送价、上下架，金额单位**分**）；`qd_store` 是后台扩展表，`id` 与 `qd_shop.id` 相同，存审核、资质、余额、提现、分账、回收站等。商户查询统一用 `clr_merchant::FROM`（`qd_shop s left join qd_store x ...`），没有扩展记录的店铺由 `syncExt()` 补上。
- 订单直接用顾客端的 `qd_order` / `qd_order_item`（金额单位**分**，页面用 `cls_order::yuan()` 换算，表单用 `cls_order::cents()` 存）。状态编号与顾客端一致：0待支付 1待接单 2已接单（已指派配送员显示"待取货"）3配送中 4已完成 9已取消；是否支付看 `paid_at`。后台需要的列（配送员、退款、分账金额、各节点时间、订单类型等）由 `sql/batch7_shop_order.sql` 加在 `qd_order` 上。
- 菜品 `qd_dish.free_delivery`（1 免配送费，`sql/batch9_free_delivery.sql`）：顾客端 api 下单时购物车**全部**是免配送费菜品才不收配送费（`api/controller/clr_order.php`），菜单接口返回 `freeDelivery`。
- 商户后台（`../shop_admin`，https://shop.qindian.link）的登录账号表 `qd_shop_user`（`sql/batch10_shop_user.sql`），在本后台「商户 → 商户后台账号」（`clr_merchant::user*`，权限 `merchant/user`）开通、重置密码、停用。
- `sql/batch13_shop_profile.sql`：`qd_shop` 加门店描述 `description`、公告 `notice`/`notice_on`、预计送达分钟 `delivery_minutes`（顾客端要显示需改 api），`qd_store` 加坐标 `lng`/`lat`，`qd_comment` 加晒图 `images`（text[]）。2026-10-26 从原站导入了这些字段、营业时间、门店电话、345 条评价（`order_id`=0，评分按审核通过的评价重算）、30 条提现和 1263 条账户明细（备注带「【原站】」，只作历史记录，没有改余额）。
- 余额（`qd_store.balance` 等）单位是元；订单分账入账时把分换算成元（`cls_account::settleOrder()`）。
- 缩略图：顾客端小程序的菜品图、商户 logo 用 `qd_dish.thumb`、`qd_shop.logo_thumb`（`sql/batch8_thumb.sql`）。`class/cls_thumb.php` 生成 240x240 居中裁剪的 JPEG，原图名加 `_s`；`forUrl()` 只处理本站上传目录里的图片，外链或超过 5000 万像素的图返回空字符串，顾客端退回用原图。上传 dish/shop 图片时预先生成，`clr_dish`/`clr_merchant` 保存时写入字段；已有图片用 `sudo -u daemon php tools/make_thumbs.php` 补齐（只处理缩略图为空的记录，可重复执行）。以后新增写菜品图或 logo 的地方，也要同时写缩略图字段。
- 改线上库前先备份到服务器 `/root/db_backup/`，SQL 以 `SET ROLE daemon` 在单个事务里执行（见各 `sql/batch*.sql` 文件头）。

## 外卖功能（2026-10-31，sql/batch15_takeout_features.sql）

- 菜品管理：规格/口味编辑器（`external/static/js/dish-options.js`，商户后台有一份相同的，存 `qd_dish.options`，加价单位分）、每日限量、列表「今日售罄」开关（`sold_out_date`=今天，过了今天自动恢复）。
- 商户编辑：满减（文字「20-3, 40-8」，`clr_merchant::fullReduce()` 转成 `qd_shop.full_reduce`）、「允许到店自取」（`pickup_allowed`，商户在商户后台自己打开 `pickup_on`）。
- 营销 → 本店红包（`clr_coupon`，权限 `marketing/coupon`）：给某家店建红包（商户出钱），按手机号发给用户（从收货地址和订单的手机号找用户）、领取记录；发放规则与 api 的 cls_coupon 一致。
- 售后 → 顾客投诉（`clr_complaint`，权限 `service/complaint`）：填处理结果即已处理，顾客在订单详情能看到。
- 订单：明细显示规格，金额显示满减/红包，到店自取单显示取餐号；调度中心和指派都排除 `take_type=2`；退款单显示部分退款的菜品和凭证图片。`cls_account::split()` 会扣掉完成前已部分退款的金额。
- 数据 → 经营指标（2026-11-16，`clr_stat::kpi()`，`/stat/kpi`，权限 `stat/kpi`，默认近 7 天，可按学校筛）：日均单量、GMV、客单价、复购率、骑手人效（单/小时）、准时率、退款率，外加每日明细和骑手明细。按付款时间统计；口径写在方法注释和页面底部。骑手没有排班记录，人效的分母是每人各单「接单→送达」时间段的并集。准时承诺时间：预约单是 `delivery_at`，立即送出的是付款时间 + 商家 `delivery_minutes`（默认 30）。
- 顾客 → 顾客统计（2026-11-16，`clr_stat::customer()`，`/stat/customer`，权限 `customer/stat`，顶部导航单独一组「顾客」，默认近 7 天，可按学校筛）：顾客总数、新注册、下单顾客（新/老）、复购率、人均消费、访问→下单转化，下单次数分布、每日明细、消费排行前 50。新顾客＝第一次有效下单（不分学校）；新注册按 `qd_user.created_at`，不受学校筛选；访问人数来自 `qd_visit`（2026-11-14 起）。
- 退款申请超时自动退款（2026-11-16）：顾客申请退款后商家超过「订单相关设置 → refund_auto_agree」分钟（默认 10，0 关闭）没同意也没拒绝的，`tools/cron_auto_finish.php`（服务器每分钟跑）调 `cls_account::autoRefund()` 按申请金额自动同意并微信原路退款（未分账的锁行后退款改状态，整单退同时取消；已分账的走 `refundSettled()` 由商户承担）。只处理 `refund_reason` 以「顾客申请：」开头的微信支付订单；申请时间取 `qd_order_log` 里「顾客申请退款」日志（`cls_account::REFUND_APPLY_AT`）。商户后台首页、订单列表、订单详情显示倒计时，商户 App 1.0.2 的退款语音和通知也提示 10 分钟。
- 餐盒费「几份内只收一份」（2026-11-16，`sql/batch33_box_free_count.sql`，`qd_shop.box_free_count`=N，0/1 不启用）：一单收餐盒费的菜按份数数，前 N 份合起来只收一份（最便宜的 N 份为一组，按组里最贵的收一次），超出的每份照收。计算在 api `clr_order::create()` 和小程序 `utils/util.js` 的 `boxFeeOf()`，两边要一致；总后台商户编辑、商户后台店铺设置都能改。api 查商家会读这个列，上线要先跑 SQL 再传 api。一单多餐费的叠加配送费跟着餐盒费走（2026-11-16 起不再按起始叠加费的单价数）：收了几份餐盒费（`cls_qindian::boxCharges()` / 小程序 `boxChargesOf()` 的份数，合并的算一份、0 元餐盒费不算），第 2 份起每份加叠加费；没有餐盒费不叠加。
- 套餐内容（2026-11-16，`sql/batch34_dish_combo.sql`、`batch35_combo_items.sql`）：`qd_dish.combo` 存 JSON 文本 `[{"name":"可乐","count":1}]`（空串=不是套餐），总后台/商户后台菜品编辑用 `dish-combo.js`（两边各一份相同的）一行一样「名称+数量」；下单时快照到 `qd_order_item.combo`；读写一律经 `cls_order::comboItems()/comboJson()/comboText()`（api 是 `cls_qindian::comboItems()`），也认最早的逗号写法。小票（api `cls_printer::ticket()`）在菜名下面一样一行竖着印「· 名称 x数量」（数量 × 套餐份数），商户后台订单列表/详情、总后台订单详情显示，订单接口 items 返回 `combo` 数组。

## 多代理数据隔离（2026-11-17，平台总后台 ../platform 管代理）

- 本后台现在是「代理后台」：每个账号属于一个代理（`qd_admin.agent_id`），代理被平台停用（`qd_agent.status=0`）后它的账号不能登录（`controller::admin()`、`clr_login`）。
- 归属：学校 `qd_school.agent_id`（平台总后台「学校归属」里分配）；商户跟学校（`qd_shop.school_id`），订单跟学校（`qd_order.school_id`，没有学校的跑腿单归 1 号代理），评价/投诉/红包/菜品/打印机/库存跟商户；配送员、配送组、角色、商圈直接带 `agent_id`（`platform/sql/batch2_isolation.sql`）。
- **写新查询必须加范围**：列表拼 `$this->schoolIds()` / `shopIds()` / `orderScope('o')` / `agentWhere('别名')`；按 id 改或看单条前先 `ownShop()/ownOrder()/ownDeliveryer()/ownSchool()/ownCash()`，不是自己的用 `mustOwn()` 当不存在处理（不能只靠列表里看不到）。新建带 `agent_id` 的记录要写 `agent_id=$this->agentId()`。
- 1 号代理（`isMain()`）是平台自营的，全平台共用的页面只对它开放：设置、小程序管理、监控大屏、按门店配置以外的应用插件（`controller::agentAllows()`、`AGENT_PLUGINS`）；`can()` 已经套了这层，角色授权页也只列开放的权限。
- 分账：代理收入记到订单所在学校的代理（`cls_account::agentOfOrder()`），已分账订单「平台承担」的退款也扣那个代理。代理提现：1 号代理的超级管理员能在这里处理自己的；其它代理的在平台总后台「代理 → 代理提现」审核。
- 配送端（../delivery）：配送员只看得到、只抢得到自己代理学校的订单（`clr_order::scope()`），自动接单只分给同一代理的配送员，WebSocket 的「新单可抢」只推给同一代理的配送员。
- 2026-11-17：「小程序管理」（启动页 1/2、客服设置）和监控大屏迁到平台总后台（`../platform`），本后台已删除 `clr_wxapp`、`clr_monitor`。设置字段声明仍在本项目 `cls_setting::pages()`，平台总后台直接 require 它。
- 平台骑手：`qd_deliveryer.agent_id=0` 的是平台总后台加的骑手，不属于任何代理，本后台看不到（`agentWhere()` 自然排除），配送范围按住址距离（见 `platform/CLAUDE.md`）。
- 2026-11-18 清空旧数据（`sql/batch38_clear_old_data.sql`）：删了 11 月前从原站导入的 345 条评价，商户评分按剩下的评价重算（没有评价的 5.0）。月售改为按真实订单统计：`tools/calc_monthly_sales.php`（daemon crontab 每小时第 5 分钟）——商户 = 近 30 天已完成订单数，菜品 = 近 30 天已完成订单里卖出的份数，只算 2026-11-01 之后的订单。以后不要再手工改 `monthly_sales`，会被下次统计覆盖。

## 堂食（2026-11-20）
- 商户「堂食店」开关（`qd_store.is_dinein`）只有平台总后台给本代理开通了扫码点餐（`qd_agent.dinein_on`，`controller::dineinOn()`）才显示和可改；没开通时 `clr_merchant` 构造函数把它从 `extSwitches` 去掉。
- 堂食单结算不抽佣：`cls_account::splitDinein()`，实付减已退款全部归商户。
- 平台直签商户（`qd_shop.direct=1`，2026-11-21，`../platform/sql/batch5_direct_shop.sql`）不属于任何代理：`shopIds()`、`ownShop()` 排除它们，`orderScope()` 排除它们的订单；控制器里筛商户一律用 `s.id in shopIds()`，不要再写 `s.school_id in schoolIds()`（那样会把直签商户带进来）。
- 通用菜品库（`sql/batch43_dish_library.sql` 建表，`sql/batch44_dish_library_tree.sql` 改成分类树 + 标签并换成 766 道菜，2026-11-21）：`qd_dish_lib_category`（parent_id=0 业态，否则品类）、`qd_dish_library`（`category_id` 品类、`price_min/price_max/price` 分、`tags`/`aliases` text[]、`options` 同 `qd_dish.options`、`image`）。旧的 `type`/`category` 文字列已不用。由平台总后台「菜品库」维护，商户后台选用。
