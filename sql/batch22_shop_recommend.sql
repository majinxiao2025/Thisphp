-- 店内推荐菜：商户在商户后台自己勾，小程序首页每家商家下面那一行菜里排在热销后面、标「推荐」
-- 和代理后台的 is_recommend（首页最上面的「推荐菜品」）分开
-- 2026-11-03
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS shop_recommend smallint NOT NULL DEFAULT 0;
