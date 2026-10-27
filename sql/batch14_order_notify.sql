-- 第十四步：订单变化实时通知（配送端 WebSocket 推送用）  2026-10-26
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch14_order_notify.sql
-- qd_order 新增、状态或配送员变化时 pg_notify('qd_order_event', JSON)，配送端推送服务(../delivery/tools/ws_server.php) LISTEN 后推给在线配送员
-- 不管是顾客付款、打印机自动接单、后台指派/改派/取消，还是配送员抢单/取餐/送达，都会触发，各系统不用改代码
-- 负载只有 id 和状态：{"id":订单id,"s":新状态,"d":新配送员,"os":旧状态,"od":旧配送员}，新增时 os、od 为 null
CREATE OR REPLACE FUNCTION qd_order_notify() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' OR NEW.status IS DISTINCT FROM OLD.status OR NEW.deliveryer_id IS DISTINCT FROM OLD.deliveryer_id THEN
        PERFORM pg_notify('qd_order_event', json_build_object(
            'id', NEW.id, 's', NEW.status, 'd', NEW.deliveryer_id,
            'os', CASE WHEN TG_OP = 'UPDATE' THEN OLD.status END,
            'od', CASE WHEN TG_OP = 'UPDATE' THEN OLD.deliveryer_id END
        )::text);
    END IF;
    RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS qd_order_notify ON qd_order;
CREATE TRIGGER qd_order_notify AFTER INSERT OR UPDATE ON qd_order FOR EACH ROW EXECUTE FUNCTION qd_order_notify();
