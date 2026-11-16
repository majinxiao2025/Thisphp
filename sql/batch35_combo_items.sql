-- 套餐内容改成一样一行（用户要求 2026-11-16，接 batch34）：
--   qd_dish.combo / qd_order_item.combo 存 JSON 文本 [{"name":"可乐","count":1}]，空串表示不是套餐；
--   菜品编辑用 dish-combo.js 一行一样「名称 + 数量」，小票在菜名下面一样一行竖着打印（数量 × 套餐份数）
--   列从 varchar(200) 改成 text（JSON 可能超过 200 字）；不用 jsonb，这样上线过程中旧代码写入的文字也不会报错，读的时候
--   cls_order::comboItems() / cls_qindian::comboItems() 两种写法都认
--   原来用逗号写的（「香辣鸡腿堡，薯条，可乐」）转成每样 1 个
-- 可以重复执行（已经是 JSON 的不再转）
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_dish ALTER COLUMN combo TYPE text;
ALTER TABLE qd_order_item ALTER COLUMN combo TYPE text;
UPDATE qd_dish SET combo = coalesce((
    SELECT jsonb_agg(jsonb_build_object('name', left(trim(x), 20), 'count', 1) ORDER BY n)::text
    FROM regexp_split_to_table(combo, '[，,、+＋\n]+') WITH ORDINALITY AS t(x, n) WHERE trim(x) <> ''), '')
WHERE combo <> '' AND left(trim(combo), 1) <> '[';
UPDATE qd_order_item SET combo = coalesce((
    SELECT jsonb_agg(jsonb_build_object('name', left(trim(x), 20), 'count', 1) ORDER BY n)::text
    FROM regexp_split_to_table(combo, '[，,、+＋\n]+') WITH ORDINALITY AS t(x, n) WHERE trim(x) <> ''), '')
WHERE combo <> '' AND left(trim(combo), 1) <> '[';
COMMIT;
