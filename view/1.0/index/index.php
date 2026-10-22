<div class="stats">
    <?php foreach ($this->data->stats as $label => $num): ?>
        <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($num)?></b></div>
    <?php endforeach; ?>
</div>
<div class="card" style="margin-top:16px">
    <h2>待办事项</h2>
    <?php foreach ($this->data->todo as [$label,$perm,$url,$num]): if(!$this->can($perm))continue; ?>
        <p><?=h($label)?>：<?php if($num>0): ?><a href="<?=h($url)?>">有 <?=h($num)?> 条待处理</a><?php else: ?><span class="muted">暂无</span><?php endif; ?></p>
    <?php endforeach; ?>
</div>
