<?php
$f = $this->data->f; $t = $this->data->total;
$this->data->rangeExtra = '<label>类型 <select name="type"><option value="">全部</option>'
    .'<option value="takeout" '.(($f['type'] ?? '')==='takeout'?'selected':'').'>外卖</option>'
    .'<option value="dinein" '.(($f['type'] ?? '')==='dinein'?'selected':'').'>店内</option></select></label>'
    .'<label><input name="store_id" value="'.h($f['store_id'] ?? '').'" placeholder="门店ID" style="width:90px" inputmode="numeric"></label>';
$this->view('common/range');
$cards = [
    'turnover'=>'营业总额(元)','agent_income'=>'平台实际到账(元)','store_income'=>'商户实际收入(元)','agent_fee'=>'佣金收入(元)',
    'delivery_income'=>'配送费收入(元)','deliveryer_fee'=>'配送员配送费支出(元)','subsidy'=>'平台补贴(元)','platform_fee'=>'技术服务费(元)',
    'part_refund'=>'部分退款(元)','valid'=>'有效订单(个)','invalid'=>'无效订单(个)',
];
$max = max(1,...array_map(fn($d)=>(float)$d->turnover,$this->data->days ?: [(object)['turnover'=>0]]));
?>
<div class="stats">
    <?php foreach ($cards as $k => $label): ?>
        <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($t->$k ?? 0)?></b></div>
    <?php endforeach; ?>
</div>
<div class="card" style="margin-top:16px">
    <h2>每日趋势</h2>
    <div class="table-wrap">
        <table>
            <tr><th>日期</th><th>有效订单</th><th>无效订单</th><th>营业总额</th><th style="width:30%"></th><th>商户收入</th><th>佣金</th><th>配送费收入</th><th>配送员支出</th><th>平台到账</th></tr>
            <?php foreach ($this->data->days as $d): ?>
                <tr>
                    <td><?=h($d->day)?></td>
                    <td><?=h($d->valid)?></td>
                    <td><?=h($d->invalid)?></td>
                    <td><?=h($d->turnover)?></td>
                    <td><div class="bar" style="width:<?=round((float)$d->turnover/$max*100,1)?>%"></div></td>
                    <td><?=h($d->store_income)?></td>
                    <td><?=h($d->agent_fee)?></td>
                    <td><?=h($d->delivery_income)?></td>
                    <td><?=h($d->deliveryer_fee)?></td>
                    <td><?=h($d->agent_income)?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->days): ?><div class="empty">该时间段内没有订单</div><?php endif; ?>
    </div>
</div>
