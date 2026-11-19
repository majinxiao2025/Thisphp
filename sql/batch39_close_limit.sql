-- 商户营业结束时间上限（2026-11-19）
-- qd_shop.close_limit：代理后台设的营业结束时间；商户后台只能把结束时间改得比它早，不能更晚（空 = 不限制）
-- 代理后台「编辑商户」和「所有商户营业时间」保存时同时写 close_time 和 close_limit
-- 下面把所有商户统一设为 19:40 结束：会覆盖商户原来的结束时间，只在上线时执行一次
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS close_limit time;
UPDATE qd_shop SET close_time = '19:40', close_limit = '19:40';
-- 「应用 → 营业时间设置」(qd_business_time) 的多时段会覆盖 qd_shop 的时间：19:40 以后才开始的时段删掉，结束晚于 19:40 的截到 19:40
DELETE FROM qd_business_time WHERE start_time >= '19:40';
UPDATE qd_business_time SET end_time = '19:40' WHERE end_time > '19:40' OR end_time < start_time;
COMMIT;
