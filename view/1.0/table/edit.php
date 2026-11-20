<?php
/**
 * 添加/编辑桌台
 * 2026-11-20
 */
$r = $this->data->row;
?>
<form class="form" method="post" action="/table/save" data-ajax>
    <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
    <div class="card">
        <label class="row"><span>桌号 <span class="muted">印在桌码和小票上，如 A1、3号桌、包间1</span></span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="20" autocomplete="off"></label>
        <label class="row"><span>座位数 <span class="muted">可不填</span></span><input name="seats" type="number" inputmode="numeric" min="0" max="99" value="<?=h((int)($r->seats ?? 0) ?: '')?>"></label>
        <label class="row"><span>排序 <span class="muted">越小越靠前</span></span><input name="sort" type="number" inputmode="numeric" min="0" max="9999" value="<?=h($r->sort ?? 0)?>"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 启用（停用后顾客扫码不能点餐）</label>
        </div></div>
    </div>
    <button class="btn primary block" type="submit">保存</button>
</form>
<?php if($r): ?>
    <div class="actions">
        <a class="btn" href="/table/codes?id=<?=h($r->id)?>" target="_blank">查看/打印桌码</a>
        <button class="btn danger" data-post="/table/del" data-id="<?=h($r->id)?>" data-confirm="确定删除桌台「<?=h($r->name)?>」？已打印的桌码会失效">删除桌台</button>
    </div>
<?php endif; ?>
