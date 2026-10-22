<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/merchant/account">
        <label>商圈
            <select name="circle_id">
                <option value="">不限</option>
                <?php foreach ($this->data->circles as $c): ?><option value="<?=h($c->id)?>" <?=($f['circle_id'] ?? '')==$c->id?'selected':''?>><?=h($c->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>是否分账
            <select name="is_split">
                <option value="">不限</option>
                <option value="1" <?=($f['is_split'] ?? '')==='1'?'selected':''?>>是</option>
                <option value="0" <?=($f['is_split'] ?? '')==='0'?'selected':''?>>否</option>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="门店名称/门店ID"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>门店</th><th>账户余额</th><th>配送模式</th><th>提现费率</th><th>提现周期/最低提现</th><th>预存金</th><th>账户信息</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h($r->name)?></td>
                    <td><?=h($r->balance)?></td>
                    <td><?=(int)$r->delivery_mode===2?'商家自配送':'平台配送员'?><br><span class="muted">固定配送费：<?=h($r->delivery_fee)?> 元</span></td>
                    <td><?=h($r->cash_fee_rate)?>%</td>
                    <td><?=h($r->cash_cycle_days)?> 天 / <?=h($r->cash_min)?> 元</td>
                    <td><?=h($r->deposit)?> 元</td>
                    <td>是否分账：<?=(int)$r->is_split===1?'是':'否'?><br><span class="muted">分账账号：<?=h($r->split_account)?></span></td>
                    <td><div class="ops">
                        <a href="/merchant/account_edit?id=<?=h($r->id)?>">账户设置</a>
                        <?php if($this->can('merchant/log')): ?><a href="/merchant/log?owner_id=<?=h($r->id)?>">账户明细</a><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
