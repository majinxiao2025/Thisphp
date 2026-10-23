-- 第一批：权限、商户、配送员  2026-10-22
-- 执行：psql -h localhost -U daemon -d btba -f sql/batch1.sql
-- 表名前缀 qd_ 与 cls_postgresql::$tablePre 一致；文本列一律 NOT NULL DEFAULT ''，避免读出 null

-- 角色：perms 存 cls_menu 里的权限 key
CREATE TABLE IF NOT EXISTS qd_role (
    id         serial PRIMARY KEY,
    name       varchar(50)  NOT NULL DEFAULT '',
    status     smallint     NOT NULL DEFAULT 1,          -- 1启用 0禁用
    perms      text[]       NOT NULL DEFAULT '{}',
    created_at timestamptz  NOT NULL DEFAULT now()
);

-- 后台操作员：password 为 password_hash()；is_super=1 不受角色限制
CREATE TABLE IF NOT EXISTS qd_admin (
    id            serial PRIMARY KEY,
    role_id       int          NOT NULL DEFAULT 0,
    realname      varchar(50)  NOT NULL DEFAULT '',
    mobile        varchar(20)  NOT NULL DEFAULT '',
    username      varchar(50)  NOT NULL UNIQUE,
    password      varchar(255) NOT NULL DEFAULT '',
    status        smallint     NOT NULL DEFAULT 1,       -- 1启用 0禁用
    is_super      smallint     NOT NULL DEFAULT 0,
    last_login_at timestamptz,
    last_login_ip varchar(45)  NOT NULL DEFAULT '',
    created_at    timestamptz  NOT NULL DEFAULT now()
);

-- 商圈
CREATE TABLE IF NOT EXISTS qd_circle (
    id         serial PRIMARY KEY,
    name       varchar(50) NOT NULL DEFAULT '',
    sort       int         NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now()
);

