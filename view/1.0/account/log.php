<?php
/**
 * 账户明细：余额的每一笔变动 2026-11-18
 */
$s = $this->data->sum;
$this->view('common/range');
?>
<div class="card">
    <h2>当前余额 <?=h(number_format((float)$this->data->balance,2,'.',''))?> 元</h2>
    <p class="muted small"><?=h($this->data->start === $this->data->end ? $this->data->start : $this->data->start.' 至 '.$this->data->end)?>：共 <?=(int)$s->n?> 笔，进账 <?=h(number_format((float)$s->plus,2,'.',''))?> 元，出账 <?=h(number_format(abs((float)$s->minus),2,'.',''))?> 元</p>
</div>
<div class="cells">
    <?php foreach ($this->data->list as $l): $in = (float)$l->amount >= 0; ?>
        <div class="cell">
            <span class="grow"><?=h($l->remark)?><br><span class="muted small"><?=h(substr((string)$l->created_at,0,16))?> · 余额 <?=h(number_format((float)$l->balance_after,2,'.',''))?></span></span>
            <b class="<?=$in?'money-in':'money-out'?>"><?=$in?'+':''?><?=h(number_format((float)$l->amount,2,'.',''))?></b>
        </div>
    <?php endforeach; ?>
    <?php if(!$this->data->list): ?><div class="empty">这段时间余额没有变动</div><?php endif; ?>
</div>
<ul class="pager"><?=$this->page($this->data->query)?></ul>
