<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/deliveryer/group">
        <label>名称 <input name="kw" value="<?=h($f['kw'] ?? '')?>"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <h2>添加配送员分组</h2>
    <form class="filter" method="post" action="/deliveryer/group_save" data-ajax>
        <input name="name" required maxlength="50" placeholder="分组名称">
        <input name="sort" type="number" value="0" style="width:90px" aria-label="分组排序">
        <button class="btn primary" type="submit">添加</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>编号</th><th>分组名称 / 排序</th><th>绑定配送员</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h($r->id)?></td>
                    <td>
                        <form class="filter" method="post" action="/deliveryer/group_save" data-ajax>
                            <input type="hidden" name="id" value="<?=h($r->id)?>">
                            <input name="name" value="<?=h($r->name)?>" required maxlength="50" aria-label="分组名称">
                            <input name="sort" type="number" value="<?=h($r->sort)?>" style="width:90px" aria-label="分组排序">
                            <button class="btn sm" type="submit">保存</button>
                        </form>
                    </td>
                    <td><a href="/deliveryer?group_id=<?=h($r->id)?>"><?=h($r->num)?> 人</a></td>
                    <td><button class="link danger" data-post="/deliveryer/group_del" data-id="<?=h($r->id)?>" data-confirm="删除后组内配送员变为未分组，确定？">删除</button></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
