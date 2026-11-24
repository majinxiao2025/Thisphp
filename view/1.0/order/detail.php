<?php
/**
 * 订单详情：数据来自 qd_order / qd_order_item，金额单位分，显示时换算成元
 * update 2026-10-23
 */
$o = $this->data->o; $d = $this->data->dict; $s = (int)$o->status; $errand = $o->type === 'errand'; $takeout = $o->type === 'takeout' || $errand;
$y = fn($c) => cls_order::yuan($c);
$agentIncome = (int)$o->agent_fee + (int)$o->agent_delivery_income - (int)$o->agent_subsidy - (int)$o->platform_fee - (int)$o->deliveryer_fee;
?>
<div class="card">
    <h2>订单 <?=h($o->order_no)?> <span class="tag <?=$d->statusTag[$s] ?? ''?>"><?=h($d->statusText($o))?></span>
        <?php if((int)$o->refund_status): ?><span class="tag danger"><?=h($d->refund[(int)$o->refund_status])?></span><?php endif; ?>
        <?php if((int)$o->is_remind): ?><span class="tag danger">催单 <?=h($o->remind_count)?> 次</span><?php if($this->can('order/remind')): ?> <button class="btn" data-post="/order/remind_reply" data-id="<?=h($o->id)?>" data-confirm="已处理这单的催单？标记会消除">已处理</button><?php endif; ?><?php endif; ?></h2>
    <div class="kv">
        <div><span>店铺</span><?=(int)$o->shop_id ? h(($this->data->shop->name ?? '已删除').' #'.$o->shop_id) : '-'?></div>
        <div><span>类型</span><?=$errand?'跑腿 / '.h($d->errandFrom[(int)$o->errand_from] ?? '').((int)$o->tip?' / 小费 ¥'.h($y($o->tip)):''):($takeout?'外卖':'店内 桌号 '.h($o->table_no))?></div>
        <div><span>支付</span><?=h($d->payType[$o->pay_type] ?? $o->pay_type)?> <?=$o->paid_at?'已支付':'未支付'?> · <?=h($d->channel[$o->channel] ?? $o->channel)?></div>
        <?php if($takeout): ?>
            <?php if($errand): ?><div><span>取货地址</span><?=h($o->pickup_address ?: '-')?></div><?php endif; ?>
            <?php if((int)($o->take_type ?? 1)===2): ?>
            <div><span>到店自取</span>取餐号 #<?=h($o->serial_no)?> · 取餐人 <?=h($o->contact_name)?> <?=h($o->contact_phone)?></div>
            <?php else: ?>
            <div><span>收货</span><?=h($o->contact_name)?> <?=h($o->contact_phone)?> <?=h($o->building_name)?> <?=(int)$o->floor?h($o->floor).'层':''?> <?=h($o->room)?></div>
            <?php endif; ?>
            <div><span>期望送达</span><?=h($o->delivery_time === 'now' ? '尽快送达' : cls_order::deliveryText($o))?></div>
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
        <?php foreach ($this->data->items as $g): ?>
            <tr><td><?=h($g->name)?><?=($g->spec ?? '')!=='' ? ' <span class="muted">('.h($g->spec).')</span>' : ''?><?php $ct = cls_order::comboText($g->combo ?? ''); if($ct !== ''): ?><br><span class="muted small">套餐：<?=h($ct)?></span><?php endif; ?></td><td>¥<?=h($y($g->price))?></td><td><?=h($g->count)?></td><td>¥<?=h($y($g->count*$g->price))?></td></tr>
        <?php endforeach; ?>
    </table>
    <div class="kv" style="margin-top:12px">
        <div><span>商品金额</span>¥<?=h($y($o->items_total))?></div>
        <?php if((int)($o->box_fee ?? 0)): ?><div><span>餐盒费</span>¥<?=h($y($o->box_fee))?></div><?php endif; ?>
        <div><span>配送费</span>¥<?=h($y($o->delivery_fee))?></div>
        <?php if((int)($o->reduce_amount ?? 0) || (int)($o->coupon_amount ?? 0)): ?><div><span>满减 / 红包（商户承担）</span>-¥<?=h($y($o->reduce_amount ?? 0))?> / -¥<?=h($y($o->coupon_amount ?? 0))?></div><?php endif; ?>
        <div><span>顾客实际支付</span><b>¥<?=h($y($o->pay_total))?></b></div>
        <div><span>商户收入</span>¥<?=h($y($o->store_income))?></div>
        <div><span>平台抽佣 / 配送费</span>¥<?=h($y($o->agent_fee))?> / ¥<?=h($y($o->agent_delivery_income))?></div>
        <div><span>平台补贴 / 技术服务费</span>-¥<?=h($y($o->agent_subsidy))?> / -¥<?=h($y($o->platform_fee))?></div>
        <div><span>配送员配送费</span>-¥<?=h($y($o->deliveryer_fee))?></div>
        <div><span>平台实际到账</span>¥<?=h($y($agentIncome))?> <?=(int)$o->is_settled?'<span class="tag ok">已入账</span>':''?></div>
    </div>
