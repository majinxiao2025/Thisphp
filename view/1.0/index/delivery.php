<?php
/**
 * 一段日期内已完成订单的配送费和分账，以及每个配送员的单数和收入，概述页点「今日配送费」进来
 * 2026-11-01
 */
$t = $this->data->total;
$this->data->rangeAction = '/index/delivery';
$this->data->rangeNote = '<span class="muted small">按下单时间统计已完成的外卖配送订单（不含到店自取）；配送费含一单多餐费的叠加费</span>';
$this->view('index/range');
?>
<div class="stats" style="margin-top:16px">
    <div class="stat"><span class="muted">配送单数</span><b><?=h($t->num ?? 0)?></b></div>
    <div class="stat"><span class="muted">顾客付的配送费(元)</span><b><?=h($t->delivery_fee ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">配送员收入(元)</span><b><?=h($t->deliveryer_fee ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">平台配送费收入(元)</span><b><?=h($t->agent_delivery_income ?? '0.00')?></b></div>
    <div class="stat"><span class="muted">平台配送净收入(元)</span><b><?=h($t->agent_delivery_net ?? '0.00')?></b></div>
</div>
<div class="card" style="margin-top:16px">
    <h2>各配送员 <span class="muted">按配送员收入从高到低；平台配送净收入 = 平台配送费收入 - 配送员收入</span></h2>
    <div class="table-wrap">
        <table>
            <tr><th>配送员</th><th>手机号</th><th>配送单数</th><th>配送费(元)</th><th>配送员收入(元)</th><th>平台配送净收入(元)</th><th></th></tr>
            <?php foreach ($this->data->riders as $r): ?>
                <tr>
                    <td><?=(int)$r->deliveryer_id ? h($r->realname ?: '#'.$r->deliveryer_id) : '<span class="muted">没有配送员</span>'?></td>
                    <td><?=h($r->mobile ?? '')?></td>
                    <td><?=h($r->num)?></td>
                    <td><?=h($r->delivery_fee)?></td>
                    <td><b><?=h($r->deliveryer_fee)?></b></td>
                    <td><?=h($r->agent_delivery_net)?></td>
                    <td><?php if((int)$r->deliveryer_id && $this->can('order/takeout')): ?><a class="small" href="/order?deliveryer_id=<?=h($r->deliveryer_id)?>&start=<?=h($this->data->start)?>&end=<?=h($this->data->end)?>&status=4">已完成订单</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->riders): ?><div class="empty">这段时间没有完成的配送订单</div><?php endif; ?>
    </div>
</div>
