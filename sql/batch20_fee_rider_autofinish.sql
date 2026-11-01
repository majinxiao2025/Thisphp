-- 1. 配送费归骑手：配送员的「平台给配送员每单支付金额」改为按订单配送费提成 100%（cls_account::split() 没设置时也按这个算）
-- 2. 配送费只在代理后台「应用 → 骑手 → 一单多餐费」设置：商户编辑、账户设置、商户批量设置里不再改配送费
--    一单多餐费启用时同步到 qd_shop.delivery_fee（商户列表、商户后台显示用）；新建商户自动建一条 2.3 元 / 叠加 1 元 / 起始 5 元
-- 3. 外卖订单骑手取餐（配送中）后 60 分钟自动完成（tools/cron_auto_finish.php，从取餐时间起算）
-- 2026-11-01
UPDATE qd_deliveryer SET settings = settings || '{"fee_mode":"delivery_percent","fee_value":"100"}'::jsonb;

CREATE OR REPLACE FUNCTION qd_multi_fee_sync() RETURNS trigger AS $$
BEGIN
    IF NEW.status = 1 THEN
        UPDATE qd_shop SET delivery_fee = round(NEW.base_fee * 100) WHERE id = NEW.store_id AND delivery_fee <> round(NEW.base_fee * 100);
    END IF;
    RETURN NEW;
END $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS qd_multi_fee_sync ON qd_multi_fee;
CREATE TRIGGER qd_multi_fee_sync AFTER INSERT OR UPDATE ON qd_multi_fee FOR EACH ROW EXECUTE FUNCTION qd_multi_fee_sync();

CREATE OR REPLACE FUNCTION qd_shop_default_multi_fee() RETURNS trigger AS $$
BEGIN
    INSERT INTO qd_multi_fee (store_id, base_fee, extra_fee, start_price, status) VALUES (NEW.id, 2.3, 1, 5, 1) ON CONFLICT (store_id) DO NOTHING;
    RETURN NEW;
END $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS qd_shop_default_multi_fee ON qd_shop;
CREATE TRIGGER qd_shop_default_multi_fee AFTER INSERT ON qd_shop FOR EACH ROW EXECUTE FUNCTION qd_shop_default_multi_fee();

INSERT INTO qd_setting (key, value) VALUES ('order', '{"takeout_auto_finish":"60","auto_finish_unmade":"0"}')
ON CONFLICT (key) DO UPDATE SET value = (qd_setting.value::jsonb || '{"takeout_auto_finish":"60","auto_finish_unmade":"0"}'::jsonb)::text, updated_at = now();
