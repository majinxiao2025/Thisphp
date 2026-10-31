-- 外卖功能补齐：菜品规格、售罄和每日限量、满减、本店红包、到店自取、部分退款、退款和评价图片、投诉、删除订单
-- 金额单位都是分（与顾客端 api 一致）
-- 2026-10-31

-- 菜品规格/口味选项：[{"name":"份量","multi":false,"required":true,"items":[{"name":"小份","price":0},{"name":"大份","price":300}]}, ...]
-- multi 多选（如加料），required 必选；price 为加价（分）
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS options jsonb NOT NULL DEFAULT '[]';
-- 售罄：标记售罄的那天（北京时间），过了这天自动恢复；为空表示没有标记
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS sold_out_date date;
-- 每日限量：每天最多卖多少份，0 不限；按当天（北京时间）未取消的订单累计
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS daily_limit int NOT NULL DEFAULT 0;
-- 下单时选的规格，如「大份/微辣/加蛋」，单价已包含规格加价
ALTER TABLE qd_order_item ADD COLUMN IF NOT EXISTS spec varchar(100) NOT NULL DEFAULT '';

-- 商户满减：[{"full":2000,"reduce":300}, ...]，按菜品金额（不含配送费）取能达到的最高一档，商户承担
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS full_reduce jsonb NOT NULL DEFAULT '[]';
-- 到店自取：代理后台允许（pickup_allowed）并且商户打开（pickup_on）才能选自取
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS pickup_allowed smallint NOT NULL DEFAULT 0;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS pickup_on smallint NOT NULL DEFAULT 0;

-- 订单优惠：pay_total = items_total + delivery_fee - reduce_amount - coupon_amount，满减和红包都由商户承担
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS reduce_amount int NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS coupon_amount int NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS user_coupon_id int NOT NULL DEFAULT 0;
-- 1 外卖配送 2 到店自取（不派骑手，商户确认顾客已取餐后完成，取餐号用 serial_no）
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS take_type smallint NOT NULL DEFAULT 1;
-- 顾客申请退款时选的菜品（部分退款）：[{"name":"香酥鸡排","spec":"大份","count":1,"amount":1500}]，为空表示整单
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_items jsonb NOT NULL DEFAULT '[]';
-- 顾客申请退款时上传的图片地址
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_images jsonb NOT NULL DEFAULT '[]';
-- 顾客在小程序里删除了这个订单（只是不再显示，后台照常可见）
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS user_deleted smallint NOT NULL DEFAULT 0;

-- 评价：顾客 id（小程序显示昵称头像用）和图片
ALTER TABLE qd_comment ADD COLUMN IF NOT EXISTS user_id int NOT NULL DEFAULT 0;
-- images 在 batch13_shop_profile.sql 里已经建好（text[]），这里不再重复建
CREATE INDEX IF NOT EXISTS qd_comment_order_idx ON qd_comment (order_id);

-- 本店红包（商户出钱，只能在这家店用）
--   type: newbie 新人红包（没下过单的用户打开小程序时自动发）、claim 领券中心领取、grant 后台直接发给指定用户
CREATE TABLE IF NOT EXISTS qd_coupon (
    id          serial PRIMARY KEY,
    shop_id     int          NOT NULL,
    type        varchar(10)  NOT NULL DEFAULT 'claim',
    name        varchar(50)  NOT NULL DEFAULT '',
    amount      int          NOT NULL,              -- 抵扣金额（分）
    min_amount  int          NOT NULL DEFAULT 0,    -- 菜品金额满多少可用（分），0 无门槛
    valid_days  int          NOT NULL DEFAULT 7,    -- 领到后几天内有效
    total       int          NOT NULL DEFAULT 0,    -- 发放总量，0 不限
    per_user    int          NOT NULL DEFAULT 1,    -- 每人最多领几张
    issued      int          NOT NULL DEFAULT 0,    -- 已发出的张数
    start_at    timestamptz,                        -- 活动时间，为空不限
    end_at      timestamptz,
    status      smallint     NOT NULL DEFAULT 1,    -- 1 进行中 0 已停止
    created_by  varchar(50)  NOT NULL DEFAULT '',   -- 创建人：代理后台账号或「商户」
    created_at  timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_coupon_shop_idx ON qd_coupon (shop_id);

-- 用户领到的红包，金额和门槛是领取时的快照
CREATE TABLE IF NOT EXISTS qd_user_coupon (
    id          serial PRIMARY KEY,
    user_id     int          NOT NULL,
    coupon_id   int          NOT NULL,
    shop_id     int          NOT NULL,
    name        varchar(50)  NOT NULL DEFAULT '',
    amount      int          NOT NULL,
    min_amount  int          NOT NULL DEFAULT 0,
    expire_at   timestamptz  NOT NULL,
    order_id    bigint       NOT NULL DEFAULT 0,    -- 用在哪个订单，0 未使用；订单取消（未付款或商家接单前）会退回
    used_at     timestamptz,
    source      varchar(50)  NOT NULL DEFAULT '',   -- 新人红包 / 领券中心 / 后台发放（操作人）
    created_at  timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_user_coupon_user_idx ON qd_user_coupon (user_id, expire_at);
CREATE INDEX IF NOT EXISTS qd_user_coupon_coupon_idx ON qd_user_coupon (coupon_id, user_id);

-- 顾客投诉（商家、骑手、平台），代理后台处理并回复
CREATE TABLE IF NOT EXISTS qd_complaint (
    id          serial PRIMARY KEY,
    order_id    bigint       NOT NULL,
    user_id     int          NOT NULL,
    shop_id     int          NOT NULL DEFAULT 0,
    deliveryer_id int        NOT NULL DEFAULT 0,
    target      varchar(10)  NOT NULL,              -- shop 商家 / rider 骑手 / platform 平台
    content     varchar(500) NOT NULL,
    images      jsonb        NOT NULL DEFAULT '[]',
    status      smallint     NOT NULL DEFAULT 0,    -- 0 待处理 1 已处理
    reply       varchar(500) NOT NULL DEFAULT '',
    handled_by  varchar(50)  NOT NULL DEFAULT '',
    handled_at  timestamptz,
    created_at  timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_complaint_order_idx ON qd_complaint (order_id);
CREATE INDEX IF NOT EXISTS qd_complaint_status_idx ON qd_complaint (status, id DESC);
