<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/merchant/user_save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>店铺</span>
            <select name="shop_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->shops as $s): ?><option value="<?=h($s->id)?>" <?=$this->data->shopId===(int)$s->id?'selected':''?>><?=h($s->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>登录手机号</span><input name="phone" value="<?=h($r->phone ?? '')?>" required maxlength="11" inputmode="numeric" pattern="1\d{10}"></label>
        <label class="row"><span>称呼</span><input name="name" value="<?=h($r->name ?? '')?>" maxlength="20" placeholder="如 老板、店员小王"></label>
        <label class="row"><span>登录密码</span><input name="password" type="password" autocomplete="new-password" minlength="6" maxlength="72" <?=$r?'':'required'?> placeholder="<?=$r?'留空不修改；修改后该账号需重新登录':'至少 6 位'?>"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="status" value="1" <?=(int)($r->status ?? 1)===1?'checked':''?>> 启用</label>
        </div></div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/merchant/user">返回</a></div>
    </form>
</div>
