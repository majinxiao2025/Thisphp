<?php $o = $this->data->o; $d = $this->data->dict; $s = (int)$o->status; $errand = $o->type === 'errand'; $takeout = $o->type === 'takeout' || $errand; ?>
<div class="card">
    <h2>订单 <?=h($o->order_sn)?> <span class="tag <?=$d->statusTag[$s] ?? ''?>"><?=h($d->status[$s] ?? '')?></span>
        <?php if((int)$o->refund_status): ?><span class="tag danger"><?=h($d->refund[(int)$o->refund_status])?></span><?php endif; ?></h2>
    <div class="kv">
        <div><span>门店</span><?=(int)$o->store_id ? h(($this->data->store->name ?? '已删除').' #'.$o->store_id) : '-'?></div>
        <div><span>类型</span><?=$errand?'跑腿 / '.h($d->errandFrom[(int)$o->errand_from] ?? '').((float)$o->tip?' / 小费 ¥'.h($o->tip):''):($takeout?h(($d->takeType[(int)$o->take_type] ?? '').' / '.($d->deliveryType[(int)$o->delivery_type] ?? '').' / '.($d->kind[(int)$o->order_kind] ?? '')):'店内 桌号 '.h($o->table_no))?></div>
        <div><span>支付</span><?=h($d->payType[$o->pay_type] ?? $o->pay_type)?> <?=(int)$o->pay_status?'已支付':'未支付'?> · <?=h($d->channel[$o->channel] ?? $o->channel)?></div>
        <?php if($takeout): ?>
            <?php if($errand): ?><div><span>取货地址</span><?=h($o->pickup_address ?: '-')?></div><?php endif; ?>
            <div><span>收货</span><?=h($o->contact_name)?> <?=h($o->contact_mobile)?> <?=h($o->address)?></div>
            <div><span>期望送达</span><?=h($o->expect_time ?: '尽快送达')?></div>
            <div><span>配送员</span><?=$this->data->deliveryer?h($this->data->deliveryer->realname.' '.$this->data->deliveryer->mobile):'未指派'?></div>
        <?php endif; ?>
        <div><span>备注</span><?=h($o->remark ?: '-')?></div>
        <?php if($o->refund_reason): ?><div><span>退款/取消原因</span><?=h($o->refund_reason)?></div><?php endif; ?>
    </div>
</div>
<div class="card">
    <h2>商品与金额</h2>
    <table>
        <tr><th>商品</th><th>单价</th><th>数量</th><th>小计</th></tr>
        <?php foreach ($this->data->goods as $g): ?>
            <tr><td><?=h($g->title)?></td><td>¥<?=h($g->price)?></td><td><?=h($g->num)?></td><td>¥<?=h(number_format($g->num*$g->price,2,'.',''))?></td></tr>
        <?php endforeach; ?>
    </table>
    <div class="kv" style="margin-top:12px">
        <div><span>商品金额</span>¥<?=h($o->goods_amount)?></div>
        <div><span>餐盒费 / 配送费</span>¥<?=h($o->box_fee)?> / ¥<?=h($o->delivery_fee)?></div>
        <div><span>优惠</span>-¥<?=h($o->discount)?></div>
        <div><span>顾客实际支付</span><b>¥<?=h($o->pay_amount)?></b></div>
        <div><span>商户预计收入</span>¥<?=h($o->store_income)?></div>
        <div><span>平台抽佣 / 配送费</span>¥<?=h($o->agent_fee)?> / ¥<?=h($o->agent_delivery_income)?></div>
        <div><span>平台补贴 / 技术服务费</span>-¥<?=h($o->agent_subsidy)?> / -¥<?=h($o->platform_fee)?></div>
        <div><span>配送员配送费</span>-¥<?=h($o->deliveryer_fee)?></div>
        <div><span>平台实际到账</span>¥<?=h(number_format($o->agent_fee+$o->agent_delivery_income-$o->agent_subsidy-$o->platform_fee-$o->deliveryer_fee,2,'.',''))?> <?=(int)$o->is_settled?'<span class="tag ok">已入账</span>':''?></div>
    </div>
</div>
<?php if($takeout && in_array($s,[2,3],true) && $this->can('order/dispatch')): ?>
<div class="card" id="assign">
    <h2><?=(int)$o->deliveryer_id?'改派':'指派'?>配送员</h2>
    <form class="filter" method="post" action="/order/assign" data-ajax>
        <input type="hidden" name="id" value="<?=h($o->id)?>">
        <select name="deliveryer_id" required>
            <option value="">选择配送员</option>
            <?php foreach ($this->data->deliveryers as $dv): ?>
                <option value="<?=h($dv->id)?>" <?=(int)$o->deliveryer_id===(int)$dv->id?'selected':''?>><?=h($dv->realname)?><?=(int)$dv->work_status?'':'(休息中)'?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn primary" type="submit">确定</button>
    </form>
</div>
<?php endif; ?>
<?php if((int)$o->refund_status===1 && $this->can('order/refund')): ?>
<div class="card" id="refund">
    <h2>退款申请 <span class="tag danger">¥<?=h($o->refund_amount)?></span></h2>
    <p>退款原因：<?=h($o->refund_reason ?: '-')?></p>
    <?php if((int)$o->is_settled): ?>
        <p class="muted">该订单已完成分账，退款金额需要由一方承担，从其余额扣回；余额不足时不会执行。配送员配送费不扣回。</p>
        <form class="filter" method="post" action="/order/refund_agree" data-ajax data-confirm="确定同意退款 ¥<?=h($o->refund_amount)?>，并从所选承担方余额扣回？">
            <input type="hidden" name="id" value="<?=h($o->id)?>">
            <label><input type="radio" name="bearer" value="store" checked> 商户承担(从商户余额扣回)</label>
            <label><input type="radio" name="bearer" value="agent"> 平台承担(从平台余额扣回)</label>
            <button class="btn primary" type="submit">同意退款</button>
        </form>
    <?php else: ?>
        <button class="btn primary" data-post="/order/refund_agree" data-id="<?=h($o->id)?>" data-confirm="确定同意退款 ¥<?=h($o->refund_amount)?>？">同意退款</button>
    <?php endif; ?>
    <button class="btn danger" data-post="/order/refund_reject" data-id="<?=h($o->id)?>" data-prompt="拒绝原因">拒绝退款</button>
</div>
<?php endif; ?>
<div class="card">
    <h2>订单进度</h2>
    <div class="kv">
        <?php foreach (['created_at'=>'下单','paid_at'=>'支付','accepted_at'=>'接单','dispatched_at'=>'指派','picked_at'=>'取货','finished_at'=>'完成','canceled_at'=>'取消'] as $k => $label): if(!$o->$k)continue; ?>
            <div><span><?=h($label)?></span><?=h(substr($o->$k,0,19))?></div>
        <?php endforeach; ?>
    </div>
    <h2 style="margin-top:16px">操作记录</h2>
    <?php foreach ($this->data->logs as $l): ?>
        <p><span class="muted"><?=h(substr($l->created_at,0,19))?> <?=h($l->operator)?></span> <?=h($l->content)?></p>
    <?php endforeach; ?>
    <?php if(!$this->data->logs): ?><p class="muted">暂无</p><?php endif; ?>
</div>
<a class="btn" href="javascript:history.back()">返回</a>
