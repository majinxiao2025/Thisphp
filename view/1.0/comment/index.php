<?php
$f = $this->data->f; $st = $this->data->statusText;
//手机号中间打码，跟原系统一致
$mask = fn($m) => strlen($m) === 11 ? substr($m,0,3).'****'.substr($m,7) : $m;
$stars = fn($n) => str_repeat('★',max(0,min(5,(int)$n))).str_repeat('☆',5-max(0,min(5,(int)$n)));
?>
<div class="card">
    <form class="filter" method="get" action="/comment">
        <label>审核状态
            <select name="status">
                <option value="">不限</option>
                <?php foreach ($st as $k => $v): ?><option value="<?=h($k)?>" <?=($f['status'] ?? '')===(string)$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>评价
            <select name="score">
                <?php foreach ([''=>'不限','good'=>'好评(4-5星)','mid'=>'中评(3星)','bad'=>'差评(1-2星)'] as $k => $v): ?>
                    <option value="<?=h($k)?>" <?=($f['score'] ?? '')===$k?'selected':''?>><?=h($v)?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>回复
            <select name="replied">
                <option value="">不限</option>
                <option value="0" <?=($f['replied'] ?? '')==='0'?'selected':''?>>未回复</option>
                <option value="1" <?=($f['replied'] ?? '')==='1'?'selected':''?>>已回复</option>
            </select>
        </label>
        <label><input name="store_id" value="<?=h($f['store_id'] ?? '')?>" placeholder="门店ID" style="width:90px" inputmode="numeric"></label>
        <label><input type="date" name="start" value="<?=h($f['start'] ?? '')?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'] ?? '')?>" aria-label="结束日期"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<?php foreach ($this->data->list as $c): $s = (int)$c->status; ?>
    <div class="card order">
        <div class="order-head">
            <b><?=h($mask($c->mobile))?></b>
            <span><?=h($c->store_name)?></span>
            <span class="tag <?=[0=>'warn',1=>'ok',2=>'danger'][$s] ?? ''?>"><?=h($st[$s] ?? '')?></span>
        </div>
        <div class="muted">
            商品质量 <span class="stars"><?=$stars($c->goods_score)?></span> ·
            配送服务 <span class="stars"><?=$stars($c->delivery_score)?></span> ·
            综合评价 <?=h($c->score)?> 星
            <?php if($c->deliveryer_name): ?> · 配送员：<?=h($c->deliveryer_name)?><?php endif; ?>
            · 评论时间：<?=h(substr($c->created_at,0,19))?>
        </div>
        <div><?=h($c->content)?></div>
        <?php //images 是 text[]：空数组 {} 会被解析成空对象，有图时是 {url1,url2} 字符串，要自己拆
            $raw = $c->images ?? [];
            $imgs = array_filter(is_string($raw) ? explode(',',trim($raw,'{}')) : (array)$raw,fn($u)=>is_string($u) && trim($u,'"')!=='');
            $imgs = array_map(fn($u)=>trim($u,'"'),$imgs); if($imgs): ?>
            <div class="checks"><?php foreach ($imgs as $u): ?><img class="preview" src="<?=h($u)?>" alt="" loading="lazy" style="width:72px;height:72px;margin:0"><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if($c->reply): ?><div class="muted">商家回复：<?=h($c->reply)?></div><?php endif; ?>
        <div class="ops">
            <button class="link" data-post="/comment/reply" data-id="<?=h($c->id)?>" data-prompt="回复内容"><?=$c->reply?'修改回复':'回复'?></button>
            <?php if($s!==1): ?><button class="link" data-post="/comment/audit" data-id="<?=h($c->id)?>" data-status="1">审核通过</button><?php endif; ?>
            <?php if($s!==2): ?><button class="link danger" data-post="/comment/audit" data-id="<?=h($c->id)?>" data-status="2" data-confirm="不通过的评价不会在前台展示，确定？">不通过</button><?php endif; ?>
            <?php if((int)$c->order_id && $this->can('order/takeout')): ?><a href="/order/detail?id=<?=h($c->order_id)?>">查看订单</a><?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if(!$this->data->list): ?><div class="card empty">暂无评价</div><?php endif; ?>
<ul class="pager"><?=$this->page($this->data->query)?></ul>
