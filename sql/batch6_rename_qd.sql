-- 第六步：后台表前缀 bt_ 改为 qd_(与顾客端 api 同前缀)  2026-10-23
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch6_rename_qd.sql
-- 只改名不动数据；serial 列的默认值按 OID 引用序列，改名后自增不受影响
-- 跳过 bt_order 及其序列/索引：顾客端已有 qd_order，订单模块改造为直接使用 qd_order 后再处理 bt_order
DO $$
DECLARE r record;
BEGIN
    FOR r IN SELECT c.relname, c.relkind FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             LEFT JOIN pg_index i ON i.indexrelid = c.oid
             WHERE n.nspname = 'public' AND c.relname LIKE 'bt\_%' AND c.relkind IN ('r','S','i')
               AND c.relname NOT IN ('bt_order','bt_order_id_seq')
               AND (i.indrelid IS NULL OR i.indrelid <> 'public.bt_order'::regclass)
             ORDER BY c.relkind DESC   -- 先表(r)，再序列(S)，最后索引(i)
    LOOP
        EXECUTE format('ALTER %s %I RENAME TO %I',
            CASE r.relkind WHEN 'r' THEN 'TABLE' WHEN 'S' THEN 'SEQUENCE' ELSE 'INDEX' END,
            r.relname, 'qd_' || substr(r.relname, 4));
    END LOOP;
END $$;
