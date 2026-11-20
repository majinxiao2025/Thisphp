<?php
/**
 * 首页：本店概况
 * 2026-10-25
 */
$u = $this->data->user; $s = $this->data->shop; $st = $this->data->stat;
$missing = array_keys(array_filter(['营业执照'=>$s->license_img,'餐饮许可证'=>$s->food_license_img,'健康证'=>$s->health_cert_img],fn($v)=>$v===''));
$expired = array_keys(array_filter(['餐饮许可证'=>$s->food_license_end,'健康证'=>$s->health_cert_end],fn($d)=>$d && $d < date('Y-m-d', strtotime('+30 days'))));
?>
<div class="card">
    <div class="shop-head">
        <?php if($u->shop->logo): ?><img src="<?=h($u->shop->logo)?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
        <div class="grow" style="flex:1;min-width:0">
            <div class="name"><?=h($u->shop->name)?></div>
            <div class="muted small">营业时间 <?=h($s->open_time)?> - <?=h($s->close_time)?></div>
        </div>
    </div>
</div>
<div class="cells">
    <label class="cell">
        <span class="grow"><b>营业状态</b><br><span class="muted small">关闭后顾客只能预约营业时段内送达</span></span>
        <input class="switch" type="checkbox" data-toggle="/shop/toggle" data-id="0" data-field="is_open" <?=$u->shop->is_open===1?'checked':''?> aria-label="营业中">
    </label>
</div>
<?php if($missing): ?><div class="notice">资质还没上传：<?=h(implode('、',$missing))?>，<a href="/shop#quals">去上传</a></div><?php endif; ?>
<?php if($expired): ?><div class="notice"><?=h(implode('、',$expired))?> 已过期或 30 天内到期，请及时更新，<a href="/shop#quals">去更新</a></div><?php endif; ?>
<?php $od = $this->data->orders; ?>
<?php if((int)$od->new > 0): ?><a class="notice" href="/order?t=new" style="display:block">有 <?=h($od->new)?> 个订单待接单，点这里处理 ›</a><?php endif; ?>
<?php if((int)$od->refund > 0): ?><a class="notice" href="/order?t=refund" style="display:block">有 <?=h($od->refund)?> 个退款申请待处理<?=$this->data->refundMinutes > 0 ? '，顾客申请后 '.h($this->data->refundMinutes).' 分钟内没处理系统会自动同意退款' : ''?>，点这里处理 ›</a><?php endif; ?>
<div class="card">
    <h2>今日订单</h2>
    <div class="stats">
        <a href="/order?t=new"><b><?=h($od->new)?></b><span>待接单</span></a>
        <a href="/order?t=all"><b><?=h($od->today)?></b><span>今日订单</span></a>
        <a href="/order?t=all"><b><?=h($this->yuan($od->turnover))?></b><span>今日营业额(元)</span></a>
    </div>
</div>
<div class="card">
    <h2>菜品</h2>
    <div class="stats">
        <a href="/dish?status=1"><b><?=h($st->dish_on)?></b><span>在售</span></a>
        <a href="/dish?status=0"><b><?=h($st->dish_off)?></b><span>已下架</span></a>
        <a href="/dish/category"><b><?=h($st->cate_num)?></b><span>分类</span></a>
    </div>
    <?php if((int)$st->no_image > 0): ?><p class="muted small" style="margin:10px 0 0">有 <?=h($st->no_image)?> 个在售菜品还没有图片，有图的菜品更容易被点</p><?php endif; ?>
</div>
<div class="cells">
    <a class="cell" href="/dish/edit"><span class="grow">添加菜品</span><span class="arrow">›</span></a>
    <a class="cell" href="/dish/category"><span class="grow">分类管理</span><span class="arrow">›</span></a>
    <a class="cell" href="/shop"><span class="grow">店铺资料</span><span class="arrow">›</span></a>
    <a class="cell" href="/printer"><span class="grow">打印机</span><span class="arrow">›</span></a>
    <?php if($this->data->dinein): ?><a class="cell" href="/table"><span class="grow">桌台与桌码 <span class="muted small">堂食扫码点餐</span></span><span class="arrow">›</span></a><?php endif; ?>
    <a class="cell" href="/coupon"><span class="grow">本店红包</span><span class="arrow">›</span></a>
</div>
