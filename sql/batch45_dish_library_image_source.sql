-- 菜品库图片来源（2026-11-21）：每张图记下出处（图库链接和作者、批量导入的文件名、自己拍的等），以后有人问能拿出来
-- 可以重复执行
BEGIN;
SET ROLE daemon;
ALTER TABLE qd_dish_library ADD COLUMN IF NOT EXISTS image_source varchar(255) NOT NULL DEFAULT '';
COMMIT;
