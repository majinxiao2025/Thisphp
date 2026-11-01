-- 收货地址可以手动填写：除了选宿舍楼、楼层、房间号，还可以选「其他地点」手动填写（如 图书馆一楼门口、3号教学楼201）
-- 手动填写的地址：building_id 为 0（所以去掉外键）、floor 为 0、room 为空，地点写在 place；下单后订单里 building_id=0、building_name=地点、floor=0、room 为空
-- 2026-11-01
ALTER TABLE qd_address DROP CONSTRAINT IF EXISTS qd_address_building_id_fkey;
ALTER TABLE qd_address DROP CONSTRAINT IF EXISTS qd_address_floor_check;
ALTER TABLE qd_address ADD CONSTRAINT qd_address_floor_check CHECK (floor >= 0);
ALTER TABLE qd_address ADD COLUMN IF NOT EXISTS place varchar(50) NOT NULL DEFAULT '';
