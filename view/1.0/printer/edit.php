<?php
/**
 * 添加/编辑打印机
 * 2026-10-25
 */
$r = $this->data->row;
?>
<form class="form" method="post" action="/printer/save" data-ajax>
    <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
    <div class="card">
        <label class="row"><span>打印机名称</span><input name="name" value="<?=h($r->name ?? '')?>" maxlength="50" placeholder="如 前台、后厨"></label>
        <label class="row"><span>品牌 <span class="muted">目前只有芯烨云打印机会自动打印订单小票</span></span>
            <select name="brand" required>
                <?php foreach ($this->data->brands as $k=>$v): ?><option value="<?=h($k)?>" <?=($r->brand ?? 'xinye')===$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>机器号 <span class="muted">打印机底部标签上的 SN</span></span><input name="sn" value="<?=h($r->sn ?? '')?>" required maxlength="64" autocapitalize="off" autocomplete="off"></label>
        <label class="row"><span>密钥</span><input name="printer_key" value="" maxlength="128" autocapitalize="off" autocomplete="off" placeholder="<?=$r ? (($r->printer_key ?? '') !== '' ? '已设置，留空不修改' : '未设置') : '打印机标签上的 KEY，没有可不填'?>"></label>
        <label class="row"><span>打印联数</span><input name="copies" type="number" inputmode="numeric" min="1" max="9" value="<?=h($r->copies ?? 1)?>" required></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 启用</label>
        </div></div>
    </div>
    <button class="btn primary block" type="submit">保存</button>
</form>
<?php if($r): ?>
    <div class="actions"><button class="btn danger" data-post="/printer/del" data-id="<?=h($r->id)?>" data-confirm="确定删除这台打印机？">删除打印机</button></div>
<?php endif; ?>
