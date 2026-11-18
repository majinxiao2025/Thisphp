<?php
/**
 * 按真实订单统计月售（2026-11-18）：商户月售 = 近 30 天已完成的订单数，菜品月售 = 近 30 天已完成订单里这道菜卖出的份数
 * 只算新程序上线（2026-11-01）之后的订单；原站导入的月售已在 sql/batch38_clear_old_data.sql 清零
 * 小程序首页、菜单显示的「月售」读 qd_shop.monthly_sales、qd_dish.monthly_sales（商户关了「销量显示」的不显示）
 * 用 daemon 用户的 crontab 每小时跑一次：
 *   5 * * * * php /www/qindian/global_admin/tools/calc_monthly_sales.php >> /tmp/qindian_monthly_sales.log 2>&1
 */
if(PHP_SAPI !== 'cli'){
    exit;
}
chdir(dirname(__DIR__));
$GLOBALS['config'] = require 'config.php';
require 'class/cls_postgresql.php';

$db = new cls_postgresql();
$since = "greatest(now() - interval '30 days','2026-11-01'::timestamptz)";
$db->query('BEGIN');
//只改有变化的行，免得每小时把所有行都写一遍
$shops = $db->query("update qd_shop s set monthly_sales = coalesce(t.n,0)
    from qd_shop s2 left join (select shop_id,count(*) as n from qd_order where status=4 and finished_at >= $since group by shop_id) t on t.shop_id=s2.id
    where s.id=s2.id and s.monthly_sales is distinct from coalesce(t.n,0)");
$dishes = $db->query("update qd_dish d set monthly_sales = coalesce(t.n,0)
    from qd_dish d2 left join (select i.dish_id,sum(i.count) as n from qd_order_item i join qd_order o on o.id=i.order_id
        where o.status=4 and o.finished_at >= $since group by i.dish_id) t on t.dish_id=d2.id
    where d.id=d2.id and d.monthly_sales is distinct from coalesce(t.n,0)");
if(!$shops || !$dishes){
    $db->query('ROLLBACK');
    echo date('Y-m-d H:i:s')." 月售统计失败\n";
    exit(1);
}
$db->query('COMMIT');
$a = pg_affected_rows($shops);
$b = pg_affected_rows($dishes);
if($a || $b){
    echo date('Y-m-d H:i:s')." 月售更新：商户 $a 家，菜品 $b 道\n";
}
