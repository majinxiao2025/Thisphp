-- 必点分类：商户在商户后台把分类设为必点，勾了必点的分类算一组，顾客至少从其中一个选一份才能下单（如麻辣烫店三选一）
-- 分类下的菜全部下架或售罄时不要求，避免店里卖不了
-- 2026-11-01
ALTER TABLE qd_category ADD COLUMN IF NOT EXISTS required smallint NOT NULL DEFAULT 0;
