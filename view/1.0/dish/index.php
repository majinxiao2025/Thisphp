<?php
/**
 * 菜品列表：分类横向切换，开关上下架，点菜品进编辑
 * 2026-10-25
 */
$f = $this->data->f; $cat = $f['cat'] ?? '';
$q = fn(array $p) => '/dish'.(($p = array_filter($p + $f, fn($v)=>$v!=='' && $v!==null)) ? '?'.http_build_query($p) : '');
?>
<nav class="cats">
    <a class="<?=$cat===''?'on':''?>" href="<?=h($q(['cat'=>'']))?>">全部</a>
    <?php foreach ($this->data->categories as $c): ?>
        <a class="<?=$cat===(string)$c->id?'on':''?>" href="<?=h($q(['cat'=>$c->id]))?>"><?=h($c->name)?><?=(int)$c->status===1?'':'(停用)'?></a>
    <?php endforeach; ?>
</nav>
<form class="search" method="get" action="/dish">
    <?php if($cat!==''): ?><input type="hidden" name="cat" value="<?=h($cat)?>"><?php endif; ?>
    <input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="搜索菜品" type="search">
    <select name="status" onchange="this.form.submit()" aria-label="状态">
        <option value="">全部</option>
        <option value="1" <?=($f['status'] ?? '')==='1'?'selected':''?>>在售</option>
        <option value="0" <?=($f['status'] ?? '')==='0'?'selected':''?>>已下架</option>
    </select>
</form>
<div class="cells">
    <?php foreach ($this->data->list as $d): ?>
        <div class="dish <?=(int)$d->status===1?'':'off'?>">
            <a href="/dish/edit?id=<?=h($d->id)?>"><?php if($d->thumb): ?><img class="pic" src="<?=h($d->thumb)?>" alt="" loading="lazy"><?php else: ?><div class="pic"></div><?php endif; ?></a>
            <a class="info" href="/dish/edit?id=<?=h($d->id)?>">
                <span class="name"><?=h($d->name)?></span>
                <span class="desc"><?=h($d->category_name ?: '未分类')?><?=$d->description!==''?' · '.h($d->description):''?><?=is_array($d->options ?? null) && $d->options ? ' · 有规格' : ''?><?=(int)($d->daily_limit ?? 0) ? ' · 每日限 '.h($d->daily_limit).' 份' : ''?></span>
                <span><?php if($d->promo_price !== null && (int)$d->promo_price < (int)$d->price): ?><span class="price">¥<?=h($this->yuan($d->promo_price))?></span> <s class="muted">¥<?=h($this->yuan($d->price))?></s> <span class="tag">促销</span><?php else: ?><span class="price">¥<?=h($this->yuan($d->price))?></span><?php endif; ?> <?php if((int)$d->shop_recommend===1): ?><span class="tag">推荐</span><?php endif; ?> <?php if((int)$d->free_delivery===1): ?><span class="tag">免配送费</span><?php endif; ?></span>
            </a>
            <div class="side">
                <input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="status" <?=(int)$d->status===1?'checked':''?> aria-label="上架">
                <span class="muted small"><?=(int)$d->status===1?'在售':'下架'?></span>
                <input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="sold_out" <?=($d->sold_out_today ?? 'f')==='t'?'checked':''?> aria-label="今日售罄">
                <span class="muted small">今日售罄</span>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if(!$this->data->list): ?><div class="empty"><?=$this->data->categories ? '没有符合条件的菜品' : '还没有分类，请先到「分类管理」添加'?></div><?php endif; ?>
</div>
<p class="muted small" style="text-align:center"><a href="/dish/category">分类管理</a></p>
<p class="muted small" style="text-align:center"><a href="/dish/library">从菜品库添加常见菜品 ›</a></p>
<a class="fab" href="/dish/edit<?=$cat!==''?'?cat='.h($cat):''?>">＋ 添加菜品</a>
