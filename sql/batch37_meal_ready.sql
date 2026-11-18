-- 商家「已出餐」（2026-11-18）：商户后台点「已出餐」记下时间，已派了配送员的推给他（App 语音「商家已出餐，请尽快取餐」）
-- 配送端待取餐、待抢单卡片上标「已出餐 时:分」
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS meal_ready_at timestamptz;
COMMIT;
