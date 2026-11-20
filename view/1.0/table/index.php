<?php
/**
 * 桌台列表：开关启用，点进编辑，批量添加，打印桌码
 * 2026-11-20
 */
?>
<?php if(!$this->data->dinein): ?><div class="notice">平台还没给本店开通堂食，可以先建桌台、打印桌码，开通后顾客扫码就能点餐。需要开通请联系平台。</div><?php endif; ?>
<div class="cells">
    <?php foreach ($this->data->list as $t): ?>
        <div class="cell">
            <a class="grow" href="/table/edit?id=<?=h($t->id)?>" style="color:inherit">
                <b><?=h($t->name)?></b><?php if((int)$t->seats > 0): ?> <span class="muted small"><?=h($t->seats)?> 座</span><?php endif; ?>
            </a>
            <a class="btn sm" href="/table/codes?id=<?=h($t->id)?>" target="_blank">桌码</a>
            <input class="switch" type="checkbox" data-toggle="/table/toggle" data-id="<?=h($t->id)?>" data-field="status" <?=(int)$t->status===1?'checked':''?> aria-label="启用">
        </div>
    <?php endforeach; ?>
    <?php if(!$this->data->list): ?><div class="empty">还没有桌台，可以用下面的「批量添加」一次加好</div><?php endif; ?>
</div>
<?php if($this->data->list): ?>
    <a class="btn block" href="/table/codes" target="_blank">打印全部桌码（启用中的）</a>
    <?php if((string)($this->config->wechat->table_link ?? '') !== ''): ?><a class="btn block" href="/table/codes?type=link" target="_blank" style="margin-top:8px">打印全部普通二维码</a><?php endif; ?>
    <p class="muted small">桌码只跟桌台有关，改桌号不用重新打印；删掉再添加的桌台要重新打印。停用的桌台顾客扫码不能点餐。</p>
<?php endif; ?>
<form class="form card" method="post" action="/table/batch" data-ajax style="margin-top:12px">
    <h2>批量添加 <span class="muted">如 A1 ~ A10，已有的桌号会跳过</span></h2>
    <label class="row"><span>桌号前缀 <span class="muted">可不填，如 A、包间</span></span><input name="prefix" maxlength="10" autocomplete="off"></label>
    <div style="display:flex;gap:10px">
        <label class="row" style="flex:1"><span>起始编号</span><input name="from" type="number" inputmode="numeric" min="0" max="9999" value="1" required></label>
        <label class="row" style="flex:1"><span>结束编号</span><input name="to" type="number" inputmode="numeric" min="0" max="9999" value="10" required></label>
    </div>
    <button class="btn primary block" type="submit">批量添加</button>
</form>
<a class="fab" href="/table/edit">＋ 添加桌台</a>
