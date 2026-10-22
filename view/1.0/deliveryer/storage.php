<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/deliveryer/storage">
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="姓名/手机号"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>编号</th><th>配送员</th><th>手机号</th><th>账户余额</th><th>删除时间</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td>#<?=h($r->id)?></td>
                    <td><?=h($r->realname)?></td>
                    <td><?=h($r->mobile)?></td>
                    <td><?=h($r->balance)?></td>
                    <td><?=h(substr($r->deleted_at,0,19))?></td>
                    <td><div class="ops">
                        <button class="link" data-post="/deliveryer/restore" data-id="<?=h($r->id)?>">恢复</button>
                        <button class="link danger" data-post="/deliveryer/destroy" data-id="<?=h($r->id)?>" data-confirm="彻底删除后无法恢复，确定？">彻底删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">回收站是空的</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
