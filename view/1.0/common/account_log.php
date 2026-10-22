<?php
/**
 * 账户明细列表(商户/配送员共用)，控制器用 logList() 准备数据
 * 2026-10-22
 */
$f = $this->data->f;
?>
<div class="card">
    <form class="filter" method="get">
        <label>ID <input name="owner_id" value="<?=h($f['owner_id'] ?? '')?>" style="width:100px" inputmode="numeric"></label>
        <label>开始 <input type="date" name="start" value="<?=h($f['start'] ?? '')?>"></label>
        <label>结束 <input type="date" name="end" value="<?=h($f['end'] ?? '')?>"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>时间</th><th>账户</th><th>变动金额</th><th>变动后余额</th><th>说明</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h(substr($r->created_at,0,19))?></td>
                    <td><?=h($r->owner_name)?> <span class="muted">#<?=h($r->owner_id)?></span></td>
                    <td style="color:<?=(float)$r->amount<0?'var(--danger)':'var(--ok)'?>"><?=(float)$r->amount>0?'+':''?><?=h($r->amount)?></td>
                    <td><?=h($r->balance_after)?></td>
                    <td><?=h($r->remark)?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
