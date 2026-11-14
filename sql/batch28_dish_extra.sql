-- 菜品补齐原系统（微点商铺）的功能（用户要求 2026-11-14）
--   下单限制：min_buy 最小购买数量（几份起购，默认 1）、max_buy 每单限购（0 不限）、not_alone 单点不送（不能只点这类菜下单）
--   可售时间段：sale_periods [{"start":"06:00","end":"10:00"}]，空数组为不限；不在时段内不能加购、不能下单
--   展示：tag 自定义标签（热卖、新品，最多 4 个字）、unit 单位（份/碗/杯）、hidden 在点餐页隐藏（菜单和首页都不显示、不能下单）、
--         detail 商品详情文字、images 更多图片（点菜品图时左右滑动看）
-- 规格分组（qd_dish.options 里的每一组）另加 min / max：可多选的分组最少、最多选几个（0 不限），见各端的 dishOptions/options()
-- 抓抓鸡的拼饭按原系统的「加料分类」补上上下限：卤肉饭双拼、大块牛肉饭双拼 1~1（原系统分组名是默认的「分组名称」，标题改成「任选 1 款」），
--   干饭人双拼 2~2、小土豪三拼 3~3；豪华三拼原系统没有，按标题「可选三种」最多 3 个
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS min_buy smallint NOT NULL DEFAULT 1 CHECK (min_buy BETWEEN 1 AND 99);
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS max_buy smallint NOT NULL DEFAULT 0 CHECK (max_buy BETWEEN 0 AND 99);
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS not_alone smallint NOT NULL DEFAULT 0;
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS sale_periods jsonb NOT NULL DEFAULT '[]';
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS tag varchar(4) NOT NULL DEFAULT '';
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS unit varchar(4) NOT NULL DEFAULT '';
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS hidden smallint NOT NULL DEFAULT 0;
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS detail varchar(1000) NOT NULL DEFAULT '';
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS images text[] NOT NULL DEFAULT '{}';

UPDATE qd_dish SET options=jsonb_set(jsonb_set(jsonb_set(jsonb_set(options,'{0,name}','"任选 1 款"'),'{0,min}','1'),'{0,max}','1'),'{0,required}','true')
    WHERE id IN (889,890) AND shop_id=19 AND options->0->>'name' IN ('可选两个','任选 1 款');
UPDATE qd_dish SET options=jsonb_set(jsonb_set(jsonb_set(jsonb_set(options,'{0,name}','"任选两款"'),'{0,min}','2'),'{0,max}','2'),'{0,required}','true')
    WHERE id=910 AND shop_id=19 AND options->0->>'name' IN ('可选两种','任选两款');
UPDATE qd_dish SET options=jsonb_set(jsonb_set(jsonb_set(jsonb_set(options,'{0,name}','"任选 3 款"'),'{0,min}','3'),'{0,max}','3'),'{0,required}','true')
    WHERE id=911 AND shop_id=19 AND options->0->>'name' IN ('可选三种','任选 3 款');
UPDATE qd_dish SET options=jsonb_set(options,'{0,max}','3')
    WHERE id=2027 AND shop_id=19 AND options->0->>'name'='可选三种';
COMMIT;
