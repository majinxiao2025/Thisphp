<?php
/**
 * 订单详情：明细、金额、配送信息、操作记录；待接单可接单/拒单；顾客申请退款时可同意/拒绝
 * 2026-10-25
 */
$o = $this->data->o; $s = (int)$o->status;
//堂食单（2026-11-20）：显示桌号，没有配送
$dine = ($o->type ?? '') === 'dinein';
//顾客手机号完整显示，点了直接拨打（商户 App 把 tel: 交给系统拨号）
$tel = fn($p) => ($p = preg_replace('/[^\d+]/','',(string)$p)) === '' ? '' : '<a href="tel:'.h($p).'">'.h($p).'</a>';
$t = fn($v) => $v ? substr((string)$v,5,11) : '';
?>
<div class="card">
    <div class="order-head">
        <b class="serial">#<?=h($o->serial_no ?: $o->id)?></b>
        <?php if($dine): ?><span class="tag">堂食 <?=h($o->table_no)?></span><?php elseif((int)($o->take_type ?? 1)===2): ?><span class="tag">到店自取</span><?php endif; ?>
        <span class="status s<?=h($s)?>"><?=h($s===2 && (int)$o->deliveryer_id>0 ? '待取货' : ($this->data->statusText[$s] ?? $s))?></span>
    </div>
    <?php if((int)$o->refund_status>0): ?><p class="notice" style="margin:8px 0 0"><?=h($this->data->refundText[(int)$o->refund_status])?> ¥<?=h($this->yuan($o->refund_amount))?><?=$o->refund_reason!==''?'（'.h($o->refund_reason).'）':''?></p><?php endif; ?>
    <?php if((int)$o->is_remind===1): ?><p class="notice" style="margin:8px 0 0">顾客在催单，请尽快出餐</p><?php endif; ?>
</div>
<div class="card">
    <h2>菜品</h2>
    <?php foreach ($this->data->items as $i): ?>
        <div class="line"><span><?=h($i->name)?><?=($i->spec ?? '')!=='' ? ' <span class="muted">('.h($i->spec).')</span>' : ''?> <span class="muted">x<?=h($i->count)?></span><?php $ct = cls_order::comboText($i->combo ?? ''); if($ct !== ''): ?><br><span class="muted small">套餐：<?=h($ct)?></span><?php endif; ?></span><span>¥<?=h($this->yuan($i->price * $i->count))?></span></div>
    <?php endforeach; ?>
    <div class="line muted"><span>菜品合计</span><span>¥<?=h($this->yuan($o->items_total))?></span></div>
    <?php if((int)($o->box_fee ?? 0)): ?><div class="line muted"><span>餐盒费</span><span>¥<?=h($this->yuan($o->box_fee))?></span></div><?php endif; ?>
    <?php if(!$dine && (int)($o->take_type ?? 1)!==2): ?><div class="line muted"><span>配送费</span><span>¥<?=h($this->yuan($o->delivery_fee))?></span></div><?php endif; ?>
    <?php if((int)($o->reduce_amount ?? 0)): ?><div class="line muted"><span>满减（本店出）</span><span>-¥<?=h($this->yuan($o->reduce_amount))?></span></div><?php endif; ?>
    <?php if((int)($o->coupon_amount ?? 0)): ?><div class="line muted"><span>红包（本店出）</span><span>-¥<?=h($this->yuan($o->coupon_amount))?></span></div><?php endif; ?>
    <div class="line"><b>实付</b><b class="price">¥<?=h($this->yuan($o->pay_total))?></b></div>
    <?php if($o->remark !== ''): ?><div class="order-remark">备注：<?=h($o->remark)?></div><?php endif; ?>
</div>
<?php if($dine): ?>
<div class="card">
    <h2>堂食</h2>
    <div class="line"><span class="muted">桌号</span><b><?=h($o->table_no)?></b></div>
    <?php if((int)$o->serial_no): ?><div class="line"><span class="muted">流水号</span><span>#<?=h($o->serial_no)?></span></div><?php endif; ?>
    <?php if(($o->contact_phone ?? '') !== ''): ?><div class="line"><span class="muted">顾客</span><span><?=h($o->contact_name)?> <?=$tel($o->contact_phone)?></span></div><?php endif; ?>
