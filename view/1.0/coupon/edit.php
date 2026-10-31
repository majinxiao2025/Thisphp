<?php
/**
 * 添加/编辑本店红包
 * 2026-10-31
 */
$r = $this->data->row; $grant = ($r->type ?? '') === 'grant';
?>
<form class="form" method="post" action="/coupon/save" data-ajax>
    <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
    <div class="card">
        <?php if($grant): ?>
            <p class="muted small">这是平台发放的红包，由代理后台按手机号发给顾客</p>
        <?php else: ?>
        <div class="row"><span>发放方式</span><div class="checks">
            <label><input type="radio" name="type" value="claim" <?=($r->type ?? 'claim')==='claim'?'checked':''?>> 领券中心（顾客自己领）</label>
            <label><input type="radio" name="type" value="newbie" <?=($r->type ?? '')==='newbie'?'checked':''?>> 新人红包（自动发给没下过单的顾客）</label>
        </div></div>
        <?php endif; ?>
        <label class="row"><span>红包名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50" placeholder="如 进店立减、满 30 减 5"></label>
        <div class="two">
            <label class="row"><span>金额(元)</span><input name="amount" type="number" inputmode="decimal" step="0.01" min="0.01" required value="<?=h(isset($r->amount) ? $this->yuan($r->amount) : '')?>"></label>
            <label class="row"><span>门槛(元) <span class="muted">0 无门槛</span></span><input name="min_amount" type="number" inputmode="decimal" step="0.01" min="0" value="<?=h(isset($r->min_amount) ? $this->yuan($r->min_amount) : '0')?>"></label>
        </div>
        <div class="two">
            <label class="row"><span>有效天数</span><input name="valid_days" type="number" inputmode="numeric" min="1" max="365" value="<?=h($r->valid_days ?? 7)?>"></label>
            <label class="row"><span>每人限领</span><input name="per_user" type="number" inputmode="numeric" min="1" max="100" value="<?=h($r->per_user ?? 1)?>"></label>
        </div>
        <label class="row"><span>发放总量 <span class="muted">0 为不限<?=$r ? '，已发 '.h($r->issued).' 张' : ''?></span></span><input name="total" type="number" inputmode="numeric" min="0" value="<?=h($r->total ?? 0)?>"></label>
        <label class="row"><span>结束时间 <span class="muted">不填为一直有效</span></span><input name="end_at" type="datetime-local" value="<?=h($r->end_local ?? '')?>"></label>
        <div class="row"><span>状态</span><div class="checks"><label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 进行中</label></div></div>
    </div>
    <button class="btn primary block" type="submit">保存</button>
</form>
