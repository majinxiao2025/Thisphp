<?php
/**
 * 订单列表(外卖/店内/跑腿共用)，数据来自 qd_order，金额单位分，显示时换算成元
 * 2026-10-22
 * update 2026-10-23 改为 qd_order 字段与状态编号
 */
$f = $this->data->f; $d = $this->data->dict; $takeout = $this->data->type === 'takeout'; $errand = $this->data->type === 'errand';
//外卖、跑腿都走配送流程
$delivery = $takeout || $errand;
$y = fn($c) => cls_order::yuan($c);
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
        <?php if($errand): ?>
            <div class="row"><span>订单类型</span><div class="checks"><?=$radio('errand_from',$d->errandFrom)?></div></div>
        <?php endif; ?>
        <div class="row"><span>支付状态</span><div class="checks"><?=$radio('pay_status',[0=>'未支付',1=>'已支付'])?></div></div>
        <div class="row"><span>支付方式</span><div class="checks"><?=$radio('pay_type',$d->payType)?></div></div>
        <div class="row"><span>学校</span><div class="checks">
            <select name="school_id" aria-label="学校">
                <option value="">全部学校</option>
                <?php foreach ($this->data->schools as $sc): ?><option value="<?=h($sc->id)?>" <?=($f['school_id'] ?? '')==$sc->id?'selected':''?>><?=h($sc->name)?></option><?php endforeach; ?>
            </select>
        </div></div>
        <div class="row"><span>时间筛选</span><div class="checks">
            <label><input type="radio" name="time_by" value="" <?=($f['time_by'] ?? '')!=='finished'?'checked':''?>> 按下单时间</label>
            <label><input type="radio" name="time_by" value="finished" <?=($f['time_by'] ?? '')==='finished'?'checked':''?>> 按完成时间</label>
            <input type="date" name="start" value="<?=h($f['start'])?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'])?>" aria-label="结束日期">
        </div></div>
        <div class="row"><span>搜索</span><div class="checks">
            <input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="订单号/手机号/姓名">
            <input name="store_id" value="<?=h($f['store_id'] ?? '')?>" placeholder="店铺ID" style="width:90px" inputmode="numeric">
            <?php if($delivery): ?><input name="deliveryer_id" value="<?=h($f['deliveryer_id'] ?? '')?>" placeholder="配送员ID" style="width:90px" inputmode="numeric"><?php endif; ?>
            <button class="btn primary">查询</button>
        </div></div>
    </form>
</div>
<?php if($this->data->today): ?>
<div class="stats" style="margin-bottom:16px">
    <div class="stat"><span class="muted">今日商户收入(元)</span><b><?=h($y($this->data->today->income))?></b></div>
    <div class="stat"><span class="muted">今日已完成订单(笔)</span><b><?=h($this->data->today->done)?></b></div>
</div>
<?php endif; ?>
<?php if($this->data->printFailed): ?>
<div class="card print-alert">
    <b>近 7 天有 <?=h($this->data->printFailed)?> 笔订单小票打印失败</b>，付款 10 分钟内（预约单到预约送达时间）小票没打出来的订单已自动拒单并原路退款，请检查这些商户的打印机是否联网。
    <?php if(($f['print_fail'] ?? '') !== '1'): ?><a href="<?=h($this->data->formAction)?>?print_fail=1">只看打印失败</a><?php endif; ?>
