<?php
/**
 * 统计页的时间范围选择：今天/近7天/近30天/自定义，额外的筛选项由调用页放在 $this->data->rangeExtra(已转义的 HTML)
 * 2026-10-22
 */
$f = $this->data->f;
?>
<div class="card">
    <form class="filter" method="get">
        <?php foreach (['today'=>'今天','7'=>'近7天','30'=>'近30天','custom'=>'自定义'] as $k => $v): ?>
            <label><input type="radio" name="range" value="<?=h($k)?>" <?=$f['range']===(string)$k?'checked':''?> onchange="if(this.value!=='custom')this.form.submit()"> <?=h($v)?></label>
        <?php endforeach; ?>
        <label><input type="date" name="start" value="<?=h($f['start'])?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'])?>" aria-label="结束日期"></label>
        <?=$this->data->rangeExtra ?? ''?>
        <button class="btn primary" onclick="this.form.range.value='custom'">查询</button>
    </form>
</div>
