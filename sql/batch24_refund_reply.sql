-- 拒绝退款的原因：商家在商户后台（或平台在代理后台）拒绝顾客的退款申请时填写，顾客端订单详情显示「商家拒绝退款：餐已做好」
-- 拒绝后订单照常进行；可以重复执行
-- 2026-11-05
ALTER TABLE qd_order ADD COLUMN IF NOT EXISTS refund_reply varchar(100) NOT NULL DEFAULT '';
