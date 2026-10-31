-- 预计送达时间统一改为 30 分钟：商家列表、菜单页显示的送达时间（qd_shop），确认订单页「立即送出」的最早送达时间（qd_school）
-- 2026-10-31
ALTER TABLE qd_shop ALTER COLUMN delivery_minutes SET DEFAULT 30;
UPDATE qd_shop SET delivery_minutes = 30 WHERE delivery_minutes <> 30;
UPDATE qd_school SET delivery_minutes = 30 WHERE delivery_minutes <> 30;
