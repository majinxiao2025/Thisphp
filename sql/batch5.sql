-- 第五批：剩余应用插件  2026-10-23
-- 执行：psql -h localhost -U daemon -d btba -f sql/batch5.sql（需先执行 batch1~4）
-- 字段与 class/cls_plugin.php 的声明一一对应；设置类插件存 qd_setting

-- 资质巡检用的健康证
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS health_cert_img varchar(255) NOT NULL DEFAULT '';
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS health_cert_end date;

CREATE TABLE IF NOT EXISTS qd_vote_activity (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    daily_votes int NOT NULL DEFAULT 1,
    virtual_votes int NOT NULL DEFAULT 0,
    virtual_popularity int NOT NULL DEFAULT 0,
    start_at timestamptz,
    end_at timestamptz,
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_group (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_player (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    group_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    number varchar(20) NOT NULL DEFAULT '',
    avatar varchar(500) NOT NULL DEFAULT '',
    photo varchar(500) NOT NULL DEFAULT '',
    video varchar(500) NOT NULL DEFAULT '',
    audio varchar(500) NOT NULL DEFAULT '',
    college varchar(50) NOT NULL DEFAULT '',
    votes int NOT NULL DEFAULT 0,
    popularity int NOT NULL DEFAULT 0,
    is_show smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_gift (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    image varchar(500) NOT NULL DEFAULT '',
    price numeric(10,2) NOT NULL DEFAULT 0,
    votes int NOT NULL DEFAULT 1,
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_sponsor (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    logo varchar(500) NOT NULL DEFAULT '',
    link varchar(500) NOT NULL DEFAULT '',
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_banner (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    image varchar(500) NOT NULL DEFAULT '',
    link varchar(500) NOT NULL DEFAULT '',
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_vote_order (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    player_id int NOT NULL DEFAULT 0,
    gift_id int NOT NULL DEFAULT 0,
    mobile varchar(20) NOT NULL DEFAULT '',
    num int NOT NULL DEFAULT 1,
    amount numeric(10,2) NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_draw_activity (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    sponsor_name varchar(50) NOT NULL DEFAULT '',
    sponsor_cover varchar(500) NOT NULL DEFAULT '',
    draw_type varchar(10) NOT NULL DEFAULT 'time',
    draw_at timestamptz,
    min_people int NOT NULL DEFAULT 0,
    detail text NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    drawn smallint NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_draw_prize (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    prize_type varchar(10) NOT NULL DEFAULT 'goods',
    title varchar(100) NOT NULL DEFAULT '',
    num int NOT NULL DEFAULT 1,
    remain int NOT NULL DEFAULT 1,
    receive_way varchar(10) NOT NULL DEFAULT 'express',
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_draw_record (
    id serial PRIMARY KEY,
    activity_id int NOT NULL DEFAULT 0,
    prize_id int NOT NULL DEFAULT 0,
    mobile varchar(20) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_jielong (
    id serial PRIMARY KEY,
    store_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    start_at timestamptz,
    end_at timestamptz,
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_follow_template (
    id serial PRIMARY KEY,
    title varchar(50) NOT NULL DEFAULT '',
    template_id varchar(64) NOT NULL DEFAULT '',
    type varchar(10) NOT NULL DEFAULT 'order',
    link varchar(500) NOT NULL DEFAULT '',
    subscribers int NOT NULL DEFAULT 0,
    last_sent_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_follow_record (
    id serial PRIMARY KEY,
    template_id int NOT NULL DEFAULT 0,
    mobile varchar(20) NOT NULL DEFAULT '',
    content varchar(500) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_store_reward (
    id serial PRIMARY KEY,
    store_id int NOT NULL DEFAULT 0,
    reward_type varchar(10) NOT NULL DEFAULT 'per_order',
    deliveryer_id int NOT NULL DEFAULT 0,
    start_date date,
    cycle varchar(10) NOT NULL DEFAULT 'day',
    amount numeric(10,2) NOT NULL DEFAULT 0,
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_store_ad (
    id serial PRIMARY KEY,
    image varchar(500) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    is_random smallint NOT NULL DEFAULT 0,
    position int NOT NULL DEFAULT 0,
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tc_category (
    id serial PRIMARY KEY,
    parent_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    image varchar(500) NOT NULL DEFAULT '',
    description varchar(255) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tc_slide (
    id serial PRIMARY KEY,
    image varchar(500) NOT NULL DEFAULT '',
    link varchar(500) NOT NULL DEFAULT '',
    sort int NOT NULL DEFAULT 0,
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tc_post (
    id serial PRIMARY KEY,
    category_id int NOT NULL DEFAULT 0,
    nickname varchar(50) NOT NULL DEFAULT '',
    mobile varchar(20) NOT NULL DEFAULT '',
    content text NOT NULL DEFAULT '',
    images text[] NOT NULL DEFAULT '{}',
    status smallint NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tc_comment (
    id serial PRIMARY KEY,
    post_id int NOT NULL DEFAULT 0,
    nickname varchar(50) NOT NULL DEFAULT '',
    content varchar(500) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tc_complaint (
    id serial PRIMARY KEY,
    post_id int NOT NULL DEFAULT 0,
    mobile varchar(20) NOT NULL DEFAULT '',
    reason varchar(255) NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_form_submit (
    id serial PRIMARY KEY,
    title varchar(100) NOT NULL DEFAULT '',
    uid int NOT NULL DEFAULT 0,
    nickname varchar(50) NOT NULL DEFAULT '',
    avatar varchar(500) NOT NULL DEFAULT '',
    content text NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_purchase_price (
    id serial PRIMARY KEY,
    store_id int NOT NULL DEFAULT 0,
    goods_id int NOT NULL DEFAULT 0,
    base_price numeric(10,2) NOT NULL DEFAULT 0,
    rebate_rate numeric(5,2) NOT NULL DEFAULT 0,
    split_mch varchar(64) NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_recharge_rule (
    id serial PRIMARY KEY,
    amount numeric(10,2) NOT NULL DEFAULT 0,
    gift numeric(10,2) NOT NULL DEFAULT 0,
    sort int NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_chain_balance (
    id serial PRIMARY KEY,
    mobile varchar(20) NOT NULL DEFAULT '',
    balance numeric(12,2) NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_md_station (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    address varchar(255) NOT NULL DEFAULT '',
    location varchar(50) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_md_route (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    station_ids int[] NOT NULL DEFAULT '{}',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_printer (
    id serial PRIMARY KEY,
    sn varchar(64) NOT NULL DEFAULT '',
    brand varchar(20) NOT NULL DEFAULT 'xinye',
    store_id int NOT NULL DEFAULT 0,
    name varchar(50) NOT NULL DEFAULT '',
    copies int NOT NULL DEFAULT 1,
    printer_key varchar(128) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_lock_board (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    board_id varchar(64) NOT NULL DEFAULT '',
    sim_no varchar(32) NOT NULL DEFAULT '',
    device_no varchar(64) NOT NULL DEFAULT '',
    rider_reward numeric(10,2) NOT NULL DEFAULT 0,
    home_image varchar(500) NOT NULL DEFAULT '',
    scan_bg varchar(500) NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_lock_channel (
    id serial PRIMARY KEY,
    board_id int NOT NULL DEFAULT 0,
    channel_no varchar(20) NOT NULL DEFAULT '',
    status varchar(10) NOT NULL DEFAULT 'free',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_third_lock_board (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    board_id varchar(64) NOT NULL DEFAULT '',
    sim_no varchar(32) NOT NULL DEFAULT '',
    device_no varchar(64) NOT NULL DEFAULT '',
    home_image varchar(500) NOT NULL DEFAULT '',
    scan_bg varchar(500) NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_mealbox (
    id serial PRIMARY KEY,
    name varchar(50) NOT NULL DEFAULT '',
    code varchar(100) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_tray (
    id serial PRIMARY KEY,
    store_id int NOT NULL DEFAULT 0,
    tray_no varchar(20) NOT NULL DEFAULT '',
    status smallint NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS qd_clothes_order (
    id serial PRIMARY KEY,
    order_sn varchar(32) NOT NULL DEFAULT '',
    mobile varchar(20) NOT NULL DEFAULT '',
    pieces int NOT NULL DEFAULT 0,
    type varchar(10) NOT NULL DEFAULT 'normal',
    status varchar(10) NOT NULL DEFAULT 'wait',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS qd_vote_player_activity_idx ON qd_vote_player (activity_id);
CREATE INDEX IF NOT EXISTS qd_tc_post_status_idx ON qd_tc_post (status, id DESC);
CREATE INDEX IF NOT EXISTS qd_lock_channel_board_idx ON qd_lock_channel (board_id);
