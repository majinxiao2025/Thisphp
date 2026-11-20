-- 堂食桌台（2026-11-20）
-- 商户在商户后台「桌台与桌码」里增删改本店的桌台，每张桌一个小程序码（scene=t=桌台id），顾客扫码进店下单，订单 type='dinein'、table_no=桌台名称
-- 桌台名称同一家店不能重复；停用的桌台扫码后不能下单
-- 可以重复执行
BEGIN;
SET ROLE daemon;
CREATE TABLE IF NOT EXISTS qd_shop_table (
    id          serial       PRIMARY KEY,
    shop_id     integer      NOT NULL,
    name        varchar(20)  NOT NULL,                 -- 桌号，如 A1、3号桌、包间1，印在桌码和小票上
    seats       smallint     NOT NULL DEFAULT 0,       -- 座位数，0 为不填
    sort        integer      NOT NULL DEFAULT 0,       -- 越小越靠前
    status      smallint     NOT NULL DEFAULT 1,       -- 1 启用 0 停用
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS qd_shop_table_name_uniq ON qd_shop_table (shop_id, name);
COMMIT;
