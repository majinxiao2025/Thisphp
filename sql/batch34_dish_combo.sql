-- 套餐内容（用户要求 2026-11-16）：套餐类菜品（如「智选套餐C」）里有什么，原来只画在图片上，小票打不出来
--   qd_dish.combo：菜品的套餐内容，如「汉堡+薯条+可乐」，总后台和商户后台的菜品编辑里填，空串表示不是套餐
--   qd_order_item.combo：下单时的快照（和菜名、单价一样），以后改了套餐内容不影响已下的单
--   小票（api cls_printer::ticket()）在菜名下面打印，商户后台、总后台订单详情也显示
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS combo varchar(200) NOT NULL DEFAULT '';
ALTER TABLE qd_order_item ADD COLUMN IF NOT EXISTS combo varchar(200) NOT NULL DEFAULT '';
COMMIT;
