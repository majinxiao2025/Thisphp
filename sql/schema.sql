-- 亲点外卖数据库结构（PostgreSQL）
-- 表名前缀 qd_ 对应 config.php 中的 db->prefix
-- 金额字段单位均为分
-- 导入：psql -d qindian -f sql/schema.sql

-- 学校
create table qd_school (
    id               serial primary key,
    name             varchar(50) not null,
    delivery_minutes smallint    not null default 30 check (delivery_minutes > 0), -- 立即送出的预计送达时长（分钟）
    slot_minutes     smallint    not null default 30 check (slot_minutes > 0), -- 预约送达的时间间隔（分钟）
    sort             int         not null default 0,
    status           smallint    not null default 1, -- 1 启用 0 停用
    created_at       timestamptz not null default now()
);

-- 送餐宿舍楼
create table qd_building (
    id        serial primary key,
    school_id int         not null references qd_school (id),
    name      varchar(50) not null,
    floors    smallint    not null check (floors > 0),
    sort      int         not null default 0,
    status    smallint    not null default 1 -- 1 启用 0 停用
);
create index on qd_building (school_id);

-- 商家
create table qd_shop (
    id            serial primary key,
    school_id     int          not null references qd_school (id),
    name          varchar(50)  not null,
    logo          varchar(255) not null default '',
    logo_thumb    varchar(255) not null default '', -- logo 缩略图，总后台保存时生成，为空时用 logo
    rating        numeric(2, 1) not null default 5.0,
    monthly_sales int          not null default 0,
    avg_price     int          not null default 0, -- 人均价，单位分
    canteen       varchar(50)  not null default '', -- 所在食堂
    floor         varchar(20)  not null default '', -- 所在楼层，如「一楼」
    tags          text[]       not null default '{}',
    open_time     time         not null default '10:00',
    close_time    time         not null default '22:00', -- 小于 open_time 表示营业到次日
    delivery_fee  int          not null default 0 check (delivery_fee >= 0),
    min_order     int          not null default 0 check (min_order >= 0),
    is_open       boolean      not null default true, -- 商户后台的营业开关
    sort          int          not null default 0,
    status        smallint     not null default 1, -- 平台状态：1 正常 0 下架
    created_at    timestamptz  not null default now(),
    description   varchar(200) not null default '', -- 门店描述（总后台 sql/batch13_shop_profile.sql 加）
    notice        varchar(500) not null default '', -- 店铺公告
    notice_on     smallint     not null default 0,  -- 1 顾客端显示公告
    delivery_minutes smallint  not null default 30, -- 预计送达时间(分钟)
    full_reduce   jsonb        not null default '[]', -- 满减 [{"full":2000,"reduce":300}]（分），商户承担
    pickup_allowed smallint    not null default 0,  -- 1 代理后台允许到店自取
    pickup_on     smallint     not null default 0   -- 1 商户打开了到店自取（还要 pickup_allowed=1 才生效）
);
create index on qd_shop (school_id);

-- 首页推荐商家
create table qd_recommend (
    id        serial primary key,
    school_id int          not null references qd_school (id),
    shop_id   int          not null references qd_shop (id),
    title     varchar(20)  not null,
    image     varchar(255) not null default '',
    sort      int          not null default 0
);
create index on qd_recommend (school_id);

-- 菜品分类
create table qd_category (
    id      serial primary key,
    shop_id int         not null references qd_shop (id),
    name    varchar(20) not null,
    sort    int         not null default 0,
    status  smallint    not null default 1, -- 1 显示 0 隐藏
    required smallint   not null default 0  -- 1 必点：顾客要从这个分类选至少一份才能下单（商户后台设置）
);
create index on qd_category (shop_id);

-- 菜品
create table qd_dish (
    id            serial primary key,
    shop_id       int          not null references qd_shop (id),
    category_id   int          not null references qd_category (id),
    name          varchar(50)  not null,
    description   varchar(100) not null default '',
    image         varchar(255) not null default '',
    thumb         varchar(255) not null default '', -- 菜品图缩略图，总后台保存时生成，为空时用 image
    price         int          not null check (price >= 0),
    monthly_sales int          not null default 0,
    sort          int          not null default 0,
    status        smallint     not null default 1, -- 1 上架 0 下架
    free_delivery smallint     not null default 0, -- 1 免配送费：订单里全是这类菜品时不收配送费
    is_recommend  smallint     not null default 0, -- 1 首页推荐菜品，只有总后台能设置
    shop_recommend smallint    not null default 0, -- 1 店内推荐菜，商户在商户后台设置：首页商家下面那一行菜里排在热销后面
    promo_price   int          check (promo_price >= 0), -- 打折促销价（分），null 表示不促销；低于 price 时按它卖，首页显示在促销菜品里
    options       jsonb        not null default '[]', -- 规格/口味 [{"name":"份量","multi":false,"required":true,"items":[{"name":"大份","price":300}]}]，price 为加价（分）
    sold_out_date date,                              -- 标记售罄的日期（北京时间），过了这天自动恢复
    daily_limit   int          not null default 0    -- 每日限量，0 不限
);
create index on qd_dish (shop_id);

-- 小程序用户
create table qd_user (
    id            serial primary key,
    openid        varchar(64) not null unique,
    taste         varchar(50) not null default '', -- 口味偏好：每次下单时保存的备注，下次下单默认填入
    nickname      varchar(20)  not null default '', -- 昵称，小程序「我的」页由用户自己填写（头像昵称填写能力）
    avatar        varchar(255) not null default '', -- 头像地址，用户选的图片上传后裁成 200x200，见 class/cls_avatar.php
    created_at    timestamptz not null default now(),
    last_login_at timestamptz not null default now()
);

