-- 第十一步：配送端(delivery，手机网页)登录密码  2026-10-25
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch11_deliveryer_password.sql
-- 配送员用手机号 + 密码登录配送端；密码在代理后台「配送员 → 编辑」里设置，存 password_hash()，空串表示还没开通、不能登录
ALTER TABLE qd_deliveryer ADD COLUMN IF NOT EXISTS password varchar(255) NOT NULL DEFAULT '';
