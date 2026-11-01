<?php
/**
 * 概述页下的明细页（各商户订单、配送费）共用的日期区间：自选开始结束日期，或今天、昨天、近7天、近30天、本月、上月
 * 调用页设 $this->data->rangeAction（表单提交地址），日期由 clr_index::range() 放进 $this->data->start / end
 * 2026-11-01
 */
$start = $this->data->start; $end = $this->data->end; $action = $this->data->rangeAction;
$today = date('Y-m-d');
$quick = [
    '今天'=>[$today,$today],
    '昨天'=>[date('Y-m-d',strtotime('-1 day')),date('Y-m-d',strtotime('-1 day'))],
    '近7天'=>[date('Y-m-d',strtotime('-6 days')),$today],
    '近30天'=>[date('Y-m-d',strtotime('-29 days')),$today],
    '本月'=>[date('Y-m-01'),$today],
    '上月'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('first day of last month'))],
];
?>
<form class="filter card" method="get" action="<?=h($action)?>">
    <input type="date" name="start" value="<?=h($start)?>" max="<?=h($today)?>" aria-label="开始日期"> 至
    <input type="date" name="end" value="<?=h($end)?>" max="<?=h($today)?>" aria-label="结束日期">
    <button class="btn primary sm" type="submit">查询</button>
    <?php foreach ($quick as $label => [$a,$b]): ?>
        <a class="btn sm <?=$a===$start && $b===$end ? 'primary' : ''?>" href="<?=h($action)?>?start=<?=h($a)?>&end=<?=h($b)?>"><?=h($label)?></a>
    <?php endforeach; ?>
    <a class="small" href="/">返回概述</a>
    <?=$this->data->rangeNote ?? ''?>
</form>
