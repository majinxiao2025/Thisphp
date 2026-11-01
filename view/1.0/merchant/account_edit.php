<?php $r = $this->data->row; ?>
<div class="card">
    <h2>账户设置 - <?=h($r->name)?></h2>
    <form class="form" method="post" action="/merchant/account_save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id)?>">
        <div class="row"><span>配送模式</span>
            <div class="checks">
                <label><input type="radio" name="delivery_mode" value="1" <?=(int)$r->delivery_mode!==2?'checked':''?>> 平台配送员</label>
                <label><input type="radio" name="delivery_mode" value="2" <?=(int)$r->delivery_mode===2?'checked':''?>> 商家自配送</label>
            </div>
        </div>
        <div class="row"><span>配送费</span><div class="checks"><b><?=h($r->delivery_fee)?> 元</b> <span class="muted">在「应用 → 骑手 → <a href="/plugin/items?r=multi_fee">一单多餐费</a>」设置</span></div></div>
        <label class="row"><span>提现费率(%)</span><input name="cash_fee_rate" type="number" step="0.01" min="0" max="100" value="<?=h($r->cash_fee_rate)?>"></label>
        <label class="row"><span>提现周期(天)</span><input name="cash_cycle_days" type="number" min="0" value="<?=h($r->cash_cycle_days)?>"></label>
        <label class="row"><span>最低提现(元)</span><input name="cash_min" type="number" step="0.01" min="0" value="<?=h($r->cash_min)?>"></label>
        <label class="row"><span>预存金(元)</span><input name="deposit" type="number" step="0.01" min="0" value="<?=h($r->deposit)?>"></label>
        <div class="row"><span>是否分账</span>
            <div class="checks">
                <label><input type="radio" name="is_split" value="1" <?=(int)$r->is_split===1?'checked':''?>> 是</label>
                <label><input type="radio" name="is_split" value="0" <?=(int)$r->is_split!==1?'checked':''?>> 否</label>
            </div>
        </div>
        <label class="row"><span>分账账号</span><input name="split_account" value="<?=h($r->split_account)?>" maxlength="50"></label>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/merchant/account">返回</a></div>
    </form>
</div>
<div class="card">
    <h2>调整余额 <span class="muted">当前余额 <?=h($r->balance)?> 元</span></h2>
    <form class="form" method="post" action="/merchant/balance" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id)?>">
        <label class="row"><span>金额(元)</span><input name="amount" required pattern="-?\d{1,9}(\.\d{1,2})?" placeholder="正数加款，负数扣款"></label>
        <label class="row"><span>备注</span><input name="remark" maxlength="200"></label>
        <div class="actions"><button class="btn primary" type="submit">确认调整</button></div>
    </form>
</div>
