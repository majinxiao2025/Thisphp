<?php $f = $this->data->f; $d = $this->data->dict; $m = fn($v,$sign) => $sign.'¥'.number_format(abs((float)$v),2,'.',''); ?>
<div class="card">
    <form class="filter" method="get" action="/finance">
        <label>订单状态
            <select name="state">
                <?php foreach ([''=>'所有订单','done'=>'已完成','canceled'=>'已取消','doing'=>'进行中'] as $k => $v): ?>
                    <option value="<?=h($k)?>" <?=($f['state'] ?? '')===$k?'selected':''?>><?=h($v)?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>付款方式
            <select name="pay_type">
                <option value="">不限</option>
                <?php foreach ($d->payType as $k => $v): ?><option value="<?=h($k)?>" <?=($f['pay_type'] ?? '')===$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>创建时间 <input type="date" name="start" value="<?=h($f['start'])?>" aria-label="开始日期"> 至 <input type="date" name="end" value="<?=h($f['end'])?>" aria-label="结束日期"></label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="订单编号"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>订单序号</th><th>订单编号</th><th>下单时间</th><th>订单状态</th><th>订单类型</th><th>付款方式</th>
                <th>代理抽取服务费</th><th>代理配送费</th><th>补贴(代理)</th><th>平台服务费</th><th>付给配送员配送费</th><th>代理实际到账</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $o): $s = (int)$o->status; ?>
                <tr>
                    <td><?=h($o->serial_no)?></td>
                    <td><?=h($o->order_sn)?></td>
                    <td><?=h(substr($o->created_at,0,19))?></td>
                    <td><span class="tag <?=$d->statusTag[$s] ?? ''?>"><?=h($d->status[$s] ?? '')?></span></td>
                    <td><?=h($d->type[$o->type] ?? $o->type)?></td>
                    <td><?=h($d->payType[$o->pay_type] ?? $o->pay_type)?></td>
                    <td><?=$m($o->agent_fee,'+')?></td>
                    <td><?=$m($o->agent_delivery_income,'+')?></td>
                    <td><?=$m($o->agent_subsidy,'-')?></td>
                    <td><?=$m($o->platform_fee,'-')?></td>
                    <td><?=$m($o->deliveryer_fee,'-')?></td>
                    <td>¥<?=h(number_format((float)$o->agent_income,2,'.',''))?> <?=(int)$o->is_settled?'<span class="tag ok">已入账</span>':'<span class="tag">未入账</span>'?></td>
                    <td><a href="/order/detail?id=<?=h($o->id)?>">查看订单</a></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">该时间段内没有交易</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
