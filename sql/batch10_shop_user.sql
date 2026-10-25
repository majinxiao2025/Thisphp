-- 第十步：商户后台(shop_admin，shop.qindian.link)登录账号  2026-10-25
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch10_shop_user.sql
-- 账号由代理后台「商户 → 商户后台账号」开通；一家店可以有多个账号(老板、店员)，都能管理本店资料和菜品
CREATE TABLE IF NOT EXISTS qd_shop_user (
    id            serial       PRIMARY KEY,
    shop_id       int          NOT NULL REFERENCES qd_shop (id),
    phone         varchar(11)  NOT NULL UNIQUE,         -- 登录账号
    password      varchar(255) NOT NULL,                -- password_hash()；改密码后已登录的会话失效
    name          varchar(20)  NOT NULL DEFAULT '',     -- 称呼，如 老板、店员小王
    status        smallint     NOT NULL DEFAULT 1,      -- 1 正常 0 停用
    last_login_at timestamptz,
    last_login_ip varchar(45)  NOT NULL DEFAULT '',
    created_at    timestamptz  NOT NULL DEFAULT now(),
    updated_at    timestamptz  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_shop_user_shop_id_idx ON qd_shop_user (shop_id);
