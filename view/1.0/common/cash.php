<?php
/**
 * 提现申请列表(商户/配送员共用)，控制器用 cashList() 准备数据
 * 2026-10-22
 */
$f = $this->data->f;
$st = [0=>['待处理','warn'],1=>['已打款','ok'],2=>['已驳回','danger']];
$types = ['wechat'=>'微信','alipay'=>'支付宝','bank'=>'银行卡'];
?>
<div class="card">
    <form class="filter" method="get">
        <label>状态
            <select name="status">
                <option value="">不限</option>
                <?php foreach ($st as $k => [$v]): ?><option value="<?=h($k)?>" <?=($f['status'] ?? '')===(string)$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <?php if(!empty($f['owner_id'])): ?><input type="hidden" name="owner_id" value="<?=h($f['owner_id'])?>"><?php endif; ?>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>ID</th><th>申请人</th><th>提现金额</th><th>手续费</th><th>实际到账</th><th>收款账户</th><th>状态</th><th>申请时间</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): $s = (int)$r->status; ?>
                <tr>
                    <td><?=h($r->id)?></td>
                    <td><?=h($r->owner_name)?> <span class="muted">#<?=h($r->owner_id)?></span></td>
                    <td><?=h($r->amount)?></td>
                    <td><?=h($r->fee)?></td>
                    <td><?=h(number_format((float)$r->amount-(float)$r->fee,2,'.',''))?></td>
                    <td><?=h($types[$r->account_type] ?? $r->account_type)?><br><span class="muted"><?=h($r->account_name)?> <?=h($r->account_no)?></span></td>
                    <td><span class="tag <?=$st[$s][1] ?? ''?>"><?=h($st[$s][0] ?? '')?></span>
                        <?php if($r->remark): ?><br><span class="muted"><?=h($r->remark)?></span><?php endif; ?>
                        <?php if($s===0 && ($r->transfer_error ?? '') !== ''): ?><br><span class="danger small">支付宝打款失败：<?=h($r->transfer_error)?></span><?php endif; ?>
                        <?php if(($r->transfer_no ?? '') !== ''): ?><br><span class="muted small">支付宝单号 <?=h($r->transfer_no)?></span><?php endif; ?></td>
                    <td><?=h(substr($r->created_at,0,16))?></td>
                    <td><?php if($s===0 && ($this->data->canHandle ?? true)): ?><div class="ops">
                        <?php if(!empty($this->data->alipayOn) && $r->account_type === 'alipay'): ?>
                            <button class="link" data-post="<?=h($this->data->handleUrl)?>" data-id="<?=h($r->id)?>" data-act="alipay" data-confirm="确定转账 <?=h(number_format((float)$r->amount-(float)$r->fee,2,'.',''))?> 元到支付宝 <?=h($r->account_no)?>（<?=h($r->account_name)?>）？">支付宝打款</button>
                        <?php endif; ?>
                        <button class="link" data-post="<?=h($this->data->handleUrl)?>" data-id="<?=h($r->id)?>" data-act="pass" data-confirm="确认已经线下打款？">已打款</button>
                        <button class="link danger" data-post="<?=h($this->data->handleUrl)?>" data-id="<?=h($r->id)?>" data-act="reject" data-prompt="驳回原因(金额会退回余额)">驳回</button>
                    </div><?php elseif($s===0): ?><span class="muted">等待平台处理</span><?php else: ?><span class="muted"><?=h(substr((string)$r->handled_at,0,16))?></span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