</div>
<?php elseif((int)($o->take_type ?? 1)===2): ?>
<div class="card">
    <h2>到店自取</h2>
    <div class="line"><span class="muted">取餐号</span><b>#<?=h($o->serial_no)?></b></div>
    <div class="line"><span class="muted">取餐时间</span><span><?=$o->delivery_time==='now'?'尽快备餐':'预约 '.h($this->deliveryText($o))?></span></div>
    <div class="line"><span class="muted">取餐人</span><span><?=h($o->contact_name)?> <?=$tel($o->contact_phone)?></span></div>
</div>
<?php else: ?>
<div class="card">
    <h2>配送</h2>
    <div class="line"><span class="muted">送达时间</span><span><?=$o->delivery_time==='now'?'尽快送达':'预约 '.h($this->deliveryText($o))?></span></div>
    <div class="line"><span class="muted">地址</span><span><?=h($o->building_name)?><?=(int)$o->floor > 0 ? ' '.h($o->floor).'楼 '.h($o->room) : ''?></span></div>
    <div class="line"><span class="muted">顾客</span><span><?=h($o->contact_name)?> <?=$tel($o->contact_phone)?></span></div>
    <div class="line"><span class="muted">配送员</span><span><?=$o->deliveryer_name ? h($o->deliveryer_name).' <a href="tel:'.h($o->deliveryer_mobile).'">'.h($o->deliveryer_mobile).'</a>' : '<span class="muted">未指派</span>'?></span></div>
</div>
<?php endif; ?>
<div class="card">
    <h2>订单信息</h2>
    <div class="line"><span class="muted">订单号</span><span><?=h($o->order_no)?></span></div>
    <div class="line"><span class="muted">付款</span><span><?=h($t($o->paid_at))?></span></div>
    <?php if($o->accepted_at): ?><div class="line"><span class="muted">接单</span><span><?=h($t($o->accepted_at))?></span></div><?php endif; ?>
    <?php if($o->picked_at): ?><div class="line"><span class="muted">取货</span><span><?=h($t($o->picked_at))?></span></div><?php endif; ?>
    <?php if($o->finished_at): ?><div class="line"><span class="muted">完成</span><span><?=h($t($o->finished_at))?></span></div><?php endif; ?>
    <?php if($o->canceled_at): ?><div class="line"><span class="muted">取消</span><span><?=h($t($o->canceled_at))?></span></div><?php endif; ?>
</div>
<?php if($this->data->logs): ?>
<div class="card">
    <h2>操作记录</h2>
    <?php foreach ($this->data->logs as $l): ?>
        <div class="log"><span><?=h($l->content)?></span><span class="muted small"><?=h($l->operator)?> · <?=h($t($l->created_at))?></span></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if((int)$o->refund_status===1): ?>
