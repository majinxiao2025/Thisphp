-- 餐盒费改成按份收（用户要求 2026-11-14）：
--   每一份收一次：菜品自己设了餐盒费（qd_dish.box_fee 不为空）按菜品的，留空（null）按店铺的 qd_shop.box_fee；
--   菜品填 0 表示这道菜不收；0 元的菜品（说明类）不收；到店自取不收；不算进起送价、满减和红包门槛
-- qd_dish.box_fee 改成可为空、默认空；原来的 0 都是没设置，改成空
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_dish ALTER COLUMN box_fee DROP NOT NULL;
ALTER TABLE qd_dish ALTER COLUMN box_fee SET DEFAULT NULL;
UPDATE qd_dish SET box_fee=NULL WHERE box_fee=0;
COMMIT;
