-- 第四批：应用插件  2026-10-22
-- 执行：psql -h localhost -U daemon -d btba -f sql/batch4.sql（需先执行 batch1~3）
-- 列表类插件的字段与 class/cls_plugin.php 的声明一一对应；设置类插件存 bt_setting

-- 跑腿订单复用 bt_order(type='errand')
ALTER TABLE bt_order ADD COLUMN IF NOT EXISTS scene_id       int           NOT NULL DEFAULT 0;
ALTER TABLE bt_order ADD COLUMN IF NOT EXISTS errand_from    smallint      NOT NULL DEFAULT 1;  -- 1顾客发单 2商户发单
ALTER TABLE bt_order ADD COLUMN IF NOT EXISTS pickup_address varchar(255)  NOT NULL DEFAULT '';
ALTER TABLE bt_order ADD COLUMN IF NOT EXISTS tip            numeric(10,2) NOT NULL DEFAULT 0;   -- 小费

-- 跑腿场景
CREATE TABLE IF NOT EXISTS bt_errand_scene (
    id         serial PRIMARY KEY,
    name       varchar(50)  NOT NULL DEFAULT '',
    icon       varchar(500) NOT NULL DEFAULT '',
    sort       int          NOT NULL DEFAULT 0,
    created_at timestamptz  NOT NULL DEFAULT now(),
    updated_at timestamptz  NOT NULL DEFAULT now()
);

-- 指定区域(两级：parent_id=0 为一级)
CREATE TABLE IF NOT EXISTS bt_area (
    id              serial PRIMARY KEY,
    parent_id       int         NOT NULL DEFAULT 0,
    name            varchar(50) NOT NULL DEFAULT '',
    sort            int         NOT NULL DEFAULT 0,
    is_show         smallint    NOT NULL DEFAULT 1,
    use_for_address smallint    NOT NULL DEFAULT 0,  -- 是否为用户设置地址经纬度
    status          smallint    NOT NULL DEFAULT 1,  -- 1启用 0未启用
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now()
);

-- 截单时间
CREATE TABLE IF NOT EXISTS bt_cut_time (
    id           serial PRIMARY KEY,
    deliver_time varchar(5)   NOT NULL DEFAULT '',   -- 预计送达 HH:MM
    cut_time     varchar(5)   NOT NULL DEFAULT '',   -- 截单 HH:MM
    tip          varchar(255) NOT NULL DEFAULT '',
    created_at   timestamptz  NOT NULL DEFAULT now(),
    updated_at   timestamptz  NOT NULL DEFAULT now()
);

-- 骑手自动接单：某商户的单自动派给某骑手
CREATE TABLE IF NOT EXISTS bt_auto_order (
    id              serial PRIMARY KEY,
    store_id        int         NOT NULL DEFAULT 0,
    deliveryer_id   int         NOT NULL DEFAULT 0,
    pickup_interval int         NOT NULL DEFAULT 0,  -- 取货时间间隔(分钟)
    finish_interval int         NOT NULL DEFAULT 0,  -- 完成时间间隔(分钟)
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now()
);

-- 一单多餐费：每个门店最多一个活动
CREATE TABLE IF NOT EXISTS bt_multi_fee (
    id         serial PRIMARY KEY,
    store_id   int           NOT NULL UNIQUE,
    base_fee   numeric(10,2) NOT NULL DEFAULT 0,   -- 基础
    extra_fee  numeric(10,2) NOT NULL DEFAULT 0,   -- 叠加
    status     smallint      NOT NULL DEFAULT 1,
    created_at timestamptz   NOT NULL DEFAULT now(),
    updated_at timestamptz   NOT NULL DEFAULT now()
);

-- 全场打折：每个门店一条
CREATE TABLE IF NOT EXISTS bt_discount (
    id         serial PRIMARY KEY,
    store_id   int          NOT NULL UNIQUE,
    discount   numeric(4,2) NOT NULL DEFAULT 10,   -- 折扣，8.5 即 8.5 折
    start_at   timestamptz,
    end_at     timestamptz,
    created_at timestamptz  NOT NULL DEFAULT now(),
    updated_at timestamptz  NOT NULL DEFAULT now()
);

