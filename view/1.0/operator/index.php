<div class="card">
    <form class="filter" method="get" action="/operator">
        <label>状态
            <select name="status">
                <option value="">不限</option>
                <option value="1" <?=$this->data->status==='1'?'selected':''?>>启用</option>
                <option value="0" <?=$this->data->status==='0'?'selected':''?>>禁用</option>
            </select>
        </label>
        <label>操作员 <input name="kw" value="<?=h($this->data->kw)?>" placeholder="姓名/账号/手机号"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/operator/edit">添加操作员</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>ID</th><th>角色</th><th>姓名</th><th>手机号</th><th>登录账号</th><th>最后登录</th><th>状态</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td><?=h($r->id)?></td>
                    <td><?=(int)$r->is_super===1?'<span class="tag warn">超级管理员</span>':h($r->role_name)?></td>
                    <td><?=h($r->realname)?></td>
                    <td><?=h($r->mobile)?></td>
                    <td><?=h($r->username)?></td>
                    <td><?=h($r->last_login_at?substr($r->last_login_at,0,16):'-')?></td>
                    <td><?=(int)$r->status===1?'<span class="tag ok">启用</span>':'<span class="tag">禁用</span>'?></td>
                    <td><div class="ops">
                        <?php if((int)$r->is_super!==1 || (int)$this->data->admin->is_super===1): ?>
                            <a href="/operator/edit?id=<?=h($r->id)?>">编辑</a>
                        <?php endif; ?>
                        <?php if((int)$r->is_super!==1 && (int)$r->id!==(int)$this->data->admin->id): ?>
                            <button class="link danger" data-post="/operator/del" data-id="<?=h($r->id)?>" data-confirm="确定删除该操作员？">删除</button>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
