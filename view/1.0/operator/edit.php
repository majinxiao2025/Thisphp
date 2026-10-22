<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/operator/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <?php if(!$r || (int)$r->is_super!==1): ?>
        <label class="row"><span>角色</span>
            <select name="role_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->roles as $role): ?>
                    <option value="<?=h($role->id)?>" <?=($r->role_id ?? 0)==$role->id?'selected':''?>><?=h($role->name)?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label class="row"><span>姓名</span><input name="realname" value="<?=h($r->realname ?? '')?>" maxlength="50"></label>
        <label class="row"><span>手机号</span><input name="mobile" value="<?=h($r->mobile ?? '')?>" maxlength="11"></label>
        <label class="row"><span>登录账号</span><input name="username" value="<?=h($r->username ?? '')?>" required maxlength="50"></label>
        <label class="row"><span>密码</span><input name="password" type="password" autocomplete="new-password" maxlength="200" placeholder="<?=$r?'不修改请留空':'至少 8 位'?>"></label>
        <div class="row"><span>状态</span>
            <div class="checks">
                <label><input type="radio" name="status" value="1" <?=($r->status ?? 1)==1?'checked':''?>> 启用</label>
                <label><input type="radio" name="status" value="0" <?=($r->status ?? 1)==0?'checked':''?>> 禁用</label>
            </div>
        </div>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/operator">返回</a></div>
    </form>
</div>
