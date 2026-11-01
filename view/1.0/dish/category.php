<?php
/**
 * 分类管理：改名、排序、启停、必点、删除(有菜品的不能删)
 * 2026-10-25
 */
?>
<div class="card">
    <h2>添加分类</h2>
    <form class="cate-form form" method="post" action="/dish/category_save" data-ajax>
        <input type="hidden" name="status" value="1">
        <input name="name" required maxlength="20" placeholder="分类名称，如 招牌菜">
        <input name="sort" type="number" inputmode="numeric" value="0" aria-label="排序">
        <label class="small"><input type="checkbox" name="required" value="1"> 必点</label>
        <button class="btn primary sm" type="submit">添加</button>
    </form>
</div>
<div class="card">
    <h2>全部分类 <span class="muted">排序小的在前；停用后顾客看不到这个分类；勾了「必点」的分类算一组，顾客至少要从其中一个分类选一份收钱的菜才能下单（如番茄麻辣烫、麻辣拌、麻辣烫都勾上就是三选一）</span></h2>
    <?php foreach ($this->data->categories as $c): ?>
        <form class="cate-form form" method="post" action="/dish/category_save" data-ajax style="padding:10px 0;border-bottom:1px solid var(--line)">
            <input type="hidden" name="id" value="<?=h($c->id)?>">
            <input name="name" value="<?=h($c->name)?>" required maxlength="20" aria-label="分类名称">
            <input name="sort" type="number" inputmode="numeric" value="<?=h($c->sort)?>" aria-label="排序">
            <label class="small"><input type="checkbox" name="status" value="1" <?=(int)$c->status===1?'checked':''?>> 启用</label>
            <label class="small"><input type="checkbox" name="required" value="1" <?=(int)($c->required ?? 0)===1?'checked':''?>> 必点</label>
            <a class="small" href="/dish?cat=<?=h($c->id)?>"><?=h($c->dish_num)?> 个菜品</a>
            <button class="btn sm" type="submit">保存</button>
            <button class="link danger small" type="button" data-post="/dish/category_del" data-id="<?=h($c->id)?>" data-confirm="确定删除分类「<?=h($c->name)?>」？">删除</button>
        </form>
    <?php endforeach; ?>
    <?php if(!$this->data->categories): ?><div class="empty">还没有分类</div><?php endif; ?>
</div>
