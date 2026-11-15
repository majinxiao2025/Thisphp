<?php foreach ($this->data->groups as $title => $stats): ?>
<h3 class="stats-title"><?=h($title)?></h3>
<div class="stats">
    <?php foreach ($stats as $label => $num): ?>
        <?php if(isset($this->data->links[$label])): ?>
            <a class="stat stat-link" href="<?=h($this->data->links[$label])?>" title="查看明细"><span class="muted"><?=h($label)?> ›</span><b><?=h($num)?></b></a>
        <?php else: ?>
            <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($num)?></b></div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
<style>.stats-title{margin:18px 0 8px;font-size:15px;font-weight:600}.stats-title:first-child{margin-top:0}</style>
<div class="card" style="margin-top:16px">
    <h2>待办事项</h2>
    <?php foreach ($this->data->todo as [$label,$perm,$url,$num]): if(!$this->can($perm))continue; ?>
        <p><?=h($label)?>：<?php if($num>0): ?><a href="<?=h($url)?>">有 <?=h($num)?> 条待处理</a><?php else: ?><span class="muted">暂无</span><?php endif; ?></p>
    <?php endforeach; ?>
</div>
