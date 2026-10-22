<?php
/**
 * 批量设置(商户/配送员共用)：每个分组单独提交，并选择同步范围
 * 商户的表单预填"商户默认配置"的值
 * 2026-10-22
 */
$store = $this->data->target === 'store';
$name = $store ? '商户' : '配送员';
?>
<div class="card muted">
    每个分组单独提交，只会把该分组的设置同步到所选范围的<?=$name?>，不影响其它分组。
    <?php if($store): ?>表单里预填的是"商户默认配置"的值。<?php endif; ?>
</div>
<?php foreach ($this->data->groups as $group => [$title,$fields]): ?>
    <form class="card form" style="max-width:none" method="post" action="/setting/batch_save" data-ajax data-confirm="确定把「<?=h($title)?>」同步到所选范围的<?=$name?>？">
        <h2><?=h($title)?></h2>
        <input type="hidden" name="target" value="<?=h($this->data->target)?>">
        <input type="hidden" name="group" value="<?=h($group)?>">
        <?php foreach ($fields as $f): ?><?=$this->field($f,$this->data->defaults[$f['key']] ?? ($f['default'] ?? ''))?><?php endforeach; ?>
        <div class="row"><span>将以上设置</span>
            <div class="checks">
                <label><input type="radio" name="target_type" value="all" required> 同步到所有<?=$name?></label>
                <label><input type="radio" name="target_type" value="ids"> 同步到指定<?=$name?></label>
                <?php if($store): ?><label><input type="radio" name="target_type" value="circles"> 同步到指定商圈</label><?php endif; ?>
                <input name="ids" placeholder="指定时填 ID，逗号分隔<?=$store?'(商圈填商圈ID)':''?>" style="min-width:240px">
            </div>
        </div>
        <?php if($store && $this->data->circles): ?>
            <div class="row"><span>商圈ID</span><div class="muted"><?php foreach ($this->data->circles as $c): ?><?=h($c->name)?>=<?=h($c->id)?>　<?php endforeach; ?></div></div>
        <?php endif; ?>
        <div class="actions"><button class="btn primary" type="submit">提交</button></div>
    </form>
<?php endforeach; ?>