-- 商户(门店)：入驻资料、展示开关、账户设置都在这张表
CREATE TABLE IF NOT EXISTS qd_store (
    id               serial PRIMARY KEY,
    name             varchar(100)  NOT NULL DEFAULT '',
    logo             varchar(255)  NOT NULL DEFAULT '',
    address          varchar(255)  NOT NULL DEFAULT '',
    phone            varchar(20)   NOT NULL DEFAULT '',
    circle_id        int           NOT NULL DEFAULT 0,
    salesman         varchar(50)   NOT NULL DEFAULT '',   -- 业务员
    cate_main        varchar(50)   NOT NULL DEFAULT '',   -- 主营品类
    cate_sub         varchar(50)   NOT NULL DEFAULT '',   -- 辅营品类
    tag              varchar(20)   NOT NULL DEFAULT '',   -- 标签：品牌/新店/好评/活动
    -- 审核：0待审核 1通过 2未通过 3已隐藏 4已注销；商户列表只显示 1
    status           smallint      NOT NULL DEFAULT 0,
    applicant        varchar(50)   NOT NULL DEFAULT '',
    applicant_mobile varchar(20)   NOT NULL DEFAULT '',
    audit_remark     varchar(255)  NOT NULL DEFAULT '',
    business_name    varchar(100)  NOT NULL DEFAULT '',   -- 营业执照名
    license_img      varchar(255)  NOT NULL DEFAULT '',   -- 营业执照
    food_license_img varchar(255)  NOT NULL DEFAULT '',   -- 餐饮服务许可证
    food_license_end date,                                -- 餐饮许可到期日
    is_open          smallint      NOT NULL DEFAULT 0,    -- 1营业 0休息
    is_show          smallint      NOT NULL DEFAULT 1,
    show_sales       smallint      NOT NULL DEFAULT 1,
    is_recommend     smallint      NOT NULL DEFAULT 0,
    is_top           smallint      NOT NULL DEFAULT 0,
    is_brand         smallint      NOT NULL DEFAULT 0,
    is_dinein        smallint      NOT NULL DEFAULT 0,    -- 堂食店
    sales            int           NOT NULL DEFAULT 0,
    hot              int           NOT NULL DEFAULT 0,
    sort             int           NOT NULL DEFAULT 0,
    -- 账户
    balance          numeric(12,2) NOT NULL DEFAULT 0,
    delivery_mode    smallint      NOT NULL DEFAULT 1,    -- 1平台配送员 2商家自配送
    delivery_fee     numeric(10,2) NOT NULL DEFAULT 0,    -- 固定配送费
    cash_fee_rate    numeric(5,2)  NOT NULL DEFAULT 0,    -- 提现费率 %
    cash_cycle_days  int           NOT NULL DEFAULT 0,    -- 提现周期(天)
    cash_min         numeric(10,2) NOT NULL DEFAULT 0,    -- 最低提现
    deposit          numeric(12,2) NOT NULL DEFAULT 0,    -- 预存金
    is_split         smallint      NOT NULL DEFAULT 0,    -- 是否分账
    split_account    varchar(50)   NOT NULL DEFAULT '',
    deleted_at       timestamptz,                         -- 非空即在回收站
    created_at       timestamptz   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_store_status_idx ON qd_store (status, deleted_at);

-- 配送组
CREATE TABLE IF NOT EXISTS qd_deliveryer_group (
    id         serial PRIMARY KEY,
    name       varchar(50) NOT NULL DEFAULT '',
    sort       int         NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now()
);

-- 配送员
CREATE TABLE IF NOT EXISTS qd_deliveryer (
    id             serial PRIMARY KEY,
    realname       varchar(50)   NOT NULL DEFAULT '',
    mobile         varchar(20)   NOT NULL DEFAULT '',
    sex            smallint      NOT NULL DEFAULT 0,      -- 1男 2女
    age            int           NOT NULL DEFAULT 0,
    group_id       int           NOT NULL DEFAULT 0,
    balance        numeric(12,2) NOT NULL DEFAULT 0,
    is_audit       smallint      NOT NULL DEFAULT 0,      -- 1已审核
    work_status    smallint      NOT NULL DEFAULT 0,      -- 1接单中 0休息中
    perm_takeout   smallint      NOT NULL DEFAULT 1,      -- 外卖单权限
    perm_errand    smallint      NOT NULL DEFAULT 0,      -- 跑腿单权限
    perm_central   smallint      NOT NULL DEFAULT 0,      -- 集中配送权限
    perm_scan_grab smallint      NOT NULL DEFAULT 0,      -- 扫码抢他人单
    perm_grab      smallint      NOT NULL DEFAULT 1,      -- 抢单
    perm_scan_meal smallint      NOT NULL DEFAULT 0,      -- 扫码出餐
    takeout_limit  int           NOT NULL DEFAULT 0,      -- 外卖同时配送上限，0不限
    errand_limit   int           NOT NULL DEFAULT 0,
    id_card_img    varchar(255)  NOT NULL DEFAULT '',
    sort           int           NOT NULL DEFAULT 0,
    deleted_at     timestamptz,
    created_at     timestamptz   NOT NULL DEFAULT now()
);

-- 提现申请(商户/配送员共用)：申请时已从余额扣除，驳回时退回
CREATE TABLE IF NOT EXISTS qd_cash (
    id           serial PRIMARY KEY,
    owner_type   varchar(20)   NOT NULL,                  -- store | deliveryer
    owner_id     int           NOT NULL,
    amount       numeric(12,2) NOT NULL DEFAULT 0,
    fee          numeric(12,2) NOT NULL DEFAULT 0,
    account_type varchar(20)   NOT NULL DEFAULT '',       -- wechat | alipay | bank
    account_no   varchar(64)   NOT NULL DEFAULT '',
    account_name varchar(50)   NOT NULL DEFAULT '',
    status       smallint      NOT NULL DEFAULT 0,        -- 0待处理 1已打款 2已驳回
    remark       varchar(255)  NOT NULL DEFAULT '',
    handled_at   timestamptz,
    created_at   timestamptz   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_cash_owner_idx ON qd_cash (owner_type, status);

-- 账户明细(商户/配送员共用)
CREATE TABLE IF NOT EXISTS qd_account_log (
    id            serial PRIMARY KEY,
    owner_type    varchar(20)   NOT NULL,
    owner_id      int           NOT NULL,
    amount        numeric(12,2) NOT NULL,                 -- 正数入账 负数出账
    balance_after numeric(12,2) NOT NULL,
    remark        varchar(255)  NOT NULL DEFAULT '',
    created_at    timestamptz   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_account_log_owner_idx ON qd_account_log (owner_type, owner_id);
