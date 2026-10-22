<?php $f = $this->data->f; ?>
<div class="card">
    <form class="filter" method="get" action="/deliveryer">
        <?php foreach (['work_status'=>['工作状态','接单中','休息中'],'is_audit'=>['审核状态','已审核','未审核'],'perm_takeout'=>['外卖权限','有','无'],'perm_errand'=>['跑腿权限','有','无'],'perm_central'=>['集中配送权限','有','无']] as $k => [$label,$yes,$no]): ?>
            <label><?=h($label)?>
                <select name="<?=h($k)?>">
                    <option value="">不限</option>
                    <option value="1" <?=($f[$k] ?? '')==='1'?'selected':''?>><?=h($yes)?></option>
                    <option value="0" <?=($f[$k] ?? '')==='0'?'selected':''?>><?=h($no)?></option>
                </select>
            </label>
        <?php endforeach; ?>
        <label>配送组
            <select name="group_id">
                <option value="">不限</option>
                <?php foreach ($this->data->groups as $g): ?><option value="<?=h($g->id)?>" <?=($f['group_id'] ?? '')==$g->id?'selected':''?>><?=h($g->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="姓名/手机号"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar"><a class="btn primary" href="/deliveryer/edit">添加配送员</a></div>
    <div class="table-wrap">
        <table>
            <tr><th>编号</th><th>配送员</th><th>配送组</th><th>账户余额</th><th>添加时间</th><th>同时配送上限</th><th>审核</th><th>接单中</th>
                <?php foreach ($this->data->switches as $label): ?><th><?=h($label)?></th><?php endforeach; ?>
                <th>排序</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): ?>
                <tr>
                    <td>#<?=h($r->id)?></td>
                    <td><?=h($r->realname)?><br><span class="muted"><?=h($r->mobile)?> / <?=[1=>'男',2=>'女'][(int)$r->sex] ?? '-'?> / <?=h($r->age ?: '-')?></span></td>
                    <td><?=h($r->group_name ?: '-')?></td>
                    <td><?=h($r->balance)?></td>
                    <td><?=h(substr($r->created_at,0,19))?></td>
                    <td class="muted">外卖：<?=(int)$r->takeout_limit?:'不限制'?><br>跑腿：<?=(int)$r->errand_limit?:'不限制'?></td>
                    <td><input class="switch" type="checkbox" data-toggle="/deliveryer/toggle" data-id="<?=h($r->id)?>" data-field="is_audit" <?=(int)$r->is_audit===1?'checked':''?> aria-label="审核"></td>
                    <td><input class="switch" type="checkbox" data-toggle="/deliveryer/toggle" data-id="<?=h($r->id)?>" data-field="work_status" <?=(int)$r->work_status===1?'checked':''?> aria-label="接单中"></td>
                    <?php foreach ($this->data->switches as $k => $label): ?>
                        <td><input class="switch" type="checkbox" data-toggle="/deliveryer/toggle" data-id="<?=h($r->id)?>" data-field="<?=h($k)?>" <?=(int)$r->$k===1?'checked':''?> aria-label="<?=h($label)?>"></td>
                    <?php endforeach; ?>
                    <td><?=h($r->sort)?></td>
                    <td><div class="ops">
                        <a href="/deliveryer/edit?id=<?=h($r->id)?>">编辑</a>
                        <?php if($this->can('deliveryer/cash')): ?><a href="/deliveryer/cash?owner_id=<?=h($r->id)?>">提现</a><?php endif; ?>
                        <?php if($this->can('deliveryer/log')): ?><a href="/deliveryer/log?owner_id=<?=h($r->id)?>">账户明细</a><?php endif; ?>
                        <?php if($r->id_card_img): ?><a href="<?=h($r->id_card_img)?>" target="_blank" rel="noopener">证件</a><?php endif; ?>
                        <button class="link danger" data-post="/deliveryer/del" data-id="<?=h($r->id)?>" data-confirm="确定删除？删除后可在配送员回收站恢复">删除</button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
