<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/merchant/storage">
        <label>标签
            <select name="tag">
                <option value="">不限</option>
                <?php foreach ($this->data->tags as $t): ?><option <?=($f['tag'] ?? '')===$t?'selected':''?>><?=h($t)?></option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="门店名称/电话"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>门店logo</th><th>门店名称</th><th>门店地址</th><th>联系电话</th><th>标签</th><th>删除时间</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?php if($r->logo): ?><img class="logo" src="<?=h($r->logo)?>" alt="" loading="lazy"><?php else: ?><div class="logo"></div><?php endif; ?></td>
                    <td><?=h($r->name)?></td>
                    <td><?=h($r->address)?></td>
                    <td><?=h($r->phone)?></td>
                    <td><?=h($r->tag)?></td>
                    <td><?=h(substr($r->deleted_at,0,19))?></td>
                    <td><div class="ops">
                        <button class="link" data-post="/merchant/restore" data-id="<?=h($r->id)?>">恢复</button>
                        <button class="link danger" data-post="/merchant/destroy" data-id="<?=h($r->id)?>" data-confirm="彻底删除后无法恢复，确定？">彻底删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">回收站是空的</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
