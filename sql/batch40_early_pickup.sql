-- 商户自取时段（2026-11-19）
-- 外卖每天的配送时段在「系统设置 → 订单相关设置 → 外卖每天开始/结束配送时间」（qd_setting key=order 的 delivery_start / delivery_end，默认 07:30 / 19:40）
-- 商户在商户后台「店铺资料」设自取时段（只能在配送时段以外，如 06:00-07:30、19:40-22:00），这些时段里营业开关打开、打印机在线时小程序只能下自取单
-- pickup_periods：[{"start":"06:00","end":"07:30"}, ...]，空数组为不设
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS pickup_periods jsonb NOT NULL DEFAULT '[]';
-- 自取时段开关：打开了自取时段才生效，商户后台和代理后台都能改
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS pickup_period_on smallint NOT NULL DEFAULT 0;
COMMIT;