</div>
<?php endif; ?>
<?php foreach ($this->data->list as $o): $s = (int)$o->status;
    //待接单时提醒打印情况：骑手联全部失败的标红，打印机离线还在等的标黄；打印失败被自动拒单的也标红
    $p = $s === 1 ? ($this->data->prints[$o->id] ?? null) : null;
    $printRejected = $s === 9 && $o->refund_reason === cls_order::PRINT_REJECT_REASON;
    $printFail = $printRejected || ($p && $p->printed !== 't' && $p->pending !== 't');
    $printWait = $p && $p->printed !== 't' && $p->pending === 't'; ?>
    <div class="card order<?=$printFail?' print-fail':''?>">
        <div class="order-head">
            <b><?=(int)$o->serial_no?'#'.h($o->serial_no).' ':''?><?=h($o->shop_name ?: ($errand?'跑腿订单':''))?></b>
            <span class="muted">订单号 <?=h($o->order_no)?></span>
            <span class="tag <?=$d->statusTag[$s] ?? ''?>"><?=h($d->statusText($o))?></span>
            <?php if((int)$o->refund_status): ?><span class="tag danger"><?=h($d->refund[(int)$o->refund_status])?> ¥<?=h($y($o->refund_amount))?></span><?php endif; ?>
            <?php if($printRejected): ?><span class="tag danger">小票打印失败，已自动拒单</span>
            <?php elseif($printFail): ?><span class="tag danger" title="<?=h($p->error)?>">小票打印失败<?=$p->error?'：'.h($p->error):''?></span><?php endif; ?>
            <?php if($printWait): ?><span class="tag warn" title="<?=h($p->error)?>">小票未打出，等待打印机上线（付款 10 分钟内没打出将自动拒单，预约单等到预约送达时间）</span><?php endif; ?>
            <?php if((int)$o->is_remind): ?><span class="tag danger">催单 <?=h($o->remind_count)?> 次</span><?php endif; ?>
        </div>
        <div class="muted">
            <?=$errand?h($d->errandFrom[(int)$o->errand_from] ?? '').((int)$o->tip?' · 小费 ¥'.h($y($o->tip)):'').' · ':(!$takeout?'桌号 '.h($o->table_no).' · ':'')?>
            <?=h($d->payType[$o->pay_type] ?? $o->pay_type)?><?=$o->paid_at?'':'(未支付)'?> · <?=h($d->channel[$o->channel] ?? $o->channel)?>下单
            · <?=$o->delivery_time !== 'now' ? '期望 '.h(cls_order::deliveryText($o)).' 送达 · ' : ''?><?=h(substr($o->created_at,0,16))?> 下单
        </div>
        <?php if($errand && $o->pickup_address): ?><div>取：<?=h($o->pickup_address)?></div><?php endif; ?>
        <?php if((int)($o->take_type ?? 1)===2): ?><div><span class="tag warn">到店自取</span> 取餐号 #<?=h($o->serial_no)?> · <?=h($o->contact_name)?> <?=h($o->contact_phone)?></div>
        <?php elseif($delivery): ?><div><?=$errand?'送：':''?><?=h($o->building_name)?> <?=(int)$o->floor?h($o->floor).'层':''?> <?=h($o->room)?> · <?=h($o->contact_name)?> <?=h($o->contact_phone)?></div><?php endif; ?>
        <?php if($o->remark): ?><div>备注：<?=h($o->remark)?></div><?php endif; ?>
        <?php if($o->deliveryer_name): ?><div>配送员：<?=h($o->deliveryer_name)?></div><?php endif; ?>
        <table class="goods">
            <?php foreach ($this->data->items[$o->id] ?? [] as $g): ?>
                <tr><td><?=h($g->name)?><?=($g->spec ?? '')!=='' ? ' <span class="muted">('.h($g->spec).')</span>' : ''?></td><td><?=h($g->count)?> × ¥<?=h($y($g->price))?></td><td>¥<?=h($y($g->count*$g->price))?></td></tr>
            <?php endforeach; ?>
            <tr class="muted"><td>商品 ¥<?=h($y($o->items_total))?><?php if((int)($o->box_fee ?? 0)): ?> · 餐盒费 ¥<?=h($y($o->box_fee))?><?php endif; ?> · 配送费 ¥<?=h($y($o->delivery_fee))?><?php if((int)($o->reduce_amount ?? 0) || (int)($o->coupon_amount ?? 0)): ?> · 满减 -¥<?=h($y($o->reduce_amount))?> · 红包 -¥<?=h($y($o->coupon_amount))?><?php endif; ?></td>
                <td>顾客实际支付 <b>¥<?=h($y($o->pay_total))?></b></td><td>商户收入 ¥<?=h($y($o->store_income))?></td></tr>
        </table>
        <div class="ops">
            <a href="/order/detail?id=<?=h($o->id)?>">详情</a>
            <?php if($s===1): ?><button class="link" data-post="/order/accept" data-id="<?=h($o->id)?>">接单</button><?php endif; ?>
            <?php if($s===2 && $delivery && $this->can('order/dispatch')): ?><a href="/order/detail?id=<?=h($o->id)?>#assign"><?=(int)$o->deliveryer_id?'改派':'指派'?>配送员</a><?php endif; ?>
            <?php if($s===2 && (int)$o->deliveryer_id): ?><button class="link" data-post="/order/pickup" data-id="<?=h($o->id)?>">已取货</button><?php endif; ?>
            <?php if(in_array($s,$d->open,true)): ?>
                <button class="link" data-post="/order/complete" data-id="<?=h($o->id)?>" data-confirm="确定完成订单？完成后按金额给商户/平台/配送员入账">完成</button>
            <?php endif; ?>
            <?php if(in_array($s,[0,1,2,3],true) && !(int)$o->is_settled): ?>
                <button class="link danger" data-post="/order/cancel" data-id="<?=h($o->id)?>" data-prompt="取消原因(已支付订单记为全额退款)">取消</button>
            <?php endif; ?>
            <?php if((int)$o->is_remind && $this->can('order/remind')): ?><button class="link" data-post="/order/remind_reply" data-id="<?=h($o->id)?>" data-confirm="已处理这单的催单？标记会消除">已处理</button><?php endif; ?>
            <?php if((int)$o->refund_status===1 && $this->can('order/refund')): ?>
                <?php if((int)$o->is_settled): ?>
                    <a href="/order/detail?id=<?=h($o->id)?>#refund">处理退款</a>
                <?php else: ?>
                    <button class="link" data-post="/order/refund_agree" data-id="<?=h($o->id)?>" data-confirm="确定同意退款 ¥<?=h($y($o->refund_amount))?>？">同意退款</button>
                <?php endif; ?>
                <button class="link danger" data-post="/order/refund_reject" data-id="<?=h($o->id)?>" data-prompt="拒绝原因">拒绝退款</button>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if(!$this->data->list): ?><div class="card empty">该时间段内没有订单</div><?php endif; ?>
<ul class="pager"><?=$this->page($this->data->query)?></ul>
