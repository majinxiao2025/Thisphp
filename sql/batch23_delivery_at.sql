-- 预约单的完整送达时间（带日期）：以前只存 delivery_time（HH:MM，表示下单后最近的这个时间），
-- 商家营业时间内休息时顾客预约「明天 13:00」会被当成今天 13:00；现在下单时按顾客选的日期算好存在 delivery_at
-- 打印放弃时间、骑手自动派单、各端显示「明天 13:00」都用它；立即送出的单为 null
-- 老订单按原来的规则（下单后最近的这个时间）补上；可以重复执行（部署代码后再执行一次，补上部署间隙下的单）
-- 2026-11-03
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS delivery_at timestamptz;
UPDATE qd_order SET delivery_at = ((created_at at time zone 'Asia/Shanghai')::date + delivery_time::time
    + case when delivery_time::time <= (created_at at time zone 'Asia/Shanghai')::time then interval '1 day' else interval '0' end) at time zone 'Asia/Shanghai'
WHERE delivery_time ~ '^\d{2}:\d{2}$' AND delivery_at IS NULL;
