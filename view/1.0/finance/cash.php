<?php $a = $this->data->agent; $super = (int)$this->data->admin->is_super === 1 && $this->isMain(); //提现规则只有 1 号代理的超级管理员能改，其它代理由平台定 ?>
<div class="card">
    <h2>余额提现 <span class="muted">可提现金额 <b style="color:var(--text)"><?=h($a->balance)?></b> 元</span></h2>
    <form class="form" method="post" action="/finance/cash_apply" data-ajax>
        <div class="row"><span>提现账户</span><div>
            <?php if($a->cash_account): ?><?=h($this->data->cashTypes[$a->cash_type] ?? '')?>：<?=h($a->cash_name)?> <?=h($a->cash_account)?><?php else: ?><span class="muted">未设置，请先在下方完善提现账户</span><?php endif; ?>
        </div></div>
        <label class="row"><span>提现金额(元)</span><input name="amount" required inputmode="decimal" pattern="\d{1,9}(\.\d{1,2})?"></label>
        <div class="row"><span>规则</span><div class="muted">最低提现金额 <?=h($a->cash_min)?> 元；服务费 <?=h($a->cash_fee_rate)?>% 每笔，最低收取 <?=h($a->cash_fee_min)?> 元</div></div>
        <div class="actions"><button class="btn primary" type="submit">提交</button></div>
    </form>
</div>
<div class="card">
    <h2>提现账户</h2>
    <form class="form" method="post" action="/finance/account_save" data-ajax>
        <label class="row"><span>账户类型</span>
            <select name="cash_type" required>
                <?php foreach ($this->data->cashTypes as $k => $v): ?><option value="<?=h($k)?>" <?=$a->cash_type===$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>账号</span><input name="cash_account" value="<?=h($a->cash_account)?>" required maxlength="64"></label>
        <label class="row"><span>真实姓名</span><input name="cash_name" value="<?=h($a->cash_name)?>" required maxlength="50"></label>
        <?php if($super): ?>
            <label class="row"><span>最低提现(元)</span><input name="cash_min" type="number" step="0.01" min="0" value="<?=h($a->cash_min)?>"></label>
            <label class="row"><span>服务费率(%)</span><input name="cash_fee_rate" type="number" step="0.01" min="0" max="100" value="<?=h($a->cash_fee_rate)?>"></label>
            <label class="row"><span>最低收取(元)</span><input name="cash_fee_min" type="number" step="0.01" min="0" value="<?=h($a->cash_fee_min)?>"></label>
        <?php endif; ?>
        <div class="actions"><button class="btn primary" type="submit">保存</button></div>
    </form>
</div>
<h2 style="font-size:16px;margin:0 0 12px">提现记录</h2>
<?php $this->view('common/cash'); ?>
