<?php $row = $this->data->row; $r = $this->data->r; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/plugin/save" data-ajax>
        <input type="hidden" name="r" value="<?=h($r)?>">
        <input type="hidden" name="id" value="<?=h($row->id ?? 0)?>">
        <?php foreach ($this->data->fields as $f): ?><?=$this->field($f,$row->{$f['key']} ?? ($f['default'] ?? ''))?><?php endforeach; ?>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/plugin/items?r=<?=h($r)?>">返回</a></div>
    </form>
</div>
