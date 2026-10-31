<?php
/**
 * 红包的领取记录，以及后台按手机号发放
 * 2026-10-31
 */
$c = $this->data->coupon; $y = fn($v) => cls_order::yuan($v);
?>
<div class="card">
    <h2><?=h($c->shop_name)?> · <?=h($c->name)?></h2>
    <p class="muted">¥<?=h($y($c->amount))?>，<?=(int)$c->min_amount ? '满 ¥'.h($y($c->min_amount)).' 可用' : '无门槛'?>，领取后 <?=h($c->valid_days)?> 天有效；已发 <?=h($c->issued)?> 张<?=(int)$c->total ? ' / 共 '.h($c->total).' 张' : ''?></p>
    <form class="form" method="post" action="/coupon/grant" data-ajax data-confirm="确定给这些手机号对应的用户各发一张吗？">
        <input type="hidden" name="id" value="<?=h($c->id)?>">
        <label class="row"><span>发给用户</span><textarea name="phones" rows="3" placeholder="手机号，一行一个或用逗号隔开，一次最多 200 个；按顾客收货地址和订单里填过的手机号找用户"></textarea></label>
        <div class="actions"><button class="btn primary" type="submit">发放</button> <a class="btn" href="/coupon">返回</a></div>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>用户</th><th>来源</th><th>领取时间</th><th>到期</th><th>使用</th></tr>
            <?php foreach ($this->data->list as $u): ?>
                <tr>
                    <td>#<?=h($u->user_id)?> <?=h($u->nickname ?? '')?></td>
                    <td><?=h($u->source)?></td>
                    <td><?=h(substr($u->created_at,0,16))?></td>
                    <td><?=h(substr($u->expire_at,0,10))?></td>
                    <td><?php if((int)$u->order_id): ?><a href="/order/detail?id=<?=h($u->order_id)?>">已用 <?=h($u->order_no ?? '')?></a><?php elseif(($u->expired ?? 'f')==='t'): ?><span class="muted">已过期</span><?php else: ?>未使用<?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">还没有人领取</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
