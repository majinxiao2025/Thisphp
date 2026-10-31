<?php
/**
 * 添加/编辑本店红包
 * 2026-10-31
 */
$r = $this->data->row; $y = fn($c) => cls_order::yuan($c);
?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/coupon/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>店铺</span>
            <select name="shop_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->shops as $s): ?><option value="<?=h($s->id)?>" <?=($r->shop_id ?? 0)==$s->id?'selected':''?>><?=h($s->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <div class="row"><span>发放方式</span><div class="checks">
            <?php foreach ($this->data->types as $k => $v): ?>
                <label><input type="radio" name="type" value="<?=h($k)?>" <?=($r->type ?? 'claim')===$k?'checked':''?>> <?=h($v)?></label>
            <?php endforeach; ?>
            <p class="muted small">新人红包：没下过单的用户打开小程序时自动发；领券中心：顾客在领券中心、菜单页自己领；后台发放：在「发放 / 记录」里按手机号发给指定用户</p>
        </div></div>
        <label class="row"><span>红包名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50" placeholder="如 新人立减、满 30 减 5"></label>
        <label class="row"><span>红包金额(元)</span><input name="amount" type="number" step="0.01" min="0.01" required value="<?=h(isset($r->amount) ? $y($r->amount) : '')?>"></label>
        <label class="row"><span>使用门槛(元)</span><input name="min_amount" type="number" step="0.01" min="0" value="<?=h(isset($r->min_amount) ? $y($r->min_amount) : '0')?>"> <span class="muted">菜品金额满多少可用，0 为无门槛</span></label>
        <label class="row"><span>有效天数</span><input name="valid_days" type="number" min="1" max="365" value="<?=h($r->valid_days ?? 7)?>"> <span class="muted">领到后几天内有效（到最后一天 24 点）</span></label>
        <label class="row"><span>发放总量</span><input name="total" type="number" min="0" value="<?=h($r->total ?? 0)?>"> <span class="muted">0 为不限<?php if($r): ?>，已发 <?=h($r->issued)?> 张<?php endif; ?></span></label>
        <label class="row"><span>每人限领</span><input name="per_user" type="number" min="1" max="100" value="<?=h($r->per_user ?? 1)?>"> <span class="muted">后台发放不受这个限制</span></label>
        <div class="row"><span>活动时间</span><div>
            <input type="datetime-local" name="start_at" value="<?=h($r->start_local ?? '')?>" aria-label="开始"> 至
            <input type="datetime-local" name="end_at" value="<?=h($r->end_local ?? '')?>" aria-label="结束">
            <span class="muted">不填为不限</span>
        </div></div>
        <div class="row"><span>状态</span><div class="checks"><label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 进行中</label></div></div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/coupon">返回</a></div>
    </form>
</div>
