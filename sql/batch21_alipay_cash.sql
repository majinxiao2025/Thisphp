-- 提现打款到支付宝：代理后台审核提现时可以直接用支付宝「单笔转账到支付宝账户」打款（cls_alipay），配置在「系统设置 → 支付宝转账」
-- transfer_no 支付宝转账单号，transfer_error 最近一次打款失败的原因
-- 2026-11-02
ALTER TABLE qd_cash ADD COLUMN IF NOT EXISTS transfer_no varchar(64) NOT NULL DEFAULT '';
ALTER TABLE qd_cash ADD COLUMN IF NOT EXISTS transfer_error varchar(255) NOT NULL DEFAULT '';
-- 商户、配送员的支付宝收款账户（在商户后台、配送端「我的」里填），申请提现时写进 qd_cash.account_no / account_name
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS alipay_account varchar(64) NOT NULL DEFAULT '';
ALTER TABLE qd_store ADD COLUMN IF NOT EXISTS alipay_name varchar(50) NOT NULL DEFAULT '';
ALTER TABLE qd_deliveryer ADD COLUMN IF NOT EXISTS alipay_account varchar(64) NOT NULL DEFAULT '';
ALTER TABLE qd_deliveryer ADD COLUMN IF NOT EXISTS alipay_name varchar(50) NOT NULL DEFAULT '';
