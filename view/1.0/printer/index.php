<?php
/**
 * 打印机列表：开关启用，点进编辑
 * 2026-10-25
 */
?>
<div class="cells">
    <?php foreach ($this->data->list as $p): ?>
        <div class="cell">
            <a class="grow" href="/printer/edit?id=<?=h($p->id)?>" style="color:inherit">
                <b><?=h($p->name !== '' ? $p->name : '未命名打印机')?></b><br>
                <span class="muted small"><?=h($this->data->brands[$p->brand] ?? $p->brand)?> · 机器号 <?=h($p->sn)?> · <?=h($p->copies)?> 联</span>
            </a>
            <input class="switch" type="checkbox" data-toggle="/printer/toggle" data-id="<?=h($p->id)?>" data-field="status" <?=(int)$p->status===1?'checked':''?> aria-label="启用">
        </div>
    <?php endforeach; ?>
    <?php if(!$this->data->list): ?><div class="empty">还没有打印机，点下方按钮添加</div><?php endif; ?>
</div>
<p class="muted small">机器号和密钥在打印机底部的标签上。</p>
<a class="fab" href="/printer/edit">＋ 添加打印机</a>
