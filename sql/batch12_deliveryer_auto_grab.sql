-- 配送端自动抢单：配送员自己在「我的」里打开，定时任务（delivery/tools/cron_auto_grab.php）把待抢单的订单自动分给打开的配送员
-- 2026-10-25
ALTER TABLE qd_deliveryer ADD COLUMN IF NOT EXISTS auto_grab     smallint NOT NULL DEFAULT 0; -- 1 开启自动抢单
ALTER TABLE qd_deliveryer ADD COLUMN IF NOT EXISTS auto_grab_max smallint NOT NULL DEFAULT 2; -- 自动抢单时手上最多同时几单（待取餐+配送中）
