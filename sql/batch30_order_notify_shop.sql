-- 订单变化实时通知加上商户需要的信息（商户 App 新订单/退款/催单提醒用，2026-11-15）
-- 在 batch14 的基础上：负载多带 shop（商户 id）、rs/ors（新旧退款状态）、rc/orc（新旧催单次数）；
-- 退款状态、催单次数变化时也通知。配送端推送服务（../delivery/tools/ws_server.php）按 shop 推给在线的商户 App，配送员的推送规则不变
-- 可以重复执行
BEGIN;
SET ROLE daemon;
CREATE OR REPLACE FUNCTION qd_order_notify() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' OR NEW.status IS DISTINCT FROM OLD.status OR NEW.deliveryer_id IS DISTINCT FROM OLD.deliveryer_id
        OR NEW.refund_status IS DISTINCT FROM OLD.refund_status OR NEW.remind_count IS DISTINCT FROM OLD.remind_count THEN
        PERFORM pg_notify('qd_order_event', json_build_object(
            'id', NEW.id, 's', NEW.status, 'd', NEW.deliveryer_id, 'shop', NEW.shop_id,
            'rs', NEW.refund_status, 'rc', NEW.remind_count,
            'os', CASE WHEN TG_OP = 'UPDATE' THEN OLD.status END,
            'od', CASE WHEN TG_OP = 'UPDATE' THEN OLD.deliveryer_id END,
            'ors', CASE WHEN TG_OP = 'UPDATE' THEN OLD.refund_status END,
            'orc', CASE WHEN TG_OP = 'UPDATE' THEN OLD.remind_count END
        )::text);
    END IF;
    RETURN NULL;
END $$;
COMMIT;
