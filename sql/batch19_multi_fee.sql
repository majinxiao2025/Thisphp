-- 一单多餐费（营销插件 multi_fee）用于顾客下单：启用时商家的配送费按「基础配送费」收，
-- 单价达到「起始叠加费」的菜，最贵的一份不算，其余每份加「叠加费」（同一道菜多份按份数算）；基础配送费为 0（免配送费）时不加
-- 没有启用一单多餐费的商家按 qd_shop.delivery_fee 收，不加叠加费
-- 现有商家都建一条：基础配送费 = 现在的配送费（2.3 元），叠加费 1 元，起始叠加费 5 元
-- 2026-11-01
ALTER TABLE qd_multi_fee ADD COLUMN IF NOT EXISTS start_price numeric(10,2) NOT NULL DEFAULT 5;
INSERT INTO qd_multi_fee (store_id,base_fee,extra_fee,start_price,status)
SELECT s.id,s.delivery_fee/100.0,1,5,1 FROM qd_shop s
ON CONFLICT (store_id) DO NOTHING;
