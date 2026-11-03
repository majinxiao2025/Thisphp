<div class="card">
    <h2>待指派订单 <span class="muted">(外卖/跑腿、已接单、未指派)</span></h2>
    <div class="table-wrap">
        <table>
            <tr><th>订单</th><th>门店</th><th>地址</th><th>期望送达</th><th>下单时间</th><th>指派给</th></tr>
            <?php foreach ($this->data->orders as $o): ?>
                <tr>
                    <td><a href="/order/detail?id=<?=h($o->id)?>"><?=(int)$o->serial_no?'#'.h($o->serial_no).' ':''?><?=h($o->order_no)?></a></td>
                    <td><?=h($o->shop_name ?: '-')?></td>
                    <td><?=$o->pickup_address?'取：'.h($o->pickup_address).'<br>送：':''?><?=h($o->building_name)?> <?=(int)$o->floor?h($o->floor).'层':''?> <?=h($o->room)?></td>
                    <td><?=h($o->delivery_time === 'now' ? '尽快' : cls_order::deliveryText($o))?></td>
                    <td><?=h(substr($o->created_at,11,5))?></td>
                    <td>
                        <form class="filter" method="post" action="/order/assign" data-ajax>
                            <input type="hidden" name="id" value="<?=h($o->id)?>">
                            <select name="deliveryer_id" required aria-label="配送员">
                                <option value="">选择</option>
                                <?php foreach ($this->data->deliveryers as $d): if(!(int)$d->work_status)continue; ?>
                                    <option value="<?=h($d->id)?>"><?=h($d->realname)?>(<?=h($d->wait_pick+$d->delivering)?>单)</option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn sm" type="submit">指派</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->orders): ?><div class="empty">没有待指派的订单</div><?php endif; ?>
    </div>
</div>
<div class="card">
    <h2>配送员</h2>
    <div class="stats">
        <?php foreach ($this->data->deliveryers as $d): ?>
            <div class="stat" style="border:1px solid var(--line)">
                <b style="font-size:16px"><?=h($d->realname)?> <span class="tag <?=(int)$d->work_status?'ok':''?>"><?=(int)$d->work_status?'接单中':'休息中'?></span></b>
                <div class="muted"><?=h($d->mobile)?></div>
                <div>待取货：<?=h($d->wait_pick)?> · 配送中：<?=h($d->delivering)?></div>
                <div>今日完成：<?=h($d->today_done)?></div>
                <div class="muted">剩余背单量：<?=(int)$d->takeout_limit ? max(0,$d->takeout_limit-$d->wait_pick-$d->delivering) : '无限'?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if(!$this->data->deliveryers): ?><div class="empty">没有可接外卖单的配送员</div><?php endif; ?>
</div>
