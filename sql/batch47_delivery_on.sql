-- 外卖配送开关（2026-11-30）
-- qd_shop.delivery_on：1 外卖照常配送，0 外卖停止配送。停止配送的店顾客端照常显示、能看菜单，
-- 不能下外卖单（到店自取、扫桌码堂食不受影响）；代理后台商户列表、编辑页设置。下架（status）仍然保留，下架的店顾客端看不到。
-- 另外：商户所在代理没有接单中的配送员（配送员都点了休息）时，顾客端显示「外卖临时停止配送」，见 api 的 cls_qindian::noRiderShops()。
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS delivery_on smallint NOT NULL DEFAULT 1;
COMMENT ON COLUMN qd_shop.delivery_on IS '外卖配送：1 照常 0 停止配送（顾客端照常显示，不能下外卖单）';

-- 现在下架的商户（审核通过、不在回收站）改成上架 + 外卖停止配送，顾客端就能看到这些店
UPDATE qd_shop s SET status = 1, delivery_on = 0
WHERE s.status = 0 AND s.direct = 0
  AND s.id IN (SELECT x.id FROM qd_store x WHERE x.status = 1 AND x.deleted_at IS NULL);
