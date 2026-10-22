<?php $v = $this->data->values; ?>
<div class="card muted">新添加的门店会套用这里的配置；已有门店请到"商户批量设置"同步。</div>
<form method="post" action="/setting/store_default_save" data-ajax>
    <?php foreach ($this->data->groups as [$title,$fields]): ?>
        <div class="card form" style="max-width:none">
            <h2><?=h($title)?></h2>
            <?php foreach ($fields as $f): ?><?=$this->field($f,$v[$f['key']] ?? '')?><?php endforeach; ?>
        </div>
    <?php endforeach; ?>
    <div class="card"><button class="btn primary" type="submit">保存</button></div>
</form>
