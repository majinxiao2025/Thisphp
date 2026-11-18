-- 清空新程序上线前（2026-11-01 之前）的旧数据（用户 2026-11-18 要求：新程序，以前的旧数据没必要）
--  1. 评价：删 11 月前的（都是 2026-10-26 从原站导入的，order_id=0），11 月起顾客在小程序写的保留
--  2. 商户评分：原站带过来的不要了——还有审核通过评价的按评价平均分算，没有的回到默认 5.0
--  3. 月售：商户、菜品的月售清零，之后由 tools/calc_monthly_sales.php 按近 30 天真实订单统计（每小时，见该文件）
-- 执行前先备份；可以重复执行
BEGIN;
SET ROLE daemon;
DELETE FROM qd_comment WHERE created_at < '2026-11-01';
UPDATE qd_shop s SET rating = coalesce(
    (SELECT round(avg(c.score)::numeric, 1) FROM qd_comment c WHERE c.store_id = s.id AND c.status = 1), 5.0);
UPDATE qd_shop SET monthly_sales = 0 WHERE monthly_sales <> 0;
UPDATE qd_dish SET monthly_sales = 0 WHERE monthly_sales <> 0;
COMMIT;
