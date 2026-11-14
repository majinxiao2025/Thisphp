<?php
/**
 * 添加/编辑菜品
 * 2026-10-25
 */
$r = $this->data->row; $cat = $r ? (int)$r->category_id : $this->data->cat;
?>
<form class="form" method="post" action="/dish/save" data-ajax>
    <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
    <div class="card">
        <label class="row"><span>菜品名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50"></label>
        <label class="row"><span>分类</span>
            <select name="category_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->categories as $c): ?><option value="<?=h($c->id)?>" <?=$cat===(int)$c->id?'selected':''?>><?=h($c->name)?><?=(int)$c->status===1?'':'（已停用）'?></option><?php endforeach; ?>
            </select>
        </label>
        <div class="two">
            <label class="row"><span>价格(元)</span><input name="price" type="number" inputmode="decimal" step="0.01" min="0" required value="<?=h(isset($r->price) ? $this->yuan($r->price) : '')?>"></label>
            <label class="row"><span>促销价(元) <span class="muted">不促销留空</span></span><input name="promo_price" type="number" inputmode="decimal" step="0.01" min="0" value="<?=h(isset($r->promo_price) ? $this->yuan($r->promo_price) : '')?>" placeholder="低于价格才生效"></label>
            <label class="row"><span>餐盒费(元/份) <span class="muted">留空按店铺的，填 0 不收</span></span><input name="box_fee" type="number" inputmode="decimal" step="0.01" min="0" value="<?=h(isset($r->box_fee) ? $this->yuan($r->box_fee) : '')?>" placeholder="留空按店铺的"></label>
        </div>
        <label class="row"><span>排序 <span class="muted">小的在前</span></span><input name="sort" type="number" inputmode="numeric" value="<?=h($r->sort ?? 0)?>"></label>
        <div class="row"><span>图片</span><div class="upload-row">
            <input name="image" id="dish-image" data-preview value="<?=h($r->image ?? '')?>" maxlength="255" placeholder="点右边上传图片" aria-label="图片地址">
            <button type="button" class="btn sm" data-upload="dish" data-target="dish-image">上传</button>
        </div></div>
        <label class="row"><span>描述</span><input name="description" value="<?=h($r->description ?? '')?>" maxlength="100" placeholder="如 微辣、份量大"></label>
        <div class="row"><span>规格/口味 <span class="muted">选填</span></span><div>
            <input type="hidden" name="options" id="dish-options" value="<?=h(json_encode($r->options ?? [],JSON_UNESCAPED_UNICODE))?>">
            <div data-dish-options="dish-options"></div>
            <p class="muted small">如 份量（小份/大份 +3 元）、辣度（不辣/微辣）、加料（可多选：加蛋 +1 元）。顾客选的规格会印在小票上。</p>
        </div></div>
        <label class="row"><span>每日限量 <span class="muted">0 为不限</span></span><input name="daily_limit" type="number" inputmode="numeric" min="0" value="<?=h($r->daily_limit ?? 0)?>"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 上架在售</label>
            <label><input type="checkbox" name="shop_recommend" value="1" <?=(int)($r->shop_recommend ?? 0)===1?'checked':''?>> 店内推荐 <span class="muted">（小程序首页本店下面优先显示，标「推荐」）</span></label>
        </div></div>
        <?php if((int)($r->free_delivery ?? 0)===1): ?><p class="muted small">此菜品由平台设为「免配送费」</p><?php endif; ?>
    </div>
    <button class="btn primary block" type="submit">保存</button>
</form>
<?php if($r): ?>
    <div class="actions"><button class="btn danger" data-post="/dish/del" data-id="<?=h($r->id)?>" data-confirm="确定删除「<?=h($r->name)?>」？">删除菜品</button></div>
<?php endif; ?>
<script src="<?=h($this->asset('js/dish-options.js'))?>"></script>
