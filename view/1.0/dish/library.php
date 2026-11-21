<?php
/**
 * 通用菜品库（2026-11-21）：上面按业态切换、品类筛选，再按标签（荤素、辣、时段、主料）筛选，搜索也匹配别名
 * 勾选几道菜，底部「加入本店」一次加进来（默认下架）；点菜名进添加菜品页带入（edit?lib=）
 * 全部菜品一次输出，筛选都在页面上做，切换不用重新加载
 */
$bizs = $this->data->bizs;
$tagChoices = ['荤','素','辣','早餐','夜宵','猪肉','牛肉','鸡肉','海鲜','蛋','饮品','甜品'];
$first = array_key_first($bizs);
?>
<style>
.lib-tabs{display:flex;gap:6px;overflow-x:auto;padding:2px 2px 8px;-webkit-overflow-scrolling:touch}
.lib-tabs button,.lib-chips button{flex:none;border:1px solid var(--border);background:#fff;border-radius:16px;padding:6px 12px;font-size:14px;color:var(--text);cursor:pointer}
.lib-tabs button.on{background:var(--primary);border-color:var(--primary);color:#fff}
.lib-chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 2px 8px}
.lib-chips button{padding:4px 10px;font-size:13px}
.lib-chips button.on{border-color:var(--primary);color:var(--primary);font-weight:600}
.lib-dish{display:flex;align-items:flex-start;gap:10px}
.lib-dish input{width:20px;height:20px;margin-top:2px;flex:none}
.lib-bar{position:sticky;bottom:calc(60px + env(safe-area-inset-bottom,0px));display:flex;align-items:center;gap:10px;padding:10px 12px;margin:12px 0;background:#fff;border-radius:12px;box-shadow:0 4px 16px rgba(0,0,0,.12)}
.lib-bar .grow{flex:1}
</style>
<div class="notice">常见小店的菜名、规格和参考价（共 <?=h($this->data->count)?> 道），方便快速录菜单。价格只是参考，请按本店定价修改；有示意图的会一起带入，最好换成自己店里的照片。</div>
<form class="search" onsubmit="return false">
    <input id="lib-kw" type="search" placeholder="搜菜名，如 番茄炒蛋、牛肉面" aria-label="搜索菜品库">
</form>
<div class="lib-tabs" id="lib-bizs" role="tablist" aria-label="业态">
    <?php foreach ($bizs as $pid => $b): ?><button type="button" data-biz="<?=h($pid)?>" class="<?=$pid===$first?'on':''?>"><?=h($b['name'])?></button><?php endforeach; ?>
</div>
<div class="lib-chips" id="lib-cats" aria-label="品类">
    <button type="button" data-cat="" class="on">全部品类</button>
    <?php foreach ($bizs as $pid => $b): foreach ($b['cats'] as $cid => $c): ?><button type="button" data-cat="<?=h($cid)?>" data-of="<?=h($pid)?>"><?=h($c['name'])?></button><?php endforeach; endforeach; ?>
</div>
<div class="lib-chips" id="lib-tags" aria-label="标签">
    <?php foreach ($tagChoices as $t): ?><button type="button" data-tag="<?=h($t)?>"><?=h($t)?></button><?php endforeach; ?>
</div>
<form method="post" action="/dish/library_add" data-ajax id="lib-form">
    <?php foreach ($bizs as $pid => $b): foreach ($b['cats'] as $cid => $c): ?>
        <div class="cells lib-cat" data-biz="<?=h($pid)?>" data-cat="<?=h($cid)?>">
            <div class="cell" style="background:#faf7f8">
                <b class="grow"><?=h($c['name'])?> <span class="muted small"><?=count($c['dishes'])?> 道</span></b>
                <button class="btn sm lib-all" type="button">全选</button>
            </div>
            <?php foreach ($c['dishes'] as $d): $range = (int)$d->price_min && (int)$d->price_max !== (int)$d->price_min ? '¥'.$this->yuan($d->price_min).'–'.$this->yuan($d->price_max) : '¥'.$this->yuan($d->price_min ?: $d->price); ?>
                <label class="cell lib-dish" data-name="<?=h($d->name.' '.implode(' ',$d->aliases))?>" data-tags="<?=h(implode(' ',$d->tags))?>">
                    <input type="checkbox" name="ids[]" value="<?=h($d->id)?>">
                    <?php if(($d->image ?? '') !== ''): ?><img src="<?=h($d->image)?>" alt="" width="44" height="44" loading="lazy" style="flex:none;border-radius:6px;object-fit:cover"><?php endif; ?>
                    <span class="grow"><?=h($d->name)?><?php if($d->has): ?> <span class="tag">本店已有</span><?php endif; ?><br>
                        <span class="muted small">参考价 <?=h($range)?><?=$d->unit!==''?' / '.h($d->unit):''?><?=$d->spec!==''?' · '.h($d->spec):''?><?=$d->description!==''?' · '.h($d->description):''?></span></span>
                    <a class="arrow" href="/dish/edit?lib=<?=h($d->id)?>" onclick="event.stopPropagation()">选用 ›</a>
                </label>
            <?php endforeach; ?>
        </div>
    <?php endforeach; endforeach; ?>
    <div class="cells" id="lib-empty" hidden><div class="empty">没有符合条件的菜品，换个关键词或标签试试</div></div>
    <div class="lib-bar">
        <span class="grow">已选 <b id="lib-n">0</b> 道 <span class="muted small">加入后默认下架</span></span>
        <button class="btn primary sm" type="submit" id="lib-submit" disabled>加入本店</button>
    </div>
</form>
<?php if(!$bizs): ?><div class="cells"><div class="empty">菜品库还没有数据</div></div><?php endif; ?>
<script>
(function(){
    var biz = '<?=h($first ?? '')?>', cat = '', tags = [], kw = '';
    var $ = function(s){ return document.querySelectorAll(s); };
    function render(){
        //品类小标签只显示当前业态的；搜索时跨业态找
        $('#lib-cats [data-of]').forEach(function(b){ b.style.display = (kw || b.dataset.of === biz) ? '' : 'none'; });
        var shown = 0;
        $('.lib-cat').forEach(function(box){
            var inScope = kw ? true : (box.dataset.biz === biz && (!cat || box.dataset.cat === cat));
            var any = false;
            box.querySelectorAll('.lib-dish').forEach(function(d){
                var ok = inScope && (!kw || d.dataset.name.indexOf(kw) !== -1)
                    && tags.every(function(t){ return (' ' + d.dataset.tags + ' ').indexOf(' ' + t + ' ') !== -1; });
                d.style.display = ok ? '' : 'none';
                if (ok) { any = true; shown++; }
            });
            box.style.display = any ? '' : 'none';
        });
        document.getElementById('lib-empty').hidden = shown > 0;
    }
    function count(){
        var n = $('#lib-form input[name="ids[]"]:checked').length;
        document.getElementById('lib-n').textContent = n;
        document.getElementById('lib-submit').disabled = n === 0;
    }
    $('#lib-bizs button').forEach(function(b){ b.addEventListener('click', function(){
        biz = b.dataset.biz; cat = '';
        $('#lib-bizs button').forEach(function(x){ x.classList.toggle('on', x === b); });
        $('#lib-cats button').forEach(function(x){ x.classList.toggle('on', x.dataset.cat === ''); });
        render();
    }); });
    $('#lib-cats button').forEach(function(b){ b.addEventListener('click', function(){
        cat = b.dataset.cat;
        $('#lib-cats button').forEach(function(x){ x.classList.toggle('on', x === b); });
        render();
    }); });
    $('#lib-tags button').forEach(function(b){ b.addEventListener('click', function(){
        var t = b.dataset.tag, i = tags.indexOf(t);
        if (i === -1) tags.push(t); else tags.splice(i, 1);
        b.classList.toggle('on', i === -1);
        render();
    }); });
    document.getElementById('lib-kw').addEventListener('input', function(e){ kw = e.target.value.trim(); render(); });
    //全选：只选这个品类里当前看得到的
    $('.lib-all').forEach(function(b){ b.addEventListener('click', function(){
        var boxes = Array.prototype.filter.call(b.closest('.lib-cat').querySelectorAll('.lib-dish'), function(d){ return d.style.display !== 'none'; })
            .map(function(d){ return d.querySelector('input'); });
        var all = boxes.every(function(i){ return i.checked; });
        boxes.forEach(function(i){ i.checked = !all; });
        count();
    }); });
    document.getElementById('lib-form').addEventListener('change', count);
    render(); count();
})();
</script>
