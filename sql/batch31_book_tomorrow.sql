-- 预约明天：默认只能预约当天（商家休息中并且今天已打烊时不能下单），打开后休息中的商家今天打烊后可以预约明天的营业时段
-- 每家店单独设置，代理后台（商户编辑）和商户后台（店铺资料）都能改，默认全部关闭
-- 规则见 api cls_qindian::formatShop()、clr_order::deliveryAt()
-- 可以重复执行
-- 2026-11-15
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS book_tomorrow smallint NOT NULL DEFAULT 0;
COMMIT;
