-- 小程序访问记录（用户要求 2026-11-14）：给监控大屏统计打开次数、访问人数、在线人数和最近访问的人
--   kind 1 打开：冷启动进首页时小程序调一次 /coupon/newbie（每次打开只调一次、一定带登录态），在那里记，几秒内开几次就记几次
--   kind 2 进店：每次进菜单页调 /shop/menu 时记（带了 X-Token 的记用户，没带的 user_id=0）
-- 不用发小程序新版本；切到后台再切回来（热启动）首页不重新加载，不算打开
-- 可以重复执行
BEGIN;
SET ROLE daemon;
CREATE TABLE IF NOT EXISTS qd_visit (
    id bigserial PRIMARY KEY,
    user_id integer NOT NULL DEFAULT 0,
    kind smallint NOT NULL,
    shop_id integer NOT NULL DEFAULT 0,
    school_id integer NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_visit_created_idx ON qd_visit (created_at);
CREATE INDEX IF NOT EXISTS qd_visit_user_idx ON qd_visit (user_id, created_at);
COMMIT;
