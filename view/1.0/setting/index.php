<?php $r = $this->data->row; ?>
<div class="card">
    <h2>账号设置</h2>
    <form class="form" method="post" action="/setting/account_save" data-ajax>
        <div class="row"><span>登录账号</span><div><?=h($r->username)?></div></div>
        <label class="row"><span>真实姓名</span><input name="realname" value="<?=h($r->realname)?>" maxlength="50"></label>
        <label class="row"><span>手机号</span><input name="mobile" value="<?=h($r->mobile)?>" maxlength="11" inputmode="numeric"></label>
        <label class="row"><span>当前密码</span><input name="old_password" type="password" autocomplete="current-password" maxlength="200" placeholder="修改密码时必填"></label>
        <label class="row"><span>新密码</span><input name="password" type="password" autocomplete="new-password" maxlength="200" placeholder="至少 8 位，不修改请留空"></label>
        <div class="actions"><button class="btn primary" type="submit">保存</button></div>
    </form>
</div>
