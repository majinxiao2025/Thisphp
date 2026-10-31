<?php
/**
 * 菜品管理：选店铺 → 分类管理 + 菜品列表(qd_category / qd_dish，金额分→元显示)
 * 2026-10-23
 */
$f = $this->data->f; $shop = $this->data->shop; $y = fn($c) => cls_order::yuan($c);
?>
<div class="card">
    <form class="filter" method="get" action="/dish">
        <label>店铺
            <select name="shop_id" onchange="this.form.submit()">
                <option value="">请选择店铺</option>
                <?php foreach ($this->data->shops as $s): ?>
                    <option value="<?=h($s->id)?>" <?=$shop && (int)$shop->id===(int)$s->id?'selected':''?>><?=h($s->name)?>（<?=h($s->dish_num)?> 个菜品<?=(int)$s->recommend_num ? '，'.h($s->recommend_num).' 个推荐' : ''?>）</option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if($shop): ?>
            <label>分类
                <select name="category_id">
                    <option value="">全部</option>
                    <?php foreach ($this->data->categories as $c): ?><option value="<?=h($c->id)?>" <?=($f['category_id'] ?? '')==$c->id?'selected':''?>><?=h($c->name)?></option><?php endforeach; ?>
                </select>
            </label>
            <label>状态
                <select name="status">
                    <option value="">不限</option>
                    <option value="1" <?=($f['status'] ?? '')==='1'?'selected':''?>>上架</option>
                    <option value="0" <?=($f['status'] ?? '')==='0'?'selected':''?>>下架</option>
                </select>
            </label>
            <label>推荐
                <select name="recommend">
                    <option value="">不限</option>
                    <option value="1" <?=($f['recommend'] ?? '')==='1'?'selected':''?>>推荐</option>
                    <option value="0" <?=($f['recommend'] ?? '')==='0'?'selected':''?>>不推荐</option>
                </select>
            </label>
            <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="菜品名称"></label>
            <button class="btn primary">筛选</button>
        <?php endif; ?>
    </form>
</div>
<?php if(!$shop): ?>
    <div class="card empty">请先选择一家店铺</div>
<?php else: ?>
<div class="card">
    <h2>分类 <span class="muted">（顾客端按排序从小到大显示；停用的分类及其菜品顾客端不显示）</span></h2>
    <div class="table-wrap">
        <table>
            <tr><th>分类名称 / 排序 / 启用</th><th>菜品数</th><th>操作</th></tr>
            <?php foreach ($this->data->categories as $c): ?>
                <tr>
                    <td>
                        <form class="filter" method="post" action="/dish/category_save" data-ajax>
                            <input type="hidden" name="id" value="<?=h($c->id)?>">
                            <input type="hidden" name="shop_id" value="<?=h($shop->id)?>">
                            <input name="name" value="<?=h($c->name)?>" required maxlength="20" aria-label="分类名称">
                            <input name="sort" type="number" value="<?=h($c->sort)?>" style="width:80px" aria-label="排序">
                            <label><input type="checkbox" name="status" value="1" <?=(int)$c->status===1?'checked':''?>> 启用</label>
                            <button class="btn sm" type="submit">保存</button>
                        </form>
                    </td>
                    <td><a href="/dish?shop_id=<?=h($shop->id)?>&category_id=<?=h($c->id)?>"><?=h($c->dish_num)?></a></td>
                    <td><button class="link danger" data-post="/dish/category_del" data-id="<?=h($c->id)?>" data-confirm="确定删除分类「<?=h($c->name)?>」？">删除</button></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="3">
                    <form class="filter" method="post" action="/dish/category_save" data-ajax>
                        <input type="hidden" name="shop_id" value="<?=h($shop->id)?>">
                        <input type="hidden" name="status" value="1">
                        <input name="name" required maxlength="20" placeholder="新分类名称">
                        <input name="sort" type="number" value="0" style="width:80px" aria-label="排序">
                        <button class="btn primary sm" type="submit">添加分类</button>
                    </form>
                </td>
            </tr>
        </table>
    </div>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/dish/edit?shop_id=<?=h($shop->id)?>">添加菜品</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>图片</th><th>菜品名称</th><th>分类</th><th>价格</th><th>月销</th><th>排序</th><th>上架</th><th>今日售罄</th><th>免配送费</th><th>推荐</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $d): ?>
                <tr>
                    <td><?php if($d->image): ?><img class="logo" src="<?=h($d->image)?>" alt="" loading="lazy"><?php else: ?><div class="logo"></div><?php endif; ?></td>
                    <td><?=h($d->name)?><?php if($d->description): ?><br><span class="muted"><?=h($d->description)?></span><?php endif; ?>
                        <?php $opts = is_array($d->options ?? null) ? $d->options : []; if($opts): ?><br><span class="muted">规格：<?=h(implode('；',array_map(fn($g)=>$g->name.'('.implode('/',array_map(fn($i)=>$i->name,(array)$g->items)).')',$opts)))?></span><?php endif; ?>
                        <?php if((int)($d->daily_limit ?? 0) > 0): ?><br><span class="muted">每日限量 <?=h($d->daily_limit)?> 份</span><?php endif; ?></td>
                    <td><?=h($d->category_name ?: '-')?></td>
                    <td><?php if($d->promo_price !== null && (int)$d->promo_price < (int)$d->price): ?>¥<?=h($y($d->promo_price))?> <s class="muted">¥<?=h($y($d->price))?></s><br><span class="muted">促销</span><?php else: ?>¥<?=h($y($d->price))?><?php endif; ?></td>
                    <td><?=h($d->monthly_sales)?></td>
                    <td><?=h($d->sort)?></td>
                    <td><input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="status" <?=(int)$d->status===1?'checked':''?> aria-label="上架"></td>
                    <td><input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="sold_out" <?=($d->sold_out_today ?? 'f')==='t'?'checked':''?> aria-label="今日售罄"></td>
                    <td><input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="free_delivery" <?=(int)$d->free_delivery===1?'checked':''?> aria-label="免配送费"></td>
                    <td><input class="switch" type="checkbox" data-toggle="/dish/toggle" data-id="<?=h($d->id)?>" data-field="is_recommend" <?=(int)$d->is_recommend===1?'checked':''?> aria-label="推荐"></td>
                    <td><div class="ops">
                        <a href="/dish/edit?id=<?=h($d->id)?>">编辑</a>
                        <button class="link danger" data-post="/dish/del" data-id="<?=h($d->id)?>" data-confirm="确定删除「<?=h($d->name)?>」？">删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">没有符合条件的菜品</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
<?php endif; ?>
