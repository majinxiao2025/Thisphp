<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/inventory/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>门店</span>
            <select name="store_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->stores as $s): ?><option value="<?=h($s->id)?>" <?=($r->store_id ?? 0)==$s->id?'selected':''?>><?=h($s->name)?> #<?=h($s->id)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>商品名称</span><input name="title" value="<?=h($r->title ?? '')?>" required maxlength="100"></label>
        <label class="row"><span>规格</span><input name="spec" value="<?=h($r->spec ?? '')?>" maxlength="50"></label>
        <label class="row"><span>分类</span><input name="category" value="<?=h($r->category ?? '')?>" maxlength="50"></label>
        <label class="row"><span>进价(元)</span><input name="cost_price" type="number" step="0.01" min="0" value="<?=h($r->cost_price ?? '0')?>"></label>
        <label class="row"><span>售价(元)</span><input name="price" type="number" step="0.01" min="0" value="<?=h($r->price ?? '0')?>"></label>
        <div class="row"><span>库存</span><div class="muted"><?=h($r->stock ?? 0)?>（在库存查询里入库/出库修改）</div></div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/inventory">返回</a></div>
    </form>
</div>
