-- 第九步：菜品“免配送费”标记  2026-10-25
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch9_free_delivery.sql
-- 顾客端下单时：购物车里全部是免配送费菜品才免配送费，混了普通菜品照常收店铺配送费
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS free_delivery smallint NOT NULL DEFAULT 0; -- 1 免配送费 0 否
