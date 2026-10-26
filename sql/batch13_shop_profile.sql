-- 第十三步：店铺描述/公告/预计送达时间/坐标、评价晒图（从原站导入时补的字段）  2026-10-26
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch13_shop_profile.sql
-- qd_shop 的新字段是顾客端可见的店铺信息(小程序要显示还需改 api)；坐标只给后台用
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS description      varchar(200) NOT NULL DEFAULT '';  -- 门店描述
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS notice           varchar(500) NOT NULL DEFAULT '';  -- 店铺公告
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS notice_on        smallint     NOT NULL DEFAULT 0;   -- 1 顾客端显示公告
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS delivery_minutes smallint     NOT NULL DEFAULT 45;  -- 预计送达时间(分钟)
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS lng numeric(10,6);  -- 地图坐标(经度)
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS lat numeric(10,6);  -- 地图坐标(纬度)
ALTER TABLE qd_comment ADD COLUMN IF NOT EXISTS images text[] NOT NULL DEFAULT '{}';  -- 评价晒图地址
