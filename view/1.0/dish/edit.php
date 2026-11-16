<?php $r = $this->data->row; $shop = $this->data->shop; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/dish/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <input type="hidden" name="shop_id" value="<?=h($shop->id)?>">
        <label class="row"><span>菜品名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50"></label>
        <label class="row"><span>分类</span>
            <select name="category_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->categories as $c): ?><option value="<?=h($c->id)?>" <?=($r->category_id ?? 0)==$c->id?'selected':''?>><?=h($c->name)?><?=(int)$c->status===1?'':'（已停用）'?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>价格(元)</span><input name="price" type="number" step="0.01" min="0" required value="<?=h(isset($r->price) ? cls_order::yuan($r->price) : '')?>"></label>
        <label class="row"><span>促销价(元)</span><input name="promo_price" type="number" step="0.01" min="0" value="<?=h(isset($r->promo_price) ? cls_order::yuan($r->promo_price) : '')?>" placeholder="不促销留空；低于价格才生效，显示在小程序首页促销菜品"></label>
        <label class="row"><span>餐盒费(元/份)</span><input name="box_fee" type="number" step="0.01" min="0" value="<?=h(isset($r->box_fee) ? cls_order::yuan($r->box_fee) : '')?>" placeholder="留空按店铺的<?=isset($this->data->shop->box_fee) ? '（'.h(cls_order::yuan($this->data->shop->box_fee)).' 元）' : ''?>"> <span class="muted">每份收一次；留空按店铺的，填 0 这道菜不收</span></label>
        <div class="row"><span>图片</span><div class="upload-row">
            <input name="image" id="dish-image" value="<?=h($r->image ?? '')?>" maxlength="255" placeholder="https://... 或点右边上传" aria-label="图片地址">
            <button type="button" class="btn sm" data-upload="dish" data-target="dish-image">上传图片</button>
        </div></div>
        <div class="row"><span>预览</span><div><img id="dish-preview" class="logo" style="width:120px;height:120px" src="<?=h($r->image ?? '')?>" alt="" <?=empty($r->image)?'hidden':''?>></div></div>
        <label class="row"><span>描述</span><input name="description" value="<?=h($r->description ?? '')?>" maxlength="100"></label>
        <div class="row"><span>套餐内容 <span class="muted">套餐才填</span></span><div>
            <input type="hidden" name="combo" id="dish-combo" value="<?=h(cls_order::comboJson($r->combo ?? ''))?>">
            <div data-dish-combo="dish-combo"></div>
            <p class="muted small">一样一行，如 香辣鸡腿堡 1 个、薯条(中) 1 个、可乐(中) 1 个。小票上在菜名下面一样一行竖着打印，后台订单详情也显示；下单时存快照，改了不影响已下的单。</p>
        </div></div>
        <div class="row"><span>规格/口味</span><div>
            <input type="hidden" name="options" id="dish-options" value="<?=h(json_encode($r->options ?? [],JSON_UNESCAPED_UNICODE))?>">
            <div data-dish-options="dish-options"></div>
            <p class="muted small">如 份量（小份/大份 +3 元）、辣度（不辣/微辣/中辣）、加料（可多选：加蛋 +1 元，可限定最少、最多选几个，如双拼「任选 1 款」最少 1 最多 1）。必选的单选分组，顾客端默认选第一项；价格 + 加价 就是顾客实付单价。</p>
        </div></div>
        <label class="row"><span>每日限量</span><input name="daily_limit" type="number" min="0" value="<?=h($r->daily_limit ?? 0)?>" placeholder="0 为不限"> <span class="muted">0 为不限，每天按北京时间从 0 点重新计数</span></label>
        <?php $imgs = is_array($r->images ?? null) ? array_values($r->images) : []; ?>
        <div class="row"><span>下单限制</span><div class="checks">
            <label>起购 <input name="min_buy" type="number" min="1" max="99" value="<?=h($r->min_buy ?? 1)?>" style="width:70px"> 份</label>
            <label>每单限购 <input name="max_buy" type="number" min="0" max="99" value="<?=h($r->max_buy ?? 0)?>" style="width:70px"> 份 <span class="muted">0 为不限</span></label>
            <label><input type="checkbox" name="not_alone" value="1" <?=(int)($r->not_alone ?? 0)===1?'checked':''?>> 单点不送 <span class="muted">（如米饭、饮料：只点这类菜不能下单）</span></label>
        </div></div>
        <label class="row"><span>可售时间段</span><input name="sale_periods" value="<?=h(clr_dish::periodsText($r->sale_periods ?? []))?>" maxlength="200" placeholder="留空为全天可售；如 06:00-10:00, 16:00-20:00"></label>
        <div class="row"><span>标签 / 单位</span><div class="checks">
            <label>标签 <input name="tag" value="<?=h($r->tag ?? '')?>" maxlength="4" placeholder="如 热卖、新品" style="width:110px"></label>
            <label>单位 <input name="unit" value="<?=h($r->unit ?? '')?>" maxlength="4" placeholder="如 份、碗、杯" style="width:110px"></label>
            <span class="muted">标签显示在小程序菜品名旁边，单位显示在价格后面（¥15/份）</span>
        </div></div>
        <div class="row"><span>更多图片</span><div>
            <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="upload-row" style="margin-bottom:6px"><input name="images[]" id="dish-img-<?=$i?>" value="<?=h($imgs[$i] ?? '')?>" maxlength="255" placeholder="第 <?=$i + 2?> 张图，https://... 或点右边上传" aria-label="更多图片 <?=$i + 1?>"><button type="button" class="btn sm" data-upload="dish" data-target="dish-img-<?=$i?>">上传图片</button></div>
            <?php endfor; ?>
            <p class="muted small">顾客点菜品图时，主图和这些图左右滑动查看，下面显示商品详情</p>
        </div></div>
        <label class="row"><span>商品详情</span><textarea name="detail" rows="3" maxlength="1000" placeholder="选填，如 食材、做法、分量说明"><?=h($r->detail ?? '')?></textarea></label>
        <label class="row"><span>月销量</span><input name="monthly_sales" type="number" min="0" value="<?=h($r->monthly_sales ?? 0)?>"></label>
        <label class="row"><span>排序</span><input name="sort" type="number" value="<?=h($r->sort ?? 0)?>" placeholder="数字越小越靠前"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 上架</label>
            <label><input type="checkbox" name="hidden" value="1" <?=(int)($r->hidden ?? 0)===1?'checked':''?>> 在点餐页隐藏 <span class="muted">（小程序菜单和首页都不显示，也不能下单）</span></label>
            <label><input type="checkbox" name="free_delivery" value="1" <?=(int)($r->free_delivery ?? 0)===1?'checked':''?>> 免配送费 <span class="muted">（订单里全是免配送费菜品时不收配送费）</span></label>
            <label><input type="checkbox" name="is_recommend" value="1" <?=(int)($r->is_recommend ?? 0)===1?'checked':''?>> 推荐 <span class="muted">（显示在小程序首页「推荐菜品」，每校最多 8 个，按商家排序）</span></label>
        </div></div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/dish?shop_id=<?=h($shop->id)?>">返回</a></div>
    </form>
</div>
<script src="<?=h($this->asset('js/dish-options.js'))?>"></script>
<script src="<?=h($this->asset('js/dish-combo.js'))?>"></script>
<script>
// 图片地址改了就刷新预览
document.getElementById('dish-image').addEventListener('input', function () {
    var img = document.getElementById('dish-preview');
    img.hidden = !this.value;
    img.src = this.value;
});
</script>