-- 用户的收货地址簿，下单时选一个，订单里保存的是地址快照
create table qd_address (
    id            serial primary key,
    user_id       int         not null references qd_user (id),
    school_id     int         not null references qd_school (id),
    building_id   int         not null, -- qd_building.id，手动填写的地址为 0
    floor         smallint    not null check (floor >= 0), -- 手动填写的地址为 0
    room          varchar(10) not null,
    place         varchar(50) not null default '', -- 手动填写的地点（选「其他地点」时），如「图书馆一楼门口」
    contact_name  varchar(20) not null,
    contact_phone varchar(11) not null,
    is_default    boolean     not null default false, -- 每个用户最多一个默认地址
    created_at    timestamptz not null default now(),
    updated_at    timestamptz not null default now()
);
create index on qd_address (user_id);

-- 订单
create table qd_order (
    id            bigserial primary key,
    order_no      varchar(32)  not null unique,
    user_id       int          not null references qd_user (id),
    school_id     int          not null references qd_school (id),
    shop_id       int          not null references qd_shop (id),
    items_total   int          not null,
    delivery_fee  int          not null,
    pay_total     int          not null,
    -- 收货信息快照，宿舍楼改名或删除不影响历史订单
    building_id   int          not null,
    building_name varchar(50)  not null,
    floor         smallint     not null,
    room          varchar(10)  not null,
    contact_name  varchar(20)  not null,
    contact_phone varchar(11)  not null,
    delivery_time varchar(5)   not null, -- now 立即送出，或 HH:MM 预约送达
    delivery_at   timestamptz,             -- 预约送达的完整时间（带日期），立即送出的为 null；打印放弃、自动派单、显示「明天 13:00」用它
    remark        varchar(50)  not null default '',
    status        smallint     not null default 0, -- 0 待支付 1 待接单 2 已接单 3 配送中 4 已完成 9 已取消
    created_at    timestamptz  not null default now(),
    paid_at       timestamptz,
    transaction_id varchar(32) not null default '', -- 微信支付订单号，退款和对账用
    -- 以下由 ../global_admin/sql/batch15_takeout_features.sql 添加（退款、结算等字段见总后台的 sql）
    take_type     smallint     not null default 1,  -- 1 外卖配送 2 到店自取（building_id=0，取餐号即 serial_no）
    reduce_amount int          not null default 0,  -- 满减（商户承担）
    coupon_amount int          not null default 0,  -- 红包抵扣（商户承担）；pay_total = items_total + delivery_fee - reduce_amount - coupon_amount
    user_coupon_id int         not null default 0,  -- 用的红包 qd_user_coupon.id
    refund_items  jsonb        not null default '[]', -- 部分退款选的菜品，整单为空
    refund_images jsonb        not null default '[]', -- 退款凭证图片
    refund_reply  varchar(100) not null default '', -- 拒绝退款的原因（商家或平台填写），顾客端显示
    user_deleted  smallint     not null default 0   -- 1 顾客删除了（小程序不再显示）
);
create index on qd_order (user_id, created_at desc);
create index on qd_order (shop_id, created_at desc);

-- 订单明细，菜名和单价为下单时的快照
create table qd_order_item (
    id       bigserial primary key,
    order_id bigint      not null references qd_order (id),
    dish_id  int         not null,
    name     varchar(50) not null,
    price    int         not null,
    count    int         not null check (count > 0),
    spec     varchar(100) not null default ''  -- 规格，如「大份/微辣」，price 已包含规格加价
);
create index on qd_order_item (order_id);

-- 小票打印任务：付款成功后给商户每台芯烨云打印机各生成一张骑手联，见 class/cls_printer.php
-- 打印机在总后台「打印机」插件里配置（qd_printer，总后台建表）
create table qd_print_job (
    id          bigserial primary key,
    order_id    bigint       not null references qd_order (id),
    printer_id  int          not null,
    kind        varchar(10)  not null, -- rider 骑手联（kitchen 后厨联 2026-10-30 起不再打印）
    status      smallint     not null default 0, -- 0 待打印 1 已打印 2 发送失败待重试 3 发送中 4 已发给芯烨云、等打印机出单 9 放弃
    tries       int          not null default 0,
    error       varchar(255) not null default '',
    xp_order_id varchar(64)  not null default '', -- 芯烨云返回的打印订单号
    created_at  timestamptz  not null default now(),
    updated_at  timestamptz  not null default now()
);
create index on qd_print_job (status, updated_at);
create index on qd_print_job (order_id);

-- 已发过的订单状态通知（订阅消息），每单每种状态一条，见 class/cls_notice.php
create table qd_order_notice (
    order_id   bigint      not null,
    kind       varchar(10) not null, -- accepted 已接单 / delivering 配送中 / done 已送达 / canceled 已取消
    errcode    int         not null, -- 微信返回的 errcode：0 成功，43101 用户没授权
    created_at timestamptz not null default now(),
    primary key (order_id, kind)
);

-- 打印机在线状态：tools/cron_print.php 每分钟向芯烨云查一次，店里启用的打印机都不在线时商家显示休息中（只能预约）
create table qd_printer_status (
    printer_id int         primary key, -- qd_printer.id
    online     smallint    not null, -- 芯烨云的状态：0 离线 1 在线正常 2 在线异常（缺纸等）
    checked_at timestamptz not null default now()
);

-- 本店红包、用户的红包、投诉、评价图片：表结构见 ../global_admin/sql/batch15_takeout_features.sql（qd_coupon、qd_user_coupon、qd_complaint）
