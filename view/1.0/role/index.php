<div class="card">
    <form class="filter" method="get" action="/role">
        <label>状态
            <select name="status">
                <option value="">不限</option>
                <option value="1" <?=$this->data->status==='1'?'selected':''?>>启用</option>
                <option value="0" <?=$this->data->status==='0'?'selected':''?>>禁用</option>
            </select>
        </label>
        <label>角色名称 <input name="kw" value="<?=h($this->data->kw)?>"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/role/edit">添加角色</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>ID</th><th>角色名称</th><th>权限数</th><th>状态</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h($r->id)?></td>
                    <td><?=h($r->name)?></td>
                    <td><?=is_array($r->perms)?count($r->perms):0?></td>
                    <td><?=(int)$r->status===1?'<span class="tag ok">启用</span>':'<span class="tag">禁用</span>'?></td>
                    <td><div class="ops">
                        <a href="/role/edit?id=<?=h($r->id)?>">编辑</a>
                        <button class="link danger" data-post="/role/del" data-id="<?=h($r->id)?>" data-confirm="确定删除该角色？">删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
