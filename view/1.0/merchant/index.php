<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/merchant">
        <label>标签
            <select name="tag">
                <option value="">不限</option>
                <?php foreach ($this->data->tags as $t): ?><option <?=($f['tag'] ?? '')===$t?'selected':''?>><?=h($t)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>营业状态
            <select name="is_open">
                <option value="">不限</option>
                <option value="1" <?=($f['is_open'] ?? '')==='1'?'selected':''?>>营业中</option>
                <option value="0" <?=($f['is_open'] ?? '')==='0'?'selected':''?>>打烊中</option>
            </select>
        </label>
        <label>学校
            <select name="school_id">
                <option value="">不限</option>
                <?php foreach ($this->data->schools as $sc): ?><option value="<?=h($sc->id)?>" <?=($f['school_id'] ?? '')==$sc->id?'selected':''?>><?=h($sc->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>商圈
            <select name="circle_id">
                <option value="">不限</option>
                <?php foreach ($this->data->circles as $c): ?><option value="<?=h($c->id)?>" <?=($f['circle_id'] ?? '')==$c->id?'selected':''?>><?=h($c->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="门店名称/门店ID/电话/食堂"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/merchant/edit">添加门店</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>商户ID</th><th>门店logo</th><th>门店名称</th><th>学校 / 食堂</th><th>所属商圈</th><th>业务员</th><th>主营/辅营品类</th>
                <?php foreach ($this->data->switches as $label): ?><th><?=h($label)?></th><?php endforeach; ?>
                <th>配送费/起送</th><th>月销/热度/排序</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h($r->id)?></td>
                    <td><?php if($r->logo): ?><img class="logo" src="<?=h($r->logo)?>" alt="" loading="lazy"><?php else: ?><div class="logo"></div><?php endif; ?></td>
                    <td><a href="/merchant/edit?id=<?=h($r->id)?>"><?=h($r->name)?></a><?php if($r->tag): ?> <span class="tag"><?=h($r->tag)?></span><?php endif; ?></td>
                    <td><?=h($r->school_name ?: '-')?><br><span class="muted"><?=h(trim($r->canteen.' '.$r->floor) ?: '-')?></span></td>
                    <td><?=h($r->circle_name ?: '未设置')?></td>
                    <td><?=h($r->salesman ?: '未设置')?></td>
                    <td><?=h($r->cate_main ?: '未设置')?> / <?=h($r->cate_sub ?: '未设置')?></td>
                    <?php foreach ($this->data->switches as $k => $label): ?>
                        <td><input class="switch" type="checkbox" data-toggle="/merchant/toggle" data-id="<?=h($r->id)?>" data-field="<?=h($k)?>" <?=(int)$r->$k===1?'checked':''?> aria-label="<?=h($label)?>"></td>
                    <?php endforeach; ?>
                    <td>¥<?=h(cls_order::yuan($r->delivery_fee))?> / ¥<?=h(cls_order::yuan($r->min_order))?></td>
                    <td><?=h($r->monthly_sales)?> / <?=h($r->hot ?? 0)?> / <?=h($r->sort)?></td>
                    <td><div class="ops">
                        <a href="/merchant/edit?id=<?=h($r->id)?>">编辑</a>
                        <?php if($this->can('merchant/dish')): ?><a href="/dish?shop_id=<?=h($r->id)?>">菜品</a><?php endif; ?>
                        <?php if($this->can('plugin/printer')): ?><a href="/plugin/items?r=printer&amp;store_id=<?=h($r->id)?>">打印机</a><?php endif; ?>
                        <?php if($this->can('merchant/user')): ?><a href="/merchant/user?shop_id=<?=h($r->id)?>">登录账号</a><?php endif; ?>
                        <?php if($this->can('merchant/account')): ?><a href="/merchant/account_edit?id=<?=h($r->id)?>">账户</a><?php endif; ?>
                        <button class="link danger" data-post="/merchant/del" data-id="<?=h($r->id)?>" data-confirm="确定删除？删除后会在顾客端下架，可在商家回收站恢复">删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
