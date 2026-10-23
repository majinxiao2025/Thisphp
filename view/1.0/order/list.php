<?php
/**
 * 订单列表(外卖/店内共用)
 * 2026-10-22
 */
$f = $this->data->f; $d = $this->data->dict; $takeout = $this->data->type === 'takeout'; $errand = $this->data->type === 'errand';
//外卖、跑腿都走配送流程
$delivery = $takeout || $errand;
$radio = function(string $name, array $opts) use ($f){
    $html = '<label><input type="radio" name="'.h($name).'" value="" '.(!isset($f[$name])?'checked':'').'> 不限</label>';
    foreach ($opts as $k => $v){
        $html .= '<label><input type="radio" name="'.h($name).'" value="'.h($k).'" '.(($f[$name] ?? null)===(string)$k?'checked':'').'> '.h($v).'</label>';
    }
    return $html;
};
?>
<div class="card">
    <form class="form order-filter" method="get" action="<?=h($this->data->formAction)?>">
        <div class="row"><span>订单状态</span><div class="checks"><?=$radio('status',$d->status)?></div></div>
        <?php if($takeout): ?>
            <div class="row"><span>订单类型</span><div class="checks"><?=$radio('order_kind',$d->kind)?></div></div>
            <div class="row"><span>外卖类型</span><div class="checks"><?=$radio('take_type',$d->takeType)?></div></div>
            <div class="row"><span>配送类型</span><div class="checks"><?=$radio('delivery_type',$d->deliveryType)?></div></div>
        <?php endif; ?>
        <?php if($errand): ?>
            <div class="row"><span>订单类型</span><div class="checks"><?=$radio('errand_from',$d->errandFrom)?></div></div>
        <?php endif; ?>
        <div class="row"><span>支付状态</span><div class="checks"><?=$radio('pay_status',[0=>'未支付',1=>'已支付'])?></div></div>
        <div class="row"><span>支付方式</span><div class="checks"><?=$radio('pay_type',$d->payType)?></div></div>
        <div class="row"><span>下单渠道</span><div class="checks"><?=$radio('channel',$d->channel)?></div></div>
        <div class="row"><span>时间筛选</span><div class="checks">
            <label><input type="radio" name="time_by" value="" <?=($f['time_by'] ?? '')!=='finished'?'checked':''?>> 按下单时间</label>
            <label><input type="radio" name="time_by" value="finished" <?=($f['time_by'] ?? '')==='finished'?'checked':''?>> 按完成时间</label>
            <input type="date" name="start" value="<?=h($f['start'])?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'])?>" aria-label="结束日期">
        </div></div>
        <div class="row"><span>搜索</span><div class="checks">
            <input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="订单号/手机号/姓名">
            <input name="store_id" value="<?=h($f['store_id'] ?? '')?>" placeholder="门店ID" style="width:90px" inputmode="numeric">
            <?php if($delivery): ?><input name="deliveryer_id" value="<?=h($f['deliveryer_id'] ?? '')?>" placeholder="配送员ID" style="width:90px" inputmode="numeric"><?php endif; ?>
            <button class="btn primary">查询</button>
        </div></div>
    </form>
</div>
<?php if($this->data->today): ?>
<div class="stats" style="margin-bottom:16px">
    <div class="stat"><span class="muted">今日预计收入(元)</span><b><?=h($this->data->today->income)?></b></div>
    <div class="stat"><span class="muted">今日已完成订单(笔)</span><b><?=h($this->data->today->done)?></b></div>
