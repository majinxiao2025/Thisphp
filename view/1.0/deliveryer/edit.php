<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/deliveryer/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>配送员名称</span><input name="realname" value="<?=h($r->realname ?? '')?>" required maxlength="50"></label>
        <label class="row"><span>手机号</span><input name="mobile" value="<?=h($r->mobile ?? '')?>" required maxlength="11" inputmode="numeric"></label>
        <label class="row"><span>配送端登录密码</span><input name="password" type="password" autocomplete="new-password" minlength="6" maxlength="32" placeholder="<?=!empty($r->has_password)?'已设置，留空不修改':'未设置，设置后配送员才能登录配送端（6-32 位）'?>"></label>
        <div class="row"><span>性别</span>
            <div class="checks">
                <?php foreach ([1=>'男',2=>'女',0=>'未知'] as $k => $v): ?>
                    <label><input type="radio" name="sex" value="<?=$k?>" <?=(int)($r->sex ?? 0)===$k?'checked':''?>> <?=$v?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="row"><span>年龄</span><input name="age" type="number" min="0" max="100" value="<?=h($r->age ?? '')?>"></label>
        <label class="row"><span>配送组</span>
            <select name="group_id">
                <option value="0">不分组</option>
                <?php foreach ($this->data->groups as $g): ?><option value="<?=h($g->id)?>" <?=($r->group_id ?? 0)==$g->id?'selected':''?>><?=h($g->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <div class="row"><span>状态</span>
            <div class="checks">
                <label><input type="checkbox" name="is_audit" value="1" <?=(int)($r->is_audit ?? 1)===1?'checked':''?>> 已审核</label>
                <label><input type="checkbox" name="work_status" value="1" <?=(int)($r->work_status ?? 0)===1?'checked':''?>> 接单中</label>
            </div>
        </div>
        <div class="row"><span>权限</span>
            <div class="checks">
                <?php foreach ($this->data->switches as $k => $label): ?>
                    <label><input type="checkbox" name="<?=h($k)?>" value="1" <?=(int)($r->$k ?? ($k==='perm_takeout'||$k==='perm_grab'?1:0))===1?'checked':''?>> <?=h($label)?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="row"><span>外卖同时配送上限</span><input name="takeout_limit" type="number" min="0" value="<?=h($r->takeout_limit ?? 0)?>" placeholder="0 为不限制"></label>
        <label class="row"><span>跑腿同时配送上限</span><input name="errand_limit" type="number" min="0" value="<?=h($r->errand_limit ?? 0)?>" placeholder="0 为不限制"></label>
        <label class="row"><span>证件图片地址</span><input name="id_card_img" value="<?=h($r->id_card_img ?? '')?>" placeholder="https://..."></label>
        <label class="row"><span>排序</span><input name="sort" type="number" value="<?=h($r->sort ?? 0)?>"></label>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/deliveryer">返回</a></div>
    </form>
</div>
<?php if($r): ?>
<div class="card">
    <h2>调整余额 <span class="muted">当前余额 <?=h($r->balance)?> 元</span></h2>
    <form class="form" method="post" action="/deliveryer/balance" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id)?>">
        <label class="row"><span>金额(元)</span><input name="amount" required pattern="-?\d{1,9}(\.\d{1,2})?" placeholder="正数加款，负数扣款"></label>
        <label class="row"><span>备注</span><input name="remark" maxlength="200"></label>
        <div class="actions"><button class="btn primary" type="submit">确认调整</button></div>
    </form>
</div>
<?php endif; ?>
