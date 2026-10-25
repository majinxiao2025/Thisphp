-- 第八步：小程序菜品图、商户 logo 改用缩略图  2026-10-24
-- 执行：sudo -u postgres psql -d qindian -v ON_ERROR_STOP=1 -1 -c "SET ROLE daemon" -f sql/batch8_thumb.sql
-- 然后补齐已有图片的缩略图：sudo -u daemon php tools/make_thumbs.php
-- 缩略图由 cls_thumb 生成（240x240 JPEG，原图名加 _s），后台保存菜品/商户时写入；为空表示外链图片或生成失败，顾客端用原图
ALTER TABLE qd_dish ADD COLUMN IF NOT EXISTS thumb      varchar(255) NOT NULL DEFAULT '';
ALTER TABLE qd_shop ADD COLUMN IF NOT EXISTS logo_thumb varchar(255) NOT NULL DEFAULT '';
