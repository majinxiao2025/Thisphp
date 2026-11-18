<?php
/**
 * 营业统计（口径见 clr_account::stat()）2026-11-18
 */
$t = $this->data->total;
$yuan = fn($fen) => number_format((int)$fen / 100,2,'.','');
$this->view('common/range');
?>
<div class="card">
    <h2><?=h($this->data->start === $this->data->end ? $this->data->start : $this->data->start.' 至 '.$this->data->end)?></h2>
    <div class="stats stat-grid">
        <?php $q = '&start='.$this->data->start.'&end='.$this->data->end; //点订单数、取消的单进订单页，只看这几天付款的（2026-11-18） ?>
        <a href="/order?t=all<?=h($q)?>"><b><?=(int)$t->orders?></b><span>订单数 ›</span></a>
        <div><b><?=h($yuan($t->turnover))?></b><span>营业额(元)</span></div>
        <div><b><?=h($yuan($t->income))?></b><span>已到账(元)</span></div>
        <div><b><?=h($yuan($t->refund))?></b><span>退款(元)</span></div>
        <a href="/order?t=cancel<?=h($q)?>"><b><?=(int)$t->canceled?></b><span>取消的单 ›</span></a>
        <div><b><?=(int)$t->doing?></b><span>还没完成</span></div>
    </div>
    <p class="muted small">营业额 = 顾客实付 - 配送费 - 已退款（配送费归配送员，取消的单不算），和首页「今日营业额」一样。已到账 = 订单完成后扣掉平台抽成、进了余额的钱；还没完成的单要等完成才到账。按付款时间统计。</p>
</div>
<?php if($this->data->days): ?>
<div class="card">
    <h2>每日明细</h2>
    <div class="day-table">
        <div class="day-row day-head"><span>日期</span><span>订单</span><span>营业额</span><span>已到账</span><span>退款</span></div>
        <?php foreach ($this->data->days as $d): ?>
            <a class="day-row" href="/order?t=all&start=<?=h($d->day)?>&end=<?=h($d->day)?>"><span><?=h(substr($d->day,5))?> ›</span><span><?=(int)$d->orders?></span><span><?=h($yuan($d->turnover))?></span><span><?=h($yuan($d->income))?></span><span><?=(int)$d->refund ? h($yuan($d->refund)) : '-'?></span></a>
        <?php endforeach; ?>
    </div>
</div>
<?php else: ?>
<div class="cells"><div class="empty">这段时间没有订单</div></div>
<?php endif; ?>
<div class="cells">
    <a class="cell" href="/account/log"><span class="grow">账户明细<br><span class="muted small">余额的每一笔进出</span></span><span class="arrow">›</span></a>
</div>
