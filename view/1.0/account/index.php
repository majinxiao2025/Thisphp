<?php
/**
 * 我的：账号信息、修改密码、退出
 * 2026-10-25
 */
$u = $this->data->user;
?>
<div class="cells">
    <div class="cell"><span class="grow">店铺</span><span class="muted"><?=h($u->shop->name)?></span></div>
    <div class="cell"><span class="grow">登录手机号</span><span class="muted"><?=h($u->phone)?></span></div>
    <?php if($u->name !== ''): ?><div class="cell"><span class="grow">称呼</span><span class="muted"><?=h($u->name)?></span></div><?php endif; ?>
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
