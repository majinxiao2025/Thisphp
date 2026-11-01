<?php
/**
 * 某一天各商户的订单数、完成数、完成营业额，概述页点「今日订单」进来
 * 2026-11-01
 */
$date = $this->data->date; $t = $this->data->total;
$prev = date('Y-m-d',strtotime($date.' -1 day')); $next = date('Y-m-d',strtotime($date.' +1 day'));
?>
<form class="filter card" method="get" action="/index/today">
    <a class="btn sm" href="/index/today?date=<?=h($prev)?>">‹ 前一天</a>
    <input type="date" name="date" value="<?=h($date)?>" onchange="this.form.submit()">
    <?php if($date < date('Y-m-d')): ?><a class="btn sm" href="/index/today?date=<?=h($next)?>">后一天 ›</a><?php endif; ?>
    <a class="small" href="/">返回概述</a>
    <span class="muted small">按下单时间统计；完成营业额 = 已完成订单的实付金额 - 部分退款</span>
</form>
<div class="stats" style="margin-top:16px">
    <div class="stat"><span class="muted">订单数</span><b><?=h($t->num ?? 0)?></b></div>
    <div class="stat"><span class="muted">已完成</span><b><?=h($t->done ?? 0)?></b></div>
    <div class="stat"><span class="muted">已取消</span><b><?=h($t->canceled ?? 0)?></b></div>
    <div class="stat"><span class="muted">完成营业额(元)</span><b><?=h($t->turnover ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">商户收入(元)</span><b><?=h($t->store_income ?? '0.00')?></b></div>
</div>
<div class="card" style="margin-top:16px">
    <h2>各商户 <span class="muted">按完成营业额从高到低</span></h2>
    <div class="table-wrap">
        <table>
            <tr><th>商户</th><th>订单数</th><th>已完成</th><th>已取消</th><th>完成营业额(元)</th><th>商户收入(元)</th><th></th></tr>
            <?php foreach ($this->data->shops as $s): ?>
                <tr>
                    <td><?=h($s->name ?? ((int)$s->shop_id ? '#'.$s->shop_id : '其他（跑腿等）'))?></td>
                    <td><?=h($s->num)?></td>
                    <td><?=h($s->done)?></td>
                    <td><?=h($s->canceled)?></td>
                    <td><b><?=h($s->turnover)?></b></td>
                    <td><?=h($s->store_income)?></td>
                    <td><?php if($this->can('order/takeout')): ?><a class="small" href="/order?store_id=<?=h($s->shop_id)?>&start=<?=h($date)?>&end=<?=h($date)?>&status=4">已完成订单</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->shops): ?><div class="empty">这一天没有订单</div><?php endif; ?>
    </div>
</div>
