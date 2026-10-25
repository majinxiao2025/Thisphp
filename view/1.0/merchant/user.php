<?php
/**
 * 商户后台(shop.qindian.link)登录账号
 * 2026-10-25
 */
$f = $this->data->f;
?>
<div class="card">
    <form class="filter" method="get" action="/merchant/user">
        <label>店铺
            <select name="shop_id">
                <option value="">全部</option>
                <?php foreach ($this->data->shops as $s): ?><option value="<?=h($s->id)?>" <?=($f['shop_id'] ?? '')==$s->id?'selected':''?>><?=h($s->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="手机号/称呼/店名"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar">
        <a class="btn primary" href="/merchant/user_edit<?=!empty($f['shop_id'])?'?shop_id='.h($f['shop_id']):''?>">开通账号</a>
        <span class="muted">商户用手机号和密码登录 https://shop.qindian.link，管理本店资料和菜品</span>
    </div>
    <div class="table-wrap">
        <table>
            <tr><th>店铺</th><th>登录手机号</th><th>称呼</th><th>最后登录</th><th>启用</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><a href="/merchant/edit?id=<?=h($r->shop_id)?>"><?=h($r->shop_name)?></a></td>
                    <td><?=h($r->phone)?></td>
                    <td><?=h($r->name ?: '-')?></td>
                    <td><?=h($r->last_login_at ? substr($r->last_login_at,0,16) : '从未登录')?></td>
                    <td><input class="switch" type="checkbox" data-toggle="/merchant/user_toggle" data-id="<?=h($r->id)?>" data-field="status" <?=(int)$r->status===1?'checked':''?> aria-label="启用"></td>
                    <td><a href="/merchant/user_edit?id=<?=h($r->id)?>">编辑/重置密码</a></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">还没有账号</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