-- 红包：超级红包 / 分享合成红包 / 天降红包
CREATE TABLE IF NOT EXISTS bt_red_packet (
    id          serial PRIMARY KEY,
    type        varchar(10)   NOT NULL DEFAULT 'super',  -- super | share | luck
    name        varchar(50)   NOT NULL DEFAULT '',
    amount      numeric(10,2) NOT NULL DEFAULT 0,        -- 红包金额
    min_order   numeric(10,2) NOT NULL DEFAULT 0,        -- 满多少可用
    total       int           NOT NULL DEFAULT 0,        -- 发放数量，0 不限
    valid_days  int           NOT NULL DEFAULT 7,
    start_at    timestamptz,
    end_at      timestamptz,
    status      smallint      NOT NULL DEFAULT 1,
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now()
);

-- 套餐红包(用户付费购买一组红包)及购买记录
CREATE TABLE IF NOT EXISTS bt_meal_packet (
    id          serial PRIMARY KEY,
    name        varchar(50)   NOT NULL DEFAULT '',
    price       numeric(10,2) NOT NULL DEFAULT 0,        -- 售价
    amount      numeric(10,2) NOT NULL DEFAULT 0,        -- 每张红包金额
    min_order   numeric(10,2) NOT NULL DEFAULT 0,
    num         int           NOT NULL DEFAULT 1,        -- 每套张数
    valid_days  int           NOT NULL DEFAULT 30,
    status      smallint      NOT NULL DEFAULT 1,
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS bt_meal_packet_record (
    id         serial PRIMARY KEY,
    packet_id  int           NOT NULL DEFAULT 0,
    mobile     varchar(20)   NOT NULL DEFAULT '',
    price      numeric(10,2) NOT NULL DEFAULT 0,
    created_at timestamptz   NOT NULL DEFAULT now(),
    updated_at timestamptz   NOT NULL DEFAULT now()
);

-- 秒杀活动
CREATE TABLE IF NOT EXISTS bt_seckill (
    id         serial PRIMARY KEY,
    name       varchar(50) NOT NULL DEFAULT '',
    start_at   timestamptz,
    end_at     timestamptz,
    status     smallint    NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 品牌连锁门店
CREATE TABLE IF NOT EXISTS bt_brand_store (
    id         serial PRIMARY KEY,
    brand      varchar(50)  NOT NULL DEFAULT '',
    logo       varchar(500) NOT NULL DEFAULT '',
    store_id   int          NOT NULL DEFAULT 0,
    douyin_id  varchar(64)  NOT NULL DEFAULT '',
    created_at timestamptz  NOT NULL DEFAULT now(),
    updated_at timestamptz  NOT NULL DEFAULT now()
);

-- 营业时间(每个门店可多个时间段)
CREATE TABLE IF NOT EXISTS bt_business_time (
    id         serial PRIMARY KEY,
    store_id   int         NOT NULL DEFAULT 0,
    start_time varchar(5)  NOT NULL DEFAULT '',
    end_time   varchar(5)  NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 商品与库存
CREATE TABLE IF NOT EXISTS bt_goods (
    id          serial PRIMARY KEY,
    store_id    int           NOT NULL DEFAULT 0,
    title       varchar(100)  NOT NULL DEFAULT '',
    spec        varchar(50)   NOT NULL DEFAULT '',
    category    varchar(50)   NOT NULL DEFAULT '',
    price       numeric(10,2) NOT NULL DEFAULT 0,   -- 售价
    cost_price  numeric(10,2) NOT NULL DEFAULT 0,   -- 进价
    stock       int           NOT NULL DEFAULT 0 CHECK (stock >= 0),
    stock_at    timestamptz,                        -- 最新库存变动时间
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS bt_goods_store_idx ON bt_goods (store_id);
-- 库存变动：type in 入库 / out 出库 / adjust 盘点调整
CREATE TABLE IF NOT EXISTS bt_stock_log (
    id          serial PRIMARY KEY,
    goods_id    int          NOT NULL,
    type        varchar(10)  NOT NULL,
    num         int          NOT NULL,              -- 正数增加 负数减少
    stock_after int          NOT NULL,
    remark      varchar(255) NOT NULL DEFAULT '',
    operator    varchar(50)  NOT NULL DEFAULT '',
    created_at  timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS bt_stock_log_goods_idx ON bt_stock_log (goods_id, created_at DESC);
