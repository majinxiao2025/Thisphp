-- 第七步：后台商户/订单模块接入顾客端的 qd_shop / qd_order  2026-10-23
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch7_shop_order.sql
-- 约定：qd_shop / qd_order 金额单位是"分"(int)；订单状态 0待支付 1待接单 2已接单 3配送中 4已完成 9已取消

-- 1. 商户：qd_shop 存顾客端看得到的信息；qd_store 改为后台扩展表，id 与 qd_shop.id 相同
--    以下列已改由 qd_shop 提供(name/logo/is_open/sort/delivery_fee/sales)，qd_store 原为空表，直接去掉
ALTER TABLE qd_store DROP COLUMN IF EXISTS name;
ALTER TABLE qd_store DROP COLUMN IF EXISTS logo;
ALTER TABLE qd_store DROP COLUMN IF EXISTS is_open;
ALTER TABLE qd_store DROP COLUMN IF EXISTS sort;
ALTER TABLE qd_store DROP COLUMN IF EXISTS delivery_fee;
ALTER TABLE qd_store DROP COLUMN IF EXISTS sales;
-- 现有店铺都补一行扩展记录，视为已审核
INSERT INTO qd_store (id, status) SELECT id, 1 FROM qd_shop ON CONFLICT (id) DO NOTHING;

-- 2. 订单：后台需要的列加到 qd_order(只加不改，都有默认值，顾客端写入不受影响)；金额列单位都是分
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS type                  varchar(10)  NOT NULL DEFAULT 'takeout'; -- takeout | dinein | errand
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS serial_no             int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS pay_type              varchar(20)  NOT NULL DEFAULT 'wechat';
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS channel               varchar(20)  NOT NULL DEFAULT 'wxapp';
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS deliveryer_id         int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS is_remind             smallint     NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS remind_count          int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_status         smallint     NOT NULL DEFAULT 0;   -- 0无 1申请中 2已退款 3已拒绝
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_amount         int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_reason         varchar(255) NOT NULL DEFAULT '';
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS store_income          int          NOT NULL DEFAULT 0;   -- 商户收入
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS agent_fee             int          NOT NULL DEFAULT 0;   -- 平台抽佣
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS agent_delivery_income int          NOT NULL DEFAULT 0;   -- 平台配送费
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS agent_subsidy         int          NOT NULL DEFAULT 0;   -- 平台补贴
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS platform_fee          int          NOT NULL DEFAULT 0;   -- 技术服务费
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS deliveryer_fee        int          NOT NULL DEFAULT 0;   -- 付给配送员
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS is_settled            smallint     NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS print_count           int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS accepted_at           timestamptz;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS dispatched_at         timestamptz;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS picked_at             timestamptz;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS finished_at           timestamptz;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS canceled_at           timestamptz;
-- 店内 / 跑腿订单用
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS table_no              varchar(20)  NOT NULL DEFAULT '';
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS scene_id              int          NOT NULL DEFAULT 0;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS errand_from           smallint     NOT NULL DEFAULT 1;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS pickup_address        varchar(255) NOT NULL DEFAULT '';
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS tip                   int          NOT NULL DEFAULT 0;

CREATE INDEX IF NOT EXISTS qd_order_type_created_idx ON qd_order (type, created_at DESC);
CREATE INDEX IF NOT EXISTS qd_order_status_idx       ON qd_order (type, status);
CREATE INDEX IF NOT EXISTS qd_order_shop_idx         ON qd_order (shop_id, created_at);
CREATE INDEX IF NOT EXISTS qd_order_deliveryer_idx   ON qd_order (deliveryer_id, status);
CREATE INDEX IF NOT EXISTS qd_order_refund_idx       ON qd_order (refund_status) WHERE refund_status > 0;
CREATE INDEX IF NOT EXISTS qd_order_remind_idx       ON qd_order (is_remind) WHERE is_remind = 1;

-- 3. 旧的后台订单表(都是空表)：确认为空后删除，订单明细改用顾客端的 qd_order_item
DO $$
BEGIN
    IF to_regclass('public.bt_order') IS NOT NULL THEN
        IF (SELECT count(*) FROM bt_order) > 0 THEN RAISE EXCEPTION 'bt_order 不是空表，停止执行'; END IF;
        DROP TABLE bt_order;
    END IF;
    IF to_regclass('public.qd_order_goods') IS NOT NULL THEN
        IF (SELECT count(*) FROM qd_order_goods) > 0 THEN RAISE EXCEPTION 'qd_order_goods 不是空表，停止执行'; END IF;
        DROP TABLE qd_order_goods;
    END IF;
END $$;
