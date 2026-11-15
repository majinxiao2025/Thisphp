-- 已删除商户（qd_store.deleted_at 不为空）的打印机停用：qd_printer.status 2 = 商户已删除、自动停用（不删除打印机）
-- 以后在代理后台删除商户时自动停用、从回收站恢复时改回启用，见 controller/clr_merchant.php 的 del() / restore()
-- 打印、查在线状态、商家休息中的判断都只看 status=1，所以 2 和 0 一样不出单；监控大屏把 2 灰色列出来标「已停用」
-- #12（74X4BDKYYP1C54B，挂在已删除的旺角人家下）是平时测小票用的测试打印机，保持启用
-- 可以重复执行
-- 2026-11-15
BEGIN;
SET ROLE daemon;
UPDATE qd_printer p SET status=2, updated_at=now()
  FROM qd_store x WHERE x.id=p.store_id AND x.deleted_at IS NOT NULL AND p.status=1 AND p.id<>12;
COMMIT;
