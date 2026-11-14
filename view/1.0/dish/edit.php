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
        <div class="row"><span>规格/口味</span><div>
            <input type="hidden" name="options" id="dish-options" value="<?=h(json_encode($r->options ?? [],JSON_UNESCAPED_UNICODE))?>">
            <div data-dish-options="dish-options"></div>
            <p class="muted small">如 份量（小份/大份 +3 元）、辣度（不辣/微辣/中辣）、加料（可多选：加蛋 +1 元）。必选的单选分组，顾客端默认选第一项；价格 + 加价 就是顾客实付单价。</p>
        </div></div>
        <label class="row"><span>每日限量</span><input name="daily_limit" type="number" min="0" value="<?=h($r->daily_limit ?? 0)?>" placeholder="0 为不限"> <span class="muted">0 为不限，每天按北京时间从 0 点重新计数</span></label>
        <label class="row"><span>月销量</span><input name="monthly_sales" type="number" min="0" value="<?=h($r->monthly_sales ?? 0)?>"></label>
        <label class="row"><span>排序</span><input name="sort" type="number" value="<?=h($r->sort ?? 0)?>" placeholder="数字越小越靠前"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 上架</label>
            <label><input type="checkbox" name="free_delivery" value="1" <?=(int)($r->free_delivery ?? 0)===1?'checked':''?>> 免配送费 <span class="muted">（订单里全是免配送费菜品时不收配送费）</span></label>
            <label><input type="checkbox" name="is_recommend" value="1" <?=(int)($r->is_recommend ?? 0)===1?'checked':''?>> 推荐 <span class="muted">（显示在小程序首页「推荐菜品」，每校最多 8 个，按商家排序）</span></label>
        </div></div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/dish?shop_id=<?=h($shop->id)?>">返回</a></div>
    </form>
</div>
<script src="<?=h($this->asset('js/dish-options.js'))?>"></script>
<script>
// 图片地址改了就刷新预览
document.getElementById('dish-image').addEventListener('input', function () {
    var img = document.getElementById('dish-preview');
    img.hidden = !this.value;
    img.src = this.value;
});
</script>
