-- 每单餐盒费默认 1 元：现有商家里没设过（为 0）的都设成 1 元，以后新建的店默认 1 元
-- 用户要求（2026-11-14）；菜品的餐盒费仍默认 0
-- 可以重复执行
BEGIN;
SET ROLE daemon;
UPDATE qd_shop SET box_fee=100 WHERE box_fee=0;
ALTER TABLE qd_shop ALTER COLUMN box_fee SET DEFAULT 100;
COMMIT;
