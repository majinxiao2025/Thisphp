<?php
/**
 * 营业统计、账户明细共用的时间选择：今天/昨天/近7天/本月/上月 点了直接查，自定义填日期再点查询 2026-11-18
 * 需要 $this->data->ranges、r、start、end；表单提交到当前地址
 */
$r = $this->data->r;
?>
<div class="card range-pick">
    <div class="range-tabs">
        <?php foreach ($this->data->ranges as $k => $label): if($k === 'custom')continue; ?>
            <a class="<?=$r===$k?'on':''?>" href="?r=<?=h($k)?>"><?=h($label)?></a>
        <?php endforeach; ?>
    </div>
    <form class="range-custom" method="get">
        <input type="hidden" name="r" value="custom">
        <input type="date" name="start" value="<?=h($this->data->start)?>" aria-label="开始日期">
        <span class="muted">至</span>
        <input type="date" name="end" value="<?=h($this->data->end)?>" aria-label="结束日期">
        <button class="btn sm<?=$r==='custom'?' primary':''?>" type="submit">查询</button>
    </form>
</div>
