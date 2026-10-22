-- 第三批：设置、小程序管理  2026-10-22
-- 执行：psql -h localhost -U daemon -d btba -f sql/batch3.sql（需先执行 batch1.sql、batch2.sql）

-- 系统设置：每个设置页一行，value 是 JSON 对象(字段见 class/cls_setting.php)
-- 注意：读取要走 cls_setting::get()，不要用 select()/fetch_object()，后者会把 {...} 当 PG 数组拆开
CREATE TABLE IF NOT EXISTS bt_setting (
    key        varchar(64) PRIMARY KEY,
    value      text        NOT NULL DEFAULT '{}',
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 批量设置里没有独立列的项写进 settings(合并写入)，顾客端/商户端/配送员端按 key 读取
ALTER TABLE bt_store      ADD COLUMN IF NOT EXISTS settings jsonb NOT NULL DEFAULT '{}';
ALTER TABLE bt_deliveryer ADD COLUMN IF NOT EXISTS settings jsonb NOT NULL DEFAULT '{}';
