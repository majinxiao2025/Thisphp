-- 餐盒费前几份只收一份（用户要求 2026-11-16）：
--   qd_shop.box_free_count = N，一单里收餐盒费的菜（0 元菜、到店自取本来就不收）按份数数，前 N 份合起来只收一份，超出的每份照收；
--   各份餐盒费不一样时，最便宜的 N 份为一组、按组里最贵的收一次（结果和加菜顺序无关）；0、1 为不启用（每份都收，和原来一样）
--   计算在 api clr_order::create()（实际收费）和小程序 utils/util.js boxFeeOf()（下单页显示），两边要一致
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS box_free_count integer NOT NULL DEFAULT 0 CHECK (box_free_count >= 0);
COMMIT;
