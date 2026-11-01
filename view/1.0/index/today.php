<?php
/**
 * 一段日期内各商户的订单数、完成数、完成营业额，概述页点「今日订单」进来
 * 2026-11-01
 */
$start = $this->data->start; $end = $this->data->end; $t = $this->data->total;
$today = date('Y-m-d');
$quick = [
    '今天'=>[$today,$today],
    '昨天'=>[date('Y-m-d',strtotime('-1 day')),date('Y-m-d',strtotime('-1 day'))],
    '近7天'=>[date('Y-m-d',strtotime('-6 days')),$today],
    '近30天'=>[date('Y-m-d',strtotime('-29 days')),$today],
    '本月'=>[date('Y-m-01'),$today],
    '上月'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('first day of last month'))],
];
?>
<form class="filter card" method="get" action="/index/today">
    <input type="date" name="start" value="<?=h($start)?>" max="<?=h($today)?>" aria-label="开始日期"> 至
    <input type="date" name="end" value="<?=h($end)?>" max="<?=h($today)?>" aria-label="结束日期">
    <button class="btn primary sm" type="submit">查询</button>
    <?php foreach ($quick as $label => [$a,$b]): ?>
        <a class="btn sm <?=$a===$start && $b===$end ? 'primary' : ''?>" href="/index/today?start=<?=h($a)?>&end=<?=h($b)?>"><?=h($label)?></a>
    <?php endforeach; ?>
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
                    <td><?php if($this->can('order/takeout')): ?><a class="small" href="/order?store_id=<?=h($s->shop_id)?>&start=<?=h($start)?>&end=<?=h($end)?>&status=4">已完成订单</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->shops): ?><div class="empty">这段时间没有订单</div><?php endif; ?>
    </div>
</div>
