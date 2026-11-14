-- 餐盒费（单位分）：商家每单固定的 qd_shop.box_fee，加上每道菜的 qd_dish.box_fee × 份数，下单时算进 qd_order.box_fee
-- 代理后台（商户编辑、菜品编辑）和商户后台（店铺设置、菜品编辑）都能设置；不算进起送价、满减和红包门槛；到店自取不收
-- 实付 pay_total = items_total + box_fee + delivery_fee - reduce_amount - coupon_amount；分账时餐盒费归商户（抽成项目勾了「餐盒费」才参与抽成）
-- 可以重复执行
-- 2026-11-14
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS box_fee integer NOT NULL DEFAULT 0 CHECK (box_fee >= 0);
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS box_fee integer NOT NULL DEFAULT 0 CHECK (box_fee >= 0);
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS box_fee integer NOT NULL DEFAULT 0;
COMMIT;
