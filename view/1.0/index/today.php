<?php
/**
 * 一段日期内各商户的订单数、完成数、营业额(不含配送费)、配送费、总收入，概述页点「今日订单」进来
 * 2026-11-01
 */
$start = $this->data->start; $end = $this->data->end; $t = $this->data->total;
$this->data->rangeAction = '/index/today';
$this->data->rangeNote = '<span class="muted small">按下单时间统计；只算已完成订单：营业额 = 实付 - 配送费 - 已退款，总收入 = 营业额 + 配送费</span>';
$this->view('index/range');
?>
<div class="stats" style="margin-top:16px">
    <div class="stat"><span class="muted">订单数</span><b><?=h($t->num ?? 0)?></b></div>
    <div class="stat"><span class="muted">已完成</span><b><?=h($t->done ?? 0)?></b></div>
    <div class="stat"><span class="muted">已取消</span><b><?=h($t->canceled ?? 0)?></b></div>
    <div class="stat"><span class="muted">营业额(元)</span><b><?=h($t->turnover ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">商户收入(元)</span><b><?=h($t->store_income ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">配送费(元)</span><b><?=h($t->delivery_fee ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">总收入(元)</span><b><?=h($t->total_income ?? '0.00')?></b></div>
</div>
<div class="card" style="margin-top:16px">
    <h2>各商户 <span class="muted">按营业额从高到低</span>
        <a class="btn primary sm" style="float:right" href="/index/todayExport?start=<?=h($start)?>&end=<?=h($end)?>">导出 Excel</a></h2>
    <div class="table-wrap">
        <table>
            <tr><th>商户</th><th>订单数</th><th>已完成</th><th>已取消</th><th>营业额(元)</th><th>商户收入(元)</th><th>配送费(元)</th><th>总收入(元)</th><th></th></tr>
            <?php foreach ($this->data->shops as $s): ?>
                <tr>
                    <td><?=h($s->name ?? ((int)$s->shop_id ? '#'.$s->shop_id : '其他（跑腿等）'))?></td>
                    <td><?=h($s->num)?></td>
                    <td><?=h($s->done)?></td>
                    <td><?=h($s->canceled)?></td>
                    <td><b><?=h($s->turnover)?></b></td>
                    <td><?=h($s->store_income)?></td>
                    <td><?=h($s->delivery_fee)?></td>
                    <td><?=h($s->total_income)?></td>
                    <td><?php if($this->can('order/takeout')): ?><a class="small" href="/order?store_id=<?=h($s->shop_id)?>&start=<?=h($start)?>&end=<?=h($end)?>&status=4">已完成订单</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->shops): ?><div class="empty">这段时间没有订单</div><?php endif; ?>
    </div>
</div>
