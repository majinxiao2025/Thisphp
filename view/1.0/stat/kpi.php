<?php
/**
 * 经营指标：日单量、GMV、复购率、骑手人效、准时率、退款率（口径见 clr_stat::kpi()）
 * 2026-11-16
 */
$f = $this->data->f; $t = $this->data->total;
$opts = '<option value="">全部学校</option>';
foreach ($this->data->schools as $s){
    $opts .= '<option value="'.(int)$s->id.'" '.(($f['school_id'] ?? '')===(string)$s->id?'selected':'').'>'.h($s->name).'</option>';
}
$this->data->rangeExtra = '<label><select name="school_id" onchange="this.form.submit()">'.$opts.'</select></label>';
$this->view('common/range');
$yuan = fn($fen) => number_format((int)$fen/100,2);
$pct = fn($a,$b) => (int)$b > 0 ? round((int)$a/(int)$b*100,1).'%' : '—';
$orders = (int)($t->orders ?? 0);
$buyers = (int)($t->buyers ?? 0);
$hours = array_sum(array_map(fn($r)=>(float)$r->hours,$this->data->riders));
$riderOrders = array_sum(array_map(fn($r)=>(int)$r->orders,$this->data->riders));
$cards = [
    ['日均单量',round($orders/$this->data->dayCount,1),'共 '.$orders.' 单 / '.$this->data->dayCount.' 天'],
    ['GMV(元)',$yuan($t->gmv ?? 0),'客单价 '.($orders ? $yuan(($t->gmv ?? 0)/$orders) : '—').' 元'],
    ['复购率',$pct($this->data->buyers2,$buyers),$this->data->buyers2.' / '.$buyers.' 位顾客下单 2 次以上'],
    ['骑手人效(单/小时)',$hours > 0 ? round($riderOrders/$hours,2) : '—',$riderOrders.' 单 / 在途 '.round($hours,1).' 小时'],
    ['准时率',$pct($t->on_time ?? 0,$t->delivered ?? 0),($t->on_time ?? 0).' / '.($t->delivered ?? 0).' 单按时送达'],
    ['退款率',$pct($t->refunds ?? 0,$t->paid ?? 0),'退款 '.$yuan($t->refund_amount ?? 0).' 元，占付款 '.$pct($t->refund_amount ?? 0,$t->paid_amount ?? 0)],
];
?>
<div class="stats">
    <?php foreach ($cards as [$label,$value,$sub]): ?>
        <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($value)?></b><small class="muted"><?=h($sub)?></small></div>
    <?php endforeach; ?>
</div>

<div class="card" style="margin-top:16px">
    <h2>每日明细</h2>
    <div class="table-wrap">
        <table>
            <tr><th>日期</th><th>有效订单</th><th>GMV(元)</th><th>客单价(元)</th><th>准时率</th><th>退款单 / 付款单</th><th>退款率</th><th>退款金额(元)</th></tr>
            <?php foreach ($this->data->days as $d): ?>
                <tr>
                    <td><?=h($d->day)?></td>
                    <td><?=h($d->orders)?></td>
                    <td><?=h($yuan($d->gmv))?></td>
                    <td><?=h((int)$d->orders ? $yuan($d->gmv/$d->orders) : '—')?></td>
                    <td><?=h($pct($d->on_time,$d->delivered))?></td>
                    <td><?=h($d->refunds)?> / <?=h($d->paid)?></td>
                    <td><?=h($pct($d->refunds,$d->paid))?></td>
                    <td><?=h($yuan($d->refund_amount))?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->days): ?><div class="empty">该时间段内没有付款订单</div><?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <h2>骑手人效</h2>
    <div class="table-wrap">
        <table>
            <tr><th>骑手</th><th>送达单数</th><th>在途小时</th><th>人效(单/小时)</th><th>准时率</th></tr>
            <?php foreach ($this->data->riders as $r): ?>
                <tr>
                    <td><?=h($r->realname ?: '#'.$r->id)?></td>
                    <td><?=h($r->orders)?></td>
                    <td><?=h($r->hours)?></td>
                    <td><?=h((float)$r->hours > 0 ? round($r->orders/$r->hours,2) : '—')?></td>
                    <td><?=h($pct($r->on_time,$r->orders))?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->riders): ?><div class="empty">该时间段内没有骑手送达的订单</div><?php endif; ?>
    </div>
</div>

<div class="card muted" style="margin-top:16px;font-size:13px;line-height:1.8">
    口径：按付款时间统计。有效订单＝已付款且没有整单取消；GMV＝有效订单实付合计。
    复购率＝所选时间内下单 2 次及以上的顾客 ÷ 下单顾客（只选今天时偏低，建议看近 7 天或近 30 天）。
    骑手人效＝送达单数 ÷ 在途小时，在途时间是每位骑手各单从接单到送达的时间段合并（同时送几单只算一次），不含空闲等单的时间。
    准时率＝送达的外卖单（不含自取）中，送达时间不晚于承诺时间的比例；预约单按预约时间，立即送出的按付款后加商家送达时长（默认 30 分钟）。
    退款率＝付款订单中整单取消退款或部分退款的单数占比。
</div>
