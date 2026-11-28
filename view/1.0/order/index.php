<?php
/**
 * 订单列表：页签切换状态；待接单页每 30 秒自动刷新，有新订单时提示
 * 2026-10-25
 */
$t = $this->data->t; $c = $this->data->counts; $dt = $this->data->dates; $dq = $dt['q'] ?? '';
?>
<nav class="cats">
    <?php foreach ($this->data->tabs as $k=>[$label]): ?>
        <a class="<?=$t===$k?'on':''?>" href="/order?t=<?=h($k)?><?=h($dq)?>"><?=h($label)?><?php if($k==='new' && (int)$c->new>0): ?> <b><?=h($c->new)?></b><?php elseif($k==='doing' && (int)$c->doing>0): ?> <?=h($c->doing)?><?php elseif($k==='refund' && (int)$c->refund>0): ?> <b><?=h($c->refund)?></b><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
<?php if($dt): //从营业统计进来：只看这几天付款的订单 ?>
    <div class="notice date-filter"><?=h($dt['start'] === $dt['end'] ? $dt['start'] : $dt['start'].' 至 '.$dt['end'])?> 付款的订单：有效 <?=(int)$dt['sum']->valid?> 单<?=(int)$dt['sum']->canceled ? '，取消 '.(int)$dt['sum']->canceled.' 单' : ''?> <a href="/order?t=<?=h($t)?>">看全部日期 ›</a></div>
