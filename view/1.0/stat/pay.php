<?php
$this->view('common/range');
$d = $this->data->dict;
$sum = array_sum(array_map(fn($r)=>(float)$r->amount,$this->data->list));
?>
<div class="card">
    <h2>支付方式统计 <span class="muted">(已完成订单)</span></h2>
    <div class="table-wrap">
        <table>
            <tr><th>支付方式</th><th>订单数</th><th>金额(元)</th><th>占比</th><th style="width:35%"></th></tr>
            <?php foreach ($this->data->list as $r): $pct = $sum > 0 ? (float)$r->amount/$sum*100 : 0; ?>
                <tr>
                    <td><?=h($d->payType[$r->pay_type] ?? ($r->pay_type ?: '未知'))?></td>
                    <td><?=h($r->num)?></td>
                    <td><?=h($r->amount)?></td>
                    <td><?=h(number_format($pct,1))?>%</td>
                    <td><div class="bar" style="width:<?=round($pct,1)?>%"></div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">该时间段内没有已完成的订单</div><?php endif; ?>
    </div>
</div>
