<?php
/**
 * 顾客统计：下单顾客、新老顾客、复购、访问转化、下单次数分布、每日明细、消费排行（口径见 clr_stat::customer()）
 * 2026-11-16
 */
$f = $this->data->f; $t = $this->data->total; $a = $this->data->all;
$opts = '<option value="">全部学校</option>';
foreach ($this->data->schools as $s){
    $opts .= '<option value="'.(int)$s->id.'" '.(($f['school_id'] ?? '')===(string)$s->id?'selected':'').'>'.h($s->name).'</option>';
}
$this->data->rangeExtra = '<label><select name="school_id" onchange="this.form.submit()">'.$opts.'</select></label>';
$this->view('common/range');
$yuan = fn($fen) => number_format((int)$fen/100,2);
$pct = fn($a,$b) => (int)$b > 0 ? round((int)$a/(int)$b*100,1).'%' : '—';
$buyers = (int)($t->buyers ?? 0);
$newBuyers = (int)($t->new_buyers ?? 0);
$orders = (int)($t->orders ?? 0);
$repeat = 0;
foreach ($this->data->freq as $r){
    if((int)$r->k >= 2)$repeat += (int)$r->users;
}
$visitors = (int)($a->visitors ?? 0);
$cards = [
    ['顾客总数',(int)($a->users ?? 0),'其中下过单的 '.(int)($a->ordered ?? 0).' 位（全部时间）'],
    ['新注册顾客',(int)($a->registered ?? 0),'所选时间内首次打开小程序'],
    ['下单顾客',$buyers,'新顾客 '.$newBuyers.' / 老顾客 '.($buyers - $newBuyers)],
    ['复购率',$pct($repeat,$buyers),$repeat.' 位顾客下单 2 次以上'],
    ['人均消费(元)',$buyers ? $yuan(($t->gmv ?? 0)/$buyers) : '—','人均 '.($buyers ? round($orders/$buyers,2) : '—').' 单，客单价 '.($orders ? $yuan(($t->gmv ?? 0)/$orders) : '—').' 元'],
    ['访问→下单',$pct($buyers,$visitors),$buyers.' 下单 / '.$visitors.' 位访问顾客'],
];
?>
<div class="stats">
    <?php foreach ($cards as [$label,$value,$sub]): ?>
        <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($value)?></b><small class="muted"><?=h($sub)?></small></div>
    <?php endforeach; ?>
</div>

<div class="card" style="margin-top:16px">
    <h2>下单次数分布</h2>
    <div class="table-wrap">
        <table>
            <tr><th>所选时间内下单</th><th>顾客数</th><th>占下单顾客</th><th>订单数</th><th>实付(元)</th><th>占实付</th></tr>
            <?php foreach ($this->data->freq as $r): ?>
                <tr>
                    <td><?=h($r->label)?></td>
                    <td><?=h($r->users)?></td>
                    <td><?=h($pct($r->users,$buyers))?></td>
                    <td><?=h($r->orders)?></td>
                    <td><?=h($yuan($r->amount))?></td>
                    <td><?=h($pct($r->amount,$t->gmv ?? 0))?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->freq): ?><div class="empty">该时间段内没有顾客下单</div><?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <h2>每日明细</h2>
    <div class="table-wrap">
        <table>
            <tr><th>日期</th><th>新注册</th><th>访问顾客</th><th>下单顾客</th><th>其中新顾客</th><th>访问→下单</th><th>订单数</th><th>实付(元)</th><th>人均消费(元)</th></tr>
            <?php foreach ($this->data->days as $d): ?>
                <tr>
                    <td><?=h($d->day)?></td>
                    <td><?=h($d->registered)?></td>
                    <td><?=h($d->visitors)?></td>
                    <td><?=h($d->buyers)?></td>
                    <td><?=h($d->new_buyers)?></td>
                    <td><?=h($pct($d->buyers,$d->visitors))?></td>
                    <td><?=h($d->orders)?></td>
                    <td><?=h($yuan($d->gmv))?></td>
                    <td><?=h($d->buyers ? $yuan($d->gmv/$d->buyers) : '—')?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <h2>消费排行（前 50）</h2>
    <div class="table-wrap">
        <table>
            <tr><th>#</th><th>顾客</th><th>联系人 / 电话</th><th>订单数</th><th>实付(元)</th><th>首次下单</th><th>最近下单</th><th></th></tr>
            <?php foreach ($this->data->top as $i => $r): ?>
                <tr>
                    <td><?=$i+1?></td>
                    <td>
                        <?php if($r->avatar): ?><img src="<?=h($r->avatar)?>" alt="" style="width:28px;height:28px;border-radius:50%;vertical-align:middle;margin-right:6px"><?php endif; ?>
                        <?=h($r->nickname ?: '顾客#'.$r->user_id)?>
                    </td>
                    <td><?=h($r->contact_name)?> <?=h($r->contact_phone)?></td>
                    <td><?=h($r->orders)?></td>
                    <td><?=h($yuan($r->amount))?></td>
                    <td><?=h($r->first_at)?></td>
                    <td><?=h($r->last_at)?></td>
                    <td><?php if($this->can('order/takeout') && $r->contact_phone): ?><a href="/order?kw=<?=h(urlencode($r->contact_phone))?>">订单</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->top): ?><div class="empty">该时间段内没有顾客下单</div><?php endif; ?>
    </div>
</div>

<div class="card muted" style="margin-top:16px;font-size:13px;line-height:1.8">
    口径：订单按付款时间统计，只算有效订单（已付款且没有整单取消），实付是顾客实际支付金额（部分退款不扣）。
    新顾客＝这一单是他第一次有效下单（不分学校），老顾客＝之前下过单。复购率＝所选时间内下单 2 次及以上的顾客 ÷ 下单顾客（只看今天时偏低）。
    新注册＝第一次打开小程序登录的时间，用户表不记学校，所以不受学校筛选影响。
    访问顾客＝打开小程序或进店的已登录顾客（访问记录 2026-11-14 起才有），访问→下单＝下单顾客 ÷ 访问顾客。
    「订单」按顾客最近一单的电话在订单列表里搜索。
</div>
