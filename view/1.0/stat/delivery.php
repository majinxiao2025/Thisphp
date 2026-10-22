<?php
$f = $this->data->f; $t = $this->data->total;
$opts = '<option value="">全部配送员</option>';
foreach ($this->data->deliveryers as $dv){
    $opts .= '<option value="'.h($dv->id).'" '.(($f['deliveryer_id'] ?? '')==$dv->id?'selected':'').'>'.h($dv->realname).'</option>';
}
$this->data->rangeExtra = '<label><select name="deliveryer_id" aria-label="配送员">'.$opts.'</select></label>';
$this->view('common/range');
$rate = fn($late,$total) => (int)$total > 0 ? number_format((1-(int)$late/(int)$total)*100,2).'%' : '-';
?>
<div class="card">
    <p class="muted">接单→取货超过 <b><?=h($this->data->pick)?></b> 分钟算取货超时，取货→送达超过 <b><?=h($this->data->deliver)?></b> 分钟算送达超时。只统计已完成且有配送员的外卖单。</p>
    <form class="filter" method="post" action="/stat/timeout_save" data-ajax>
        <label>取货超时(分钟) <input name="pickup_timeout" type="number" min="1" max="600" value="<?=h($this->data->pick)?>" style="width:90px"></label>
        <label>送达超时(分钟) <input name="deliver_timeout" type="number" min="1" max="600" value="<?=h($this->data->deliver)?>" style="width:90px"></label>
        <button class="btn sm" type="submit">保存超时设置</button>
    </form>
</div>
<div class="stats">
    <div class="stat"><span class="muted">总配送</span><b><?=h($t->total ?? 0)?></b></div>
    <div class="stat"><span class="muted">取货超时单数</span><b><?=h($t->pick_late ?? 0)?></b></div>
    <div class="stat"><span class="muted">送达超时单数</span><b><?=h($t->deliver_late ?? 0)?></b></div>
    <div class="stat"><span class="muted">平均配送时长(分)</span><b><?=h($t->avg_minutes ?? 0)?></b></div>
    <div class="stat"><span class="muted">送达准时率</span><b><?=h($rate($t->deliver_late ?? 0,$t->total ?? 0))?></b></div>
</div>
<div class="card" style="margin-top:16px">
    <h2>配送排名</h2>
    <div class="table-wrap">
        <table>
            <tr><th>排名</th><th>配送员</th><th>完成单数</th><th>取货超时</th><th>送达超时</th><th>平均配送时长(分)</th><th>送达准时率</th></tr>
            <?php foreach ($this->data->rank as $i => $r): ?>
                <tr>
                    <td><?=$i+1?></td>
                    <td><?=h($r->realname ?: '#'.$r->deliveryer_id)?></td>
                    <td><?=h($r->total)?></td>
                    <td><?=h($r->pick_late)?></td>
                    <td><?=h($r->deliver_late)?></td>
                    <td><?=h($r->avg_minutes)?></td>
                    <td><?=h($rate($r->deliver_late,$r->total))?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->rank): ?><div class="empty">该时间段内没有配送数据</div><?php endif; ?>
    </div>
</div>
