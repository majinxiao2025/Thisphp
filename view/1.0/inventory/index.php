<?php $f = $this->data->f; $t = $this->data->total; ?>
<div class="card">
    <form class="filter" method="get" action="/inventory">
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="商品名称/分类/规格"></label>
        <label><input name="store_id" value="<?=h($f['store_id'] ?? '')?>" placeholder="门店ID" style="width:90px" inputmode="numeric"></label>
        <label><input type="checkbox" name="zero" value="1" <?=($f['zero'] ?? '')==='1'?'checked':''?>> 只看0库存</label>
        <button class="btn primary">查询</button>
    </form>
</div>
<div class="stats" style="margin-bottom:16px">
    <div class="stat"><span class="muted">商品总数</span><b><?=h($t->goods ?? 0)?></b></div>
    <div class="stat"><span class="muted">库存总量</span><b><?=h($t->stock ?? 0)?></b></div>
    <div class="stat"><span class="muted">总进价(元)</span><b><?=h($t->cost ?? 0)?></b></div>
    <div class="stat"><span class="muted">总售价(元)</span><b><?=h($t->amount ?? 0)?></b></div>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/inventory/edit">添加商品</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>商品信息</th><th>规格</th><th>分类</th><th>进价/售价</th><th>商品库存</th><th>最新库存变动时间</th><th>入库 / 出库 / 盘点</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $g): ?>
                <tr>
                    <td><?=h($g->title)?><br><span class="muted"><?=h($g->store_name)?> #<?=h($g->store_id)?></span></td>
                    <td><?=h($g->spec ?: '-')?></td>
                    <td><?=h($g->category ?: '-')?></td>
                    <td>¥<?=h($g->cost_price)?> / ¥<?=h($g->price)?></td>
                    <td><b style="color:<?=(int)$g->stock===0?'var(--danger)':'inherit'?>"><?=h($g->stock)?></b></td>
                    <td><?=h($g->stock_at ? substr($g->stock_at,0,16) : '-')?></td>
                    <td>
                        <form class="filter" method="post" action="/inventory/change" data-ajax>
                            <input type="hidden" name="goods_id" value="<?=h($g->id)?>">
                            <select name="type" aria-label="变动类型"><?php foreach ($this->data->types as $k => $v): ?><option value="<?=h($k)?>"><?=h($v)?></option><?php endforeach; ?></select>
                            <input name="num" type="number" min="0" required style="width:80px" placeholder="数量" aria-label="数量">
                            <input name="remark" maxlength="100" style="width:110px" placeholder="备注" aria-label="备注">
                            <button class="btn sm" type="submit">提交</button>
                        </form>
                    </td>
                    <td><div class="ops">
                        <a href="/inventory/edit?id=<?=h($g->id)?>">编辑</a>
                        <?php if($this->can('plugin/stock_log')): ?><a href="/inventory/log?goods_id=<?=h($g->id)?>">变动记录</a><?php endif; ?>
                        <button class="link danger" data-post="/inventory/del" data-id="<?=h($g->id)?>" data-confirm="确定删除该商品？">删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无商品</div><?php endif; ?>
    </div>
    <p class="muted">盘点调整的数量填盘点后的实际库存；入库、出库填变动数量。</p>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