<div class="card">
    <h2>顾客申请退款 <b class="price">¥<?=h($this->yuan($o->refund_amount))?></b></h2>
    <p>原因：<?=h($o->refund_reason ?: '-')?></p>
    <?php $ri = is_array($o->refund_items ?? null) ? $o->refund_items : []; if($ri): ?>
        <p>只退：<?=h(implode('、',array_map(fn($i)=>$i->name.(($i->spec ?? '')!==''?'('.$i->spec.')':'').' x'.$i->count,$ri)))?>（满减、红包按比例扣除，不退配送费）</p>
    <?php endif; ?>
    <?php $rimg = is_array($o->refund_images ?? null) ? $o->refund_images : []; if($rimg): ?>
        <p><?php foreach ($rimg as $u): ?><a href="<?=h($u)?>" target="_blank"><img src="<?=h($u)?>" alt="" loading="lazy" style="width:72px;height:72px;object-fit:cover;border-radius:6px;margin-right:6px"></a><?php endforeach; ?></p>
    <?php endif; ?>
    <?php if((int)$o->is_settled===1): ?><p class="muted small">订单已结算，同意后从本店余额扣回退款金额</p><?php endif; ?>
    <?php if($o->auto_refund_left !== null): $left = (int)$o->auto_refund_left; ?><?php $cd = fn($n) => intdiv($n,60).'分'.str_pad((string)($n % 60),2,'0',STR_PAD_LEFT).'秒'; ?>
        <p class="notice"><?php if($left > 0): ?>请在 <b data-countdown="<?=$left?>" data-done="0分00秒"><?=h($cd($left))?></b> 内同意或拒绝，<?php else: ?>已超过 <?=h($this->autoRefundMinutes())?> 分钟没处理，<?php endif; ?>超时没处理系统会自动同意，按申请的 ¥<?=h($this->yuan($o->refund_amount))?> 原路退给顾客<?=(int)$o->is_settled===1?'（从本店余额扣回）':''?></p>
    <?php endif; ?>
    <div class="actions">
        <button class="btn danger" type="button" data-post="/order/refund_reject" data-id="<?=h($o->id)?>" data-prompt="拒绝退款的原因（顾客能看到），订单会照常进行：" data-prompt-value="餐已做好，无法退款">拒绝退款</button>
        <button class="btn primary" type="button" data-post="/order/refund_agree" data-id="<?=h($o->id)?>" data-confirm="确定同意退款 ¥<?=h($this->yuan($o->refund_amount))?>？钱会原路退回顾客">同意退款</button>
    </div>
</div>
<?php endif; ?>
<?php if($s===1): ?>
    <div class="actions">
        <button class="btn danger" type="button" data-post="/order/reject" data-id="<?=h($o->id)?>" data-prompt="拒单原因（会全额退款给顾客）：">拒单</button>
        <button class="btn primary" type="button" data-post="/order/accept" data-id="<?=h($o->id)?>">接单</button>
    </div>
<?php elseif($s===2 && $dine): ?>
    <div class="actions">
        <button class="btn primary" type="button" data-post="/order/served" data-id="<?=h($o->id)?>" data-confirm="确认桌号 <?=h($o->table_no)?> 的菜已经上齐？">已上餐，完成订单</button>
    </div>
<?php elseif($s===2 && (int)($o->take_type ?? 1)===2): ?>
    <div class="actions">
        <button class="btn primary" type="button" data-post="/order/picked_up" data-id="<?=h($o->id)?>" data-confirm="确认取餐号 #<?=h($o->serial_no)?> 的顾客已取餐？">顾客已取餐</button>
    </div>
<?php elseif($s===2 && (int)($o->take_type ?? 1)!==2): //已出餐（2026-11-18）：通知配送员来取，点过后显示出餐时间 ?>
    <div class="actions">
        <?php if(empty($o->meal_ready_at)): ?>
        <button class="btn primary" type="button" data-post="/order/ready" data-id="<?=h($o->id)?>">已出餐，通知配送员取餐</button>
        <?php else: ?>
        <span class="muted">已出餐 <?=h(substr((string)$o->meal_ready_at,11,5))?><?=(int)$o->deliveryer_id>0?'，已通知配送员':'，等配送员接单'?></span>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php $ps = $this->data->printers; //打印小票（2026-11-28）：缺纸、小票弄丢时补打一张，不改订单状态 ?>
<div class="actions">
    <?php if(!$ps): ?>
        <a class="btn" href="/printer">打印小票（先添加打印机）</a>
    <?php else: foreach ($ps as $p): ?>
        <button class="btn" type="button" data-post="/order/reprint" data-id="<?=h($o->id)?>" data-printer_id="<?=h($p->id)?>" data-stay><?=count($ps) > 1 ? '打印到 '.h($p->name !== '' ? $p->name : $p->sn) : '打印小票'?></button>
    <?php endforeach; endif; ?>
</div>
