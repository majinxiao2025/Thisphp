-- 催单标记清理（2026-11-24）
-- 完成订单（cls_account::settleOrder）和取消/拒单本来就会清 is_remind；同意全额退款转为已取消时漏了，代码已补上。
-- 这里把已完成、已取消订单上残留的催单标记清掉，不然会一直留在代理后台「外卖-催单」列表里。
SET ROLE daemon;
UPDATE qd_order SET is_remind = 0 WHERE is_remind = 1 AND status IN (4, 9);
