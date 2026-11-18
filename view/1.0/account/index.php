<?php
/**
 * 我的：账号信息、余额和提现到支付宝、修改密码、退出
 * 2026-10-25
 */
$u = $this->data->user; $store = $this->data->store;
?>
<div class="cells">
    <div class="cell"><span class="grow">店铺</span><span class="muted"><?=h($u->shop->name)?></span></div>
    <div class="cell"><span class="grow">登录手机号</span><span class="muted"><?=h($u->phone)?></span></div>
    <?php if($u->name !== ''): ?><div class="cell"><span class="grow">称呼</span><span class="muted"><?=h($u->name)?></span></div><?php endif; ?>
</div>
<!-- 营业统计、账户明细（2026-11-18） -->
<div class="cells">
    <a class="cell" href="/account/stat"><span class="grow">营业统计<br><span class="muted small">按天、按月查订单数、营业额、到账和退款</span></span><span class="arrow">›</span></a>
    <a class="cell" href="/account/log"><span class="grow">账户明细<br><span class="muted small">余额的每一笔进出：订单入账、退款、提现</span></span><span class="arrow">›</span></a>
</div>
<div class="card">
    <h2>提现到支付宝 <span class="muted small">余额 <?=h(number_format((float)($store->balance ?? 0),2,'.',''))?> 元</span></h2>
    <form class="form" method="post" action="/account/alipay_save" data-ajax>
        <label class="row"><span>支付宝账号</span><input name="alipay_account" value="<?=h(($store->alipay_account ?? ''))?>" maxlength="64" placeholder="手机号或邮箱" required></label>
        <label class="row"><span>真实姓名 <span class="muted small">要和支付宝实名一致</span></span><input name="alipay_name" value="<?=h(($store->alipay_name ?? ''))?>" maxlength="30" required></label>
        <button class="btn block" type="submit">保存收款账户</button>
    </form>
    <?php if(($store->alipay_account ?? '') !== ''): ?>
    <form class="form" method="post" action="/account/cash" data-ajax data-confirm="确定提现到支付宝 <?=h(($store->alipay_account ?? ''))?>？" style="margin-top:12px">
        <label class="row"><span>提现金额(元)</span><input name="amount" type="number" step="0.01" min="0.1" inputmode="decimal" value="<?=h(number_format((float)($store->balance ?? 0),2,'.',''))?>" required></label>
        <button class="btn primary block" type="submit">申请提现</button>
    </form>
    <?php endif; ?>
    <?php $st = [0=>'处理中',1=>'已到账',2=>'已驳回']; foreach ($this->data->cashes as $c): ?>
        <div class="cell"><span class="grow"><?=h(substr($c->created_at,5,11))?> 提现 <?=h($c->amount)?> 元<?=(float)$c->fee > 0 ? '（手续费 '.h($c->fee).'）' : ''?>
            <?php if((int)$c->status===2 && $c->remark !== ''): ?><br><span class="muted small"><?=h($c->remark)?></span><?php endif; ?></span>
            <span class="muted"><?=h($st[(int)$c->status] ?? '')?></span></div>
    <?php endforeach; ?>
</div>
<div class="card">
    <h2>修改密码</h2>
    <form class="form" method="post" action="/account/password" data-ajax>
        <label class="row"><span>原密码</span><input name="old_password" type="password" autocomplete="current-password" required maxlength="72"></label>
        <label class="row"><span>新密码 <span class="muted">至少 6 位</span></span><input name="new_password" type="password" autocomplete="new-password" required minlength="6" maxlength="72"></label>
        <label class="row"><span>再输一次新密码</span><input name="new_password2" type="password" autocomplete="new-password" required minlength="6" maxlength="72"></label>
        <button class="btn primary block" type="submit">修改密码</button>
    </form>
</div>
<button class="btn block" type="button" data-post="/login/logout" data-confirm="确定退出登录？">退出登录</button>
