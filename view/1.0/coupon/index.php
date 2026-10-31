<?php
/**
 * 本店红包列表
 * 2026-10-31
 */
$f = $this->data->f; $y = fn($c) => cls_order::yuan($c); $types = $this->data->types;
?>
<div class="card">
    <form class="filter" method="get" action="/coupon">
        <label>店铺
            <select name="shop_id">
                <option value="">全部</option>
                <?php foreach ($this->data->shops as $s): ?><option value="<?=h($s->id)?>" <?=($f['shop_id'] ?? '')==$s->id?'selected':''?>><?=h($s->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>发放方式
            <select name="type">
                <option value="">全部</option>
                <?php foreach ($types as $k => $v): ?><option value="<?=h($k)?>" <?=($f['type'] ?? '')===$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>状态
            <select name="status">
                <option value="">全部</option>
                <option value="1" <?=($f['status'] ?? '')==='1'?'selected':''?>>进行中</option>
                <option value="0" <?=($f['status'] ?? '')==='0'?'selected':''?>>已停止</option>
            </select>
        </label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/coupon/edit">添加红包</a>
        <span class="muted">红包由商户出钱，只能在这家店用，抵扣金额从商户收入里扣；顾客每单只能用一个，订单在商家接单前取消会退回</span></div>
    <div class="table-wrap">
        <table>
            <tr><th>店铺</th><th>红包</th><th>发放方式</th><th>金额 / 门槛</th><th>有效期</th><th>已发 / 总量</th><th>已用</th><th>活动时间</th><th>进行中</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $c): ?>
                <tr>
                    <td><?=h($c->shop_name ?: '-')?></td>
                    <td><?=h($c->name)?><br><span class="muted">每人限 <?=h($c->per_user)?> 张</span></td>
                    <td><?=h($types[$c->type] ?? $c->type)?></td>
                    <td>¥<?=h($y($c->amount))?> / <?=(int)$c->min_amount ? '满¥'.h($y($c->min_amount)) : '无门槛'?></td>
                    <td>领取后 <?=h($c->valid_days)?> 天</td>
                    <td><?=h($c->issued)?> / <?=(int)$c->total ? h($c->total) : '不限'?></td>
                    <td><?=h($c->used_num)?></td>
                    <td class="muted"><?=h($c->start_text ?: '不限')?><br>至 <?=h($c->end_text ?: '不限')?></td>
                    <td><input class="switch" type="checkbox" data-toggle="/coupon/toggle" data-id="<?=h($c->id)?>" <?=(int)$c->status===1?'checked':''?> aria-label="进行中"></td>
                    <td><div class="ops">
                        <a href="/coupon/edit?id=<?=h($c->id)?>">编辑</a>
                        <a href="/coupon/records?id=<?=h($c->id)?>"><?=$c->type==='grant'?'发放 / 记录':'领取记录'?></a>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">还没有红包</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
