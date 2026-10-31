<?php
/**
 * 本店红包列表：开关开启/停止，点进编辑
 * 2026-10-31
 */
?>
<div class="cells">
    <?php foreach ($this->data->list as $c): ?>
        <div class="cell">
            <a class="grow" href="/coupon/edit?id=<?=h($c->id)?>" style="color:inherit">
                <b>¥<?=h($this->yuan($c->amount))?> <?=h($c->name)?></b> <span class="tag"><?=h($this->data->types[$c->type] ?? $c->type)?></span><br>
                <span class="muted small"><?=(int)$c->min_amount ? '满 ¥'.h($this->yuan($c->min_amount)).' 可用' : '无门槛'?> · 领后 <?=h($c->valid_days)?> 天有效
                    · 已发 <?=h($c->issued)?><?=(int)$c->total ? '/'.h($c->total) : ''?> 张 · 已用 <?=h($c->used_num)?> 张<?=$c->end_text ? ' · '.h($c->end_text).' 结束' : ''?></span>
            </a>
            <input class="switch" type="checkbox" data-toggle="/coupon/toggle" data-id="<?=h($c->id)?>" <?=(int)$c->status===1?'checked':''?> aria-label="进行中">
        </div>
    <?php endforeach; ?>
    <?php if(!$this->data->list): ?><div class="empty">还没有红包，点下方按钮添加</div><?php endif; ?>
</div>
<p class="muted small">红包由本店出钱，只能在本店使用，抵扣的金额从本店收入里扣。新人红包会自动发给没下过单的顾客；领券中心的红包顾客在小程序里自己领。</p>
<a class="fab" href="/coupon/edit">＋ 添加红包</a>