<?php endif; ?>
<?php foreach ($this->data->list as $o): $dine = ($o->type ?? '') === 'dinein'; //堂食单（2026-11-20）：显示桌号，没有配送 ?>
    <a class="card order" href="/order/detail?id=<?=h($o->id)?>">
        <div class="order-head">
            <b class="serial">#<?=h($o->serial_no ?: $o->id)?></b>
            <span class="muted small"><?=h(substr((string)$o->paid_at,5,11))?> 付款</span>
            <?php if($dine): ?><span class="tag">堂食 <?=h($o->table_no)?></span><?php elseif((int)($o->take_type ?? 1)===2): ?><span class="tag">到店自取</span><?php endif; ?>
            <span class="status s<?=h($o->status)?>"><?=h((int)$o->status===2 && (int)$o->deliveryer_id>0 ? '待取货' : ($this->data->statusText[(int)$o->status] ?? $o->status))?><?=(int)$o->refund_status>0?' · '.h($this->data->refundText[(int)$o->refund_status]):''?></span>
        </div>
        <div class="order-items">
            <?php foreach ($o->items as $i): ?><div><span><?=h($i->name)?><?=($i->spec ?? '')!=='' ? ' <span class="muted">('.h($i->spec).')</span>' : ''?><?php $ct = cls_order::comboText($i->combo ?? ''); if($ct !== ''): ?> <span class="muted">[<?=h($ct)?>]</span><?php endif; ?></span><span class="muted">x<?=h($i->count)?></span></div><?php endforeach; ?>
        </div>
        <?php if($o->remark !== ''): ?><div class="order-remark">备注：<?=h($o->remark)?></div><?php endif; ?>
        <div class="order-foot">
            <span class="muted small"><?php if($dine): ?>堂食 · 桌号 <b><?=h($o->table_no)?></b><?php elseif((int)($o->take_type ?? 1)===2): ?>到店自取 · <?=h($o->contact_name)?> · <?=$o->delivery_time==='now'?'尽快备餐':'预约 '.h($this->deliveryText($o)).' 取餐'?><?php else: ?><?=h($o->building_name)?><?=(int)$o->floor > 0 ? ' '.h($o->floor).'楼 '.h($o->room) : ''?> · <?=$o->delivery_time==='now'?'尽快送达':'预约 '.h($this->deliveryText($o))?><?php endif; ?><?=(int)$o->is_remind===1?' · <span class="danger">顾客催单</span>':''?><?=!empty($o->meal_ready_at)?' · 已出餐 '.h(substr((string)$o->meal_ready_at,11,5)):''?><?php if($o->auto_refund_left !== null): $left = (int)$o->auto_refund_left; ?> · <span class="danger"><?php if($left > 0): ?><span data-countdown="<?=$left?>" data-done="0分00秒"><?=h(intdiv($left,60).'分'.str_pad((string)($left % 60),2,'0',STR_PAD_LEFT).'秒')?></span>后自动退款<?php else: ?>马上自动退款<?php endif; ?></span><?php endif; ?></span>
            <b class="price">¥<?=h($this->yuan($o->pay_total))?></b>
        </div>
    </a>
    <?php
    //打印小票（2026-11-28）：店里一台打印机直接补打，多台到详情页选；和状态按钮放在同一行最左边
    $ps = $this->data->printers;
    $print = !$ps ? '' : (count($ps) === 1
        ? '<button class="btn sm print" type="button" data-post="/order/reprint" data-id="'.h($o->id).'" data-printer_id="'.h($ps[0]->id).'" data-stay>打印小票</button>'
        : '<a class="btn sm print" href="/order/detail?id='.h($o->id).'">打印小票</a>');
    ?>
    <?php if((int)$o->status===1): ?>
        <div class="order-actions">
            <?=$print?>
            <button class="btn sm danger" type="button" data-post="/order/reject" data-id="<?=h($o->id)?>" data-prompt="拒单原因（会全额退款给顾客）：">拒单</button>
            <button class="btn sm primary" type="button" data-post="/order/accept" data-id="<?=h($o->id)?>">接单</button>
        </div>
    <?php elseif((int)$o->status===2 && $dine): ?>
        <div class="order-actions">
            <?=$print?>
            <button class="btn sm primary" type="button" data-post="/order/served" data-id="<?=h($o->id)?>" data-confirm="确认桌号 <?=h($o->table_no)?> 的菜已经上齐？">已上餐</button>
        </div>
    <?php elseif((int)$o->status===2 && (int)($o->take_type ?? 1)===2): ?>
        <div class="order-actions">
            <?=$print?>
            <button class="btn sm primary" type="button" data-post="/order/picked_up" data-id="<?=h($o->id)?>" data-confirm="确认取餐号 #<?=h($o->serial_no)?> 的顾客已取餐？">顾客已取餐</button>
        </div>
    <?php elseif((int)$o->status===2 && (int)($o->take_type ?? 1)!==2 && empty($o->meal_ready_at)): //已出餐（2026-11-18）：通知配送员来取 ?>
        <div class="order-actions">
            <?=$print?>
            <button class="btn sm primary" type="button" data-post="/order/ready" data-id="<?=h($o->id)?>">已出餐</button>
        </div>
    <?php elseif(in_array((int)$o->status,[2,3],true) && $print !== ''): //进行中的单（已出餐、配送中）也能补打；已完成、已取消的到详情页打 ?>
        <div class="order-actions"><?=$print?></div>
    <?php endif; ?>
<?php endforeach; ?>
<?php if(!$this->data->list): ?><div class="cells"><div class="empty"><?=$t==='new'?'暂无待接单的订单，页面会自动刷新':'暂无订单'?></div></div><?php endif; ?>
<ul class="pager"><?=$this->page('t='.$t.$dq)?></ul>
<?php if(!$dt && ($t==='new' || ($t==='all' && !get('page')))): //「全部」是默认页（2026-11-18），第一页也自动刷新，新订单能看到 ?>
<script>
//待接单页、全部的第一页：30 秒刷新一次(正在输入拒单原因等弹窗时不会打断，因为 prompt 会阻塞)；标题显示待接单数
(function(){
    var n = <?=(int)$c->new?>;
    if (n > 0) document.title = '(' + n + ') ' + document.title;
    setTimeout(function(){ if (!document.hidden) location.reload(); else document.addEventListener('visibilitychange', function(){ location.reload(); }, {once:true}); }, 30000);
})();
</script>
<?php endif; ?>
