<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/inventory/log">
        <label>类型
            <select name="type">
                <option value="">全部</option>
                <?php foreach ($this->data->types as $k => $v): ?><option value="<?=h($k)?>" <?=($f['type'] ?? '')===$k?'selected':''?>><?=h($v)?>记录</option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="goods_id" value="<?=h($f['goods_id'] ?? '')?>" placeholder="商品ID" style="width:90px" inputmode="numeric"></label>
        <label><input type="date" name="start" value="<?=h($f['start'] ?? '')?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'] ?? '')?>" aria-label="结束日期"></label>
        <button class="btn primary">查询</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>时间</th><th>商品</th><th>门店</th><th>类型</th><th>变动数量</th><th>变动后库存</th><th>备注</th><th>操作人</th></tr>
            <?php foreach ($this->data->list as $l): ?>
                <tr>
                    <td><?=h(substr($l->created_at,0,19))?></td>
                    <td><?=h($l->title ?? '已删除')?> <?=h($l->spec)?> <span class="muted">#<?=h($l->goods_id)?></span></td>
                    <td><?=h($l->store_name)?></td>
                    <td><?=h($this->data->types[$l->type] ?? $l->type)?></td>
                    <td style="color:<?=(int)$l->num<0?'var(--danger)':'var(--ok)'?>"><?=(int)$l->num>0?'+':''?><?=h($l->num)?></td>
                    <td><?=h($l->stock_after)?></td>
                    <td><?=h($l->remark)?></td>
                    <td><?=h($l->operator)?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无记录</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