</div>
<?php endif; ?>
<?php foreach ($this->data->list as $o): $s = (int)$o->status; ?>
    <div class="card order">
        <div class="order-head">
            <b>#<?=h($o->serial_no)?> <?=h($o->store_name ?: ($errand?'跑腿订单':''))?></b>
            <span class="muted">订单号 <?=h($o->order_sn)?></span>
            <span class="tag <?=$d->statusTag[$s] ?? ''?>"><?=h($d->status[$s] ?? '')?></span>
            <?php if((int)$o->refund_status): ?><span class="tag danger"><?=h($d->refund[(int)$o->refund_status])?> ¥<?=h($o->refund_amount)?></span><?php endif; ?>
            <?php if((int)$o->is_remind): ?><span class="tag danger">催单 <?=h($o->remind_count)?> 次</span><?php endif; ?>
        </div>
        <div class="muted">
            <?=$errand?h($d->errandFrom[(int)$o->errand_from] ?? '').((float)$o->tip?' · 小费 ¥'.h($o->tip):'').' · ':($takeout?h($d->takeType[(int)$o->take_type] ?? '').' · '.h($d->deliveryType[(int)$o->delivery_type] ?? '').' · ':'桌号 '.h($o->table_no).' · ')?>
            <?=h($d->payType[$o->pay_type] ?? $o->pay_type)?><?=(int)$o->pay_status?'':'(未支付)'?> · <?=h($d->channel[$o->channel] ?? $o->channel)?>下单
            · <?=h($o->expect_time)?> <?=h(substr($o->created_at,0,16))?> 下单
        </div>
        <?php if($errand && $o->pickup_address): ?><div>取：<?=h($o->pickup_address)?></div><?php endif; ?>
        <?php if($delivery): ?><div><?=$errand?'送：':''?><?=h($o->address)?> <?=h($o->contact_name)?> <?=h($o->contact_mobile)?></div><?php endif; ?>
        <?php if($o->remark): ?><div>备注：<?=h($o->remark)?></div><?php endif; ?>
        <?php if($o->deliveryer_name): ?><div>配送员：<?=h($o->deliveryer_name)?></div><?php endif; ?>
        <table class="goods">
            <?php foreach ($this->data->goods[$o->id] ?? [] as $g): ?>
                <tr><td><?=h($g->title)?></td><td><?=h($g->num)?> × ¥<?=h($g->price)?></td><td>¥<?=h(number_format($g->num*$g->price,2,'.',''))?></td></tr>
            <?php endforeach; ?>
            <tr class="muted"><td>餐盒费 ¥<?=h($o->box_fee)?> · 配送费 ¥<?=h($o->delivery_fee)?><?=(float)$o->discount?' · 优惠 -¥'.h($o->discount):''?></td>
                <td>顾客实际支付 <b>¥<?=h($o->pay_amount)?></b></td><td>商户预计收入 ¥<?=h($o->store_income)?></td></tr>
        </table>
        <div class="ops">
            <a href="/order/detail?id=<?=h($o->id)?>">详情</a>
            <?php if($s===1): ?><button class="link" data-post="/order/accept" data-id="<?=h($o->id)?>">接单</button><?php endif; ?>
            <?php if($s===2 && $delivery): ?><button class="link" data-post="/order/notify" data-id="<?=h($o->id)?>">通知配送</button><?php endif; ?>
            <?php if(in_array($s,[2,3],true) && $delivery && $this->can('order/dispatch')): ?><a href="/order/detail?id=<?=h($o->id)?>#assign">指派配送员</a><?php endif; ?>
            <?php if($s===3 && (int)$o->deliveryer_id): ?><button class="link" data-post="/order/pickup" data-id="<?=h($o->id)?>">已取货</button><?php endif; ?>
            <?php if(in_array($s,[1,2,3,4],true)): ?>
                <button class="link" data-post="/order/complete" data-id="<?=h($o->id)?>" data-confirm="确定完成订单？完成后按金额给商户/平台/配送员入账">完成</button>
                <button class="link danger" data-post="/order/cancel" data-id="<?=h($o->id)?>" data-prompt="取消原因(已支付订单记为全额退款)">取消</button>
            <?php endif; ?>
            <?php if((int)$o->is_remind && $this->can('order/remind')): ?><button class="link" data-post="/order/remind_reply" data-id="<?=h($o->id)?>" data-prompt="回复顾客(可留空)">处理催单</button><?php endif; ?>
            <?php if((int)$o->refund_status===1 && $this->can('order/refund')): ?>
                <?php if((int)$o->is_settled): ?>
                    <a href="/order/detail?id=<?=h($o->id)?>#refund">处理退款</a>
                <?php else: ?>
                    <button class="link" data-post="/order/refund_agree" data-id="<?=h($o->id)?>" data-confirm="确定同意退款 ¥<?=h($o->refund_amount)?>？">同意退款</button>
                <?php endif; ?>
                <button class="link danger" data-post="/order/refund_reject" data-id="<?=h($o->id)?>" data-prompt="拒绝原因">拒绝退款</button>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if(!$this->data->list): ?><div class="card empty">该时间段内没有订单</div><?php endif; ?>
<ul class="pager"><?=$this->page($this->data->query)?></ul>
