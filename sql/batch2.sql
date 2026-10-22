-- 第二批：订单、售后评价、代理财务、统计  2026-10-22
-- 执行：psql -h localhost -U daemon -d btba -f sql/batch2.sql（需先执行 batch1.sql）

-- 代理账户(本后台的所有者，只有一行 id=1)：订单完成时代理收入入账，可申请提现
CREATE TABLE IF NOT EXISTS bt_agent (
    id               serial PRIMARY KEY,
    name             varchar(100)  NOT NULL DEFAULT '',
    balance          numeric(12,2) NOT NULL DEFAULT 0,
    cash_type        varchar(20)   NOT NULL DEFAULT '',   -- wechat | alipay | bank
    cash_account     varchar(64)   NOT NULL DEFAULT '',
    cash_name        varchar(50)   NOT NULL DEFAULT '',
    cash_fee_rate    numeric(5,2)  NOT NULL DEFAULT 0,    -- 提现服务费 %
    cash_fee_min     numeric(10,2) NOT NULL DEFAULT 0,    -- 最低收取
    cash_min         numeric(10,2) NOT NULL DEFAULT 0,    -- 最低提现金额
    -- 配送超时(分钟)：接单→取货、取货→送达，配送统计用
    pickup_timeout   int           NOT NULL DEFAULT 30,
    deliver_timeout  int           NOT NULL DEFAULT 50,
    created_at       timestamptz   NOT NULL DEFAULT now()
);
INSERT INTO bt_agent (id, name) VALUES (1, '代理') ON CONFLICT (id) DO NOTHING;

-- 订单(外卖 takeout / 店内 dinein 共用)
-- 金额口径(与原系统一致)：
--   pay_amount     顾客实际支付 = goods_amount + box_fee + delivery_fee - discount
--   store_income   商户预计收入(完成时入商户余额)
--   agent_income   代理实际到账 = agent_fee + agent_delivery_income - agent_subsidy - platform_fee - deliveryer_fee(完成时入代理余额)
--   deliveryer_fee 付给配送员的配送费(完成时入配送员余额)
CREATE TABLE IF NOT EXISTS bt_order (
    id                    serial PRIMARY KEY,
    order_sn              varchar(32)   NOT NULL UNIQUE,
    serial_no             int           NOT NULL DEFAULT 0,   -- 门店当日流水号 #1
    type                  varchar(10)   NOT NULL DEFAULT 'takeout',  -- takeout | dinein
    store_id              int           NOT NULL,
    deliveryer_id         int           NOT NULL DEFAULT 0,
    uid                   int           NOT NULL DEFAULT 0,
    contact_name          varchar(50)   NOT NULL DEFAULT '',
    contact_mobile        varchar(20)   NOT NULL DEFAULT '',
    address               varchar(255)  NOT NULL DEFAULT '',
    table_no              varchar(20)   NOT NULL DEFAULT '',  -- 店内桌号
    remark                varchar(255)  NOT NULL DEFAULT '',
    expect_time           varchar(50)   NOT NULL DEFAULT '',  -- 期望送达 19:00~20:00
    order_kind            smallint      NOT NULL DEFAULT 1,   -- 1普通单 2预订单 3秒杀订单
    take_type             smallint      NOT NULL DEFAULT 1,   -- 1外卖单 2自提单
    delivery_type         smallint      NOT NULL DEFAULT 1,   -- 1平台配送 2商家配送
    channel               varchar(20)   NOT NULL DEFAULT '',  -- wxmp | wxapp | alipay | app | cashier
    pay_type              varchar(20)   NOT NULL DEFAULT '',  -- wechat | alipay | balance | cash ...
    pay_status            smallint      NOT NULL DEFAULT 0,   -- 0未支付 1已支付
    -- 1待接单 2已确认 3待配送(已指派配送员即为待取货) 4配送中 5已完成 6已取消
    status                smallint      NOT NULL DEFAULT 1,
    is_remind             smallint      NOT NULL DEFAULT 0,   -- 有未处理的催单
    remind_count          int           NOT NULL DEFAULT 0,
    refund_status         smallint      NOT NULL DEFAULT 0,   -- 0无 1申请中 2已退款 3已拒绝
    refund_amount         numeric(10,2) NOT NULL DEFAULT 0,
    refund_reason         varchar(255)  NOT NULL DEFAULT '',
    goods_amount          numeric(10,2) NOT NULL DEFAULT 0,
    box_fee               numeric(10,2) NOT NULL DEFAULT 0,
    delivery_fee          numeric(10,2) NOT NULL DEFAULT 0,
    discount              numeric(10,2) NOT NULL DEFAULT 0,
    pay_amount            numeric(10,2) NOT NULL DEFAULT 0,
    store_income          numeric(10,2) NOT NULL DEFAULT 0,
    agent_fee             numeric(10,2) NOT NULL DEFAULT 0,   -- 代理抽取服务费
    agent_delivery_income numeric(10,2) NOT NULL DEFAULT 0,   -- 代理配送费
    agent_subsidy         numeric(10,2) NOT NULL DEFAULT 0,   -- 补贴(代理)
    platform_fee          numeric(10,2) NOT NULL DEFAULT 0,   -- 平台服务费(平台收代理)
    deliveryer_fee        numeric(10,2) NOT NULL DEFAULT 0,   -- 代理支付给配送员配送费
    is_settled            smallint      NOT NULL DEFAULT 0,   -- 完成后已分账入余额
    print_count           int           NOT NULL DEFAULT 0,
    created_at            timestamptz   NOT NULL DEFAULT now(),
    paid_at               timestamptz,
    accepted_at           timestamptz,
    dispatched_at         timestamptz,                        -- 指派/配送员接单
    picked_at             timestamptz,                        -- 配送员取货
    finished_at           timestamptz,
    canceled_at           timestamptz
);
CREATE INDEX IF NOT EXISTS bt_order_list_idx ON bt_order (type, created_at DESC);
CREATE INDEX IF NOT EXISTS bt_order_status_idx ON bt_order (type, status);
CREATE INDEX IF NOT EXISTS bt_order_store_idx ON bt_order (store_id, created_at);
CREATE INDEX IF NOT EXISTS bt_order_deliveryer_idx ON bt_order (deliveryer_id, created_at);
CREATE INDEX IF NOT EXISTS bt_order_refund_idx ON bt_order (refund_status) WHERE refund_status > 0;
CREATE INDEX IF NOT EXISTS bt_order_remind_idx ON bt_order (is_remind) WHERE is_remind = 1;

