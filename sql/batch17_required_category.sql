-- 必点分类：商户在商户后台把分类设为必点（如麻辣烫的「锅底」），顾客没从这个分类选菜就不能下单
-- 分类下的菜全部下架或售罄时不要求，避免店里卖不了
-- 2026-11-01
ALTER TABLE qd_category ADD COLUMN IF NOT EXISTS required smallint NOT NULL DEFAULT 0;
