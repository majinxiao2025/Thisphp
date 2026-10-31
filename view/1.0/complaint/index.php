<?php
/**
 * 顾客投诉列表：待处理的在前
 * 2026-10-31
 */
$f = $this->data->f; $targets = $this->data->targets;
$mask = fn($m) => strlen((string)$m) === 11 ? substr($m,0,3).'****'.substr($m,7) : (string)$m;
?>
<div class="card">
    <form class="filter" method="get" action="/complaint">
        <label>状态
            <select name="status">
                <option value="">全部</option>
                <option value="0" <?=($f['status'] ?? '')==='0'?'selected':''?>>待处理</option>
                <option value="1" <?=($f['status'] ?? '')==='1'?'selected':''?>>已处理</option>
            </select>
        </label>
        <label>投诉对象
            <select name="target">
                <option value="">全部</option>
                <?php foreach ($targets as $k => $v): ?><option value="<?=h($k)?>" <?=($f['target'] ?? '')===$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <button class="btn primary">筛选</button>
        <?php if($this->data->pending): ?><span class="tag danger">待处理 <?=h($this->data->pending)?> 条</span><?php endif; ?>
    </form>
</div>
<?php foreach ($this->data->list as $c): $done = (int)$c->status === 1; ?>
    <div class="card order">
        <div class="order-head">
            <b>投诉<?=h($targets[$c->target] ?? $c->target)?></b>
            <span><?=h($c->target === 'rider' ? ($c->deliveryer_name ?? '') : ($c->target === 'shop' ? ($c->shop_name ?? '') : '平台'))?></span>
            <span class="tag <?=$done?'ok':'danger'?>"><?=$done?'已处理':'待处理'?></span>
            <span class="muted"><?=h($c->created_text)?> · 顾客 <?=h($c->contact_name ?? '')?> <?=h($mask($c->contact_phone ?? ''))?></span>
        </div>
        <div><?=h($c->content)?></div>
        <?php $imgs = array_filter((array)($c->images ?? []),fn($u)=>is_string($u) && $u!==''); if($imgs): ?>
            <div class="checks"><?php foreach ($imgs as $u): ?><a href="<?=h($u)?>" target="_blank"><img class="preview" src="<?=h($u)?>" alt="" loading="lazy" style="width:72px;height:72px;margin:0"></a><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if($c->reply): ?><div class="muted">处理结果（<?=h($c->handled_by)?> <?=h($c->handled_text)?>）：<?=h($c->reply)?></div><?php endif; ?>
        <div class="ops">
            <button class="link" data-post="/complaint/handle" data-id="<?=h($c->id)?>" data-prompt="处理结果（顾客会在订单详情里看到）"><?=$done?'修改处理结果':'处理'?></button>
            <?php if($this->can('order/takeout')): ?><a href="/order/detail?id=<?=h($c->order_id)?>">查看订单 <?=h($c->order_no ?? '')?></a><?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if(!$this->data->list): ?><div class="card empty">暂无投诉</div><?php endif; ?>
<ul class="pager"><?=$this->page($this->data->query)?></ul>