CREATE TABLE IF NOT EXISTS bt_order_goods (
    id       serial PRIMARY KEY,
    order_id int           NOT NULL,
    title    varchar(100)  NOT NULL DEFAULT '',
    price    numeric(10,2) NOT NULL DEFAULT 0,
    num      int           NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS bt_order_goods_order_idx ON bt_order_goods (order_id);

-- 订单操作记录
CREATE TABLE IF NOT EXISTS bt_order_log (
    id         serial PRIMARY KEY,
    order_id   int          NOT NULL,
    content    varchar(255) NOT NULL DEFAULT '',
    operator   varchar(50)  NOT NULL DEFAULT '',
    created_at timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS bt_order_log_order_idx ON bt_order_log (order_id);

-- 用户评价
CREATE TABLE IF NOT EXISTS bt_comment (
    id             serial PRIMARY KEY,
    order_id       int          NOT NULL DEFAULT 0,
    store_id       int          NOT NULL DEFAULT 0,
    deliveryer_id  int          NOT NULL DEFAULT 0,
    mobile         varchar(20)  NOT NULL DEFAULT '',
    goods_score    smallint     NOT NULL DEFAULT 5,   -- 商品质量 1-5
    delivery_score smallint     NOT NULL DEFAULT 5,   -- 配送服务 1-5
    score          smallint     NOT NULL DEFAULT 5,   -- 综合评价 1-5
    content        varchar(500) NOT NULL DEFAULT '',
    reply          varchar(500) NOT NULL DEFAULT '',
    status         smallint     NOT NULL DEFAULT 1,   -- 0待审核 1审核通过 2未通过
    created_at     timestamptz  NOT NULL DEFAULT now(),
    replied_at     timestamptz
);
CREATE INDEX IF NOT EXISTS bt_comment_store_idx ON bt_comment (store_id, created_at DESC);
