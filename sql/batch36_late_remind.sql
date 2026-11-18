-- 配送即将超时提醒（2026-11-18）：离承诺送达时间还剩 5 分钟时给配送员推一次语音提醒，记下时间防止重复提醒
-- 承诺送达时间同经营指标的「准时」：预约单 delivery_at；立即送出 = 付款时间 + 商家 delivery_minutes（没设按 30 分钟）
-- 检查在配送端 class/cls_lateremind.php（tools/cron_auto_grab.php 里每 10 秒跑一次）
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS late_reminded_at timestamptz;
COMMIT;