</div>
<?php if($takeout && $s===2 && (int)($o->take_type ?? 1)!==2 && $this->can('order/dispatch')): ?>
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
    <h2>退款申请 <span class="tag danger">¥<?=h($y($o->refund_amount))?></span></h2>
    <p>退款原因：<?=h($o->refund_reason ?: '-')?></p>
    <?php $ri = is_array($o->refund_items ?? null) ? $o->refund_items : []; if($ri): ?>
        <p>部分退款：<?=h(implode('、',array_map(fn($i)=>$i->name.(($i->spec ?? '')!==''?'('.$i->spec.')':'').' x'.$i->count,$ri)))?>（满减、红包按比例扣除，不退配送费）</p>
    <?php endif; ?>
    <?php $rimg = is_array($o->refund_images ?? null) ? $o->refund_images : []; if($rimg): ?>
        <p><?php foreach ($rimg as $u): ?><a href="<?=h($u)?>" target="_blank"><img class="preview" src="<?=h($u)?>" alt="" loading="lazy" style="width:72px;height:72px"></a><?php endforeach; ?></p>
    <?php endif; ?>
    <?php if((int)$o->is_settled): ?>
        <p class="muted">该订单已完成分账，退款金额需要由一方承担，从其余额扣回；余额不足时不会执行。配送员配送费不扣回。</p>
        <form class="filter" method="post" action="/order/refund_agree" data-ajax data-confirm="确定同意退款 ¥<?=h($y($o->refund_amount))?>，并从所选承担方余额扣回？">
            <input type="hidden" name="id" value="<?=h($o->id)?>">
            <label><input type="radio" name="bearer" value="store" checked> 商户承担(从商户余额扣回)</label>
            <label><input type="radio" name="bearer" value="agent"> 平台承担(从平台余额扣回)</label>
            <button class="btn primary" type="submit">同意退款</button>
        </form>
    <?php else: ?>
        <button class="btn primary" data-post="/order/refund_agree" data-id="<?=h($o->id)?>" data-confirm="确定同意退款 ¥<?=h($y($o->refund_amount))?>？">同意退款</button>
    <?php endif; ?>
    <button class="btn danger" data-post="/order/refund_reject" data-id="<?=h($o->id)?>" data-prompt="拒绝原因（顾客能看到）">拒绝退款</button>
</div>
<?php endif; ?>
<div class="card">
    <h2>订单进度</h2>
    <div class="kv">
        <?php foreach (['created_at'=>'下单','paid_at'=>'支付','accepted_at'=>'接单','dispatched_at'=>'指派','picked_at'=>'取货','finished_at'=>'完成','canceled_at'=>'取消'] as $k => $label): if(!$o->$k)continue; ?>
            <div><span><?=h($label)?></span><?=h(substr($o->$k,0,19))?></div>
        <?php endforeach; ?>
    </div>
    <h2 style="margin-top:16px">小票打印</h2>
    <?php foreach ($this->data->prints as $p): $ps = (int)$p->status; ?>
        <p><span class="muted"><?=h(substr($p->updated_at,0,19))?></span> <?=h($d->printKind[$p->kind] ?? $p->kind)?> · <?=h($p->name ?: $p->sn)?>
            <span class="tag <?=$ps===1?'ok':($ps===9?'danger':'warn')?>"><?=h($d->printStatus[$ps] ?? $ps)?></span>
            <?php if($p->error && $ps!==1): ?><span class="muted"><?=h($p->error)?>（尝试 <?=h($p->tries)?> 次）</span><?php endif; ?>
            <?php if($p->error && $ps===1): ?><span class="muted">发送 <?=h($p->tries)?> 次才打出，之前失败：<?=h($p->error)?></span><?php endif; ?></p>
    <?php endforeach; ?>
    <?php if(!$this->data->prints): ?><p class="muted">没有打印任务（商户没有启用的打印机或订单未支付）</p><?php endif; ?>
    <h2 style="margin-top:16px">操作记录</h2>
    <?php foreach ($this->data->logs as $l): ?>
        <p><span class="muted"><?=h(substr($l->created_at,0,19))?> <?=h($l->operator)?></span> <?=h($l->content)?></p>
    <?php endforeach; ?>
    <?php if(!$this->data->logs): ?><p class="muted">暂无</p><?php endif; ?>
</div>
<a class="btn" href="javascript:history.back()">返回</a>
