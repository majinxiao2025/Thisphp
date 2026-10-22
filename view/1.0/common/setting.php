<?php
/**
 * 通用设置页：按 cls_setting::pages() 的分组和字段渲染，控制器用 renderSetting() 准备数据
 * 2026-10-22
 */
$v = $this->data->values;
?>
<form method="post" action="<?=h($this->data->action)?>" data-ajax>
    <input type="hidden" name="page" value="<?=h($this->data->page)?>">
    <?php foreach ($this->data->groups as $title => $fields): ?>
        <div class="card form" style="max-width:none">
            <h2><?=h($title)?></h2>
            <?php foreach ($fields as $f): ?><?=$this->field($f,$v[$f['key']] ?? '')?><?php endforeach; ?>
        </div>
    <?php endforeach; ?>
    <div class="card"><button class="btn primary" type="submit">保存</button></div>
</form>
