<?php
/**
 * 通用菜品库：按店铺类型 → 分类列出常见菜品和参考价，可搜索；点「选用」进添加菜品页带入，「整类加入」把整个分类加进本店（默认下架）
 * 2026-11-21
 */
$types = $this->data->types;
?>
<div class="notice">常见小店的菜名、规格和参考价，方便快速录菜单。价格只是参考，请按本店定价修改；菜品库不带图片，请上传自己店里的照片。</div>
<form class="search" onsubmit="return false">
    <input id="lib-kw" type="search" placeholder="搜索菜名，如 牛肉面、炒饭" aria-label="搜索菜品库">
</form>
<nav class="cats" id="lib-types">
    <?php $i = 0; foreach ($types as $type => $cats): ?><a href="#type-<?=$i++?>"><?=h($type)?></a><?php endforeach; ?>
</nav>
<?php $i = 0; foreach ($types as $type => $cats): ?>
    <h2 class="lib-type" id="type-<?=$i++?>" style="margin:18px 4px 8px;font-size:16px"><?=h($type)?></h2>
    <?php foreach ($cats as $category => $dishes): ?>
        <div class="cells lib-cat">
            <div class="cell" style="background:#faf7f8">
                <b class="grow"><?=h($category)?> <span class="muted small"><?=count($dishes)?> 道</span></b>
                <button class="btn sm" type="button" data-post="/dish/library_import" data-type="<?=h($type)?>" data-category="<?=h($category)?>" data-confirm="把「<?=h($category)?>」的 <?=count($dishes)?> 道菜加入本店？加入后默认下架，本店已有的同名菜会跳过。">整类加入</button>
            </div>
            <?php foreach ($dishes as $d): ?>
                <a class="cell lib-dish" href="/dish/edit?lib=<?=h($d->id)?>" style="color:inherit" data-name="<?=h($d->name)?>">
                    <span class="grow"><?=h($d->name)?><?php if($d->has): ?> <span class="tag">本店已有</span><?php endif; ?><br>
                        <span class="muted small">参考价 ¥<?=h($this->yuan($d->price))?><?=$d->unit!==''?' / '.h($d->unit):''?><?=$d->spec!==''?' · '.h($d->spec):''?><?=$d->description!==''?' · '.h($d->description):''?></span></span>
                    <span class="arrow">选用 ›</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
<?php endforeach; ?>
<?php if(!$types): ?><div class="cells"><div class="empty">菜品库还没有数据</div></div><?php endif; ?>
<script>
//按菜名在本页过滤：没有匹配菜品的分类整块隐藏
(function(){
    var kw = document.getElementById('lib-kw');
    kw.addEventListener('input', function(){
        var v = kw.value.trim();
        document.querySelectorAll('.lib-cat').forEach(function(cat){
            var any = false;
            cat.querySelectorAll('.lib-dish').forEach(function(a){
                var hit = !v || a.getAttribute('data-name').indexOf(v) !== -1;
                a.style.display = hit ? '' : 'none';
                any = any || hit;
            });
            cat.style.display = any ? '' : 'none';
        });
        document.querySelectorAll('.lib-type').forEach(function(h){ h.style.display = v ? 'none' : ''; });
        document.getElementById('lib-types').style.display = v ? 'none' : '';
    });
})();
</script>
