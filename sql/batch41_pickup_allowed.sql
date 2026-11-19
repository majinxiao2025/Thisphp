-- 到店自取默认允许（2026-11-19）
-- 代理后台默认允许所有商户开通到店自取（pickup_allowed=1，新商户也是），商户自己在商户后台决定是否打开（pickup_on，默认关闭）
-- 只改「允许」，不动商户自己的开关；可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ALTER COLUMN pickup_allowed SET DEFAULT 1;
UPDATE qd_shop SET pickup_allowed = 1 WHERE pickup_allowed <> 1;
COMMIT;
