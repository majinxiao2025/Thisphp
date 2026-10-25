<?php
/**
 * 列表类插件通用列表：按 cls_plugin 的 list/filters/search 渲染
 * 2026-10-22
 */
$res = $this->data->res; $fields = $this->data->fields; $f = $this->data->f; $r = $this->data->r;
$cell = function(string $key, object $row) use ($fields){
    $v = $row->$key ?? '';
    //PG 数组列(ids/lines)读出来是数组，按逗号拼接显示
    if(is_array($v)){
        $v = implode(',',$v);
    }
    $def = $fields[$key] ?? ['type'=>$key];
    return match(true){
        in_array($key,['created_at','updated_at'],true), ($def['type'] ?? '') === 'datetime' => h($v ? substr((string)$v,0,16) : '-'),
        ($def['type'] ?? '') === 'radio' => h($def['options'][(string)$v] ?? $v),
        ($def['type'] ?? '') === 'ref' => (int)$v ? h(($this->data->refNames[$key][$v] ?? '已删除').' #'.$v) : '-',
        ($def['type'] ?? '') === 'url' => $v ? '<img class="logo" src="'.h($v).'" alt="" loading="lazy">' : '-',
        default => h($v),
    };
};
?>
<?php if(!empty($res['search']) || !empty($res['filters'])): ?>
<div class="card">
    <form class="filter" method="get" action="/plugin/items">
        <input type="hidden" name="r" value="<?=h($r)?>">
        <?php foreach ($res['filters'] ?? [] as $k): ?>
            <label><?=h($fields[$k]['label'])?>
                <select name="<?=h($k)?>">
                    <option value="">不限</option>
                    <?php foreach ($fields[$k]['options'] as $ok => $ov): ?><option value="<?=h($ok)?>" <?=($f[$k] ?? null)===(string)$ok?'selected':''?>><?=h($ov)?></option><?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <?php if(!empty($res['search'])): ?><label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="搜索<?=h(implode('/',array_map(fn($c)=>$fields[$c]['label'] ?? $c,$res['search'])))?>"></label><?php endif; ?>
        <button class="btn primary">筛选</button>
    </form>
</div>
<?php endif; ?>
<div class="card">
    <?php if(empty($res['readonly'])): ?><div class="toolbar"><a class="btn primary" href="/plugin/edit?<?=h(http_build_query(['r'=>$r] + array_filter($f,fn($v,$k)=>($fields[$k]['type'] ?? '')==='ref',ARRAY_FILTER_USE_BOTH)))?>">添加<?=h($res['title'])?></a></div><?php endif; ?>
    <div class="table-wrap">
        <table>
            <tr><?php foreach ($res['list'] as $label): ?><th><?=h($label)?></th><?php endforeach; ?><?php if(empty($res['readonly'])): ?><th>操作</th><?php endif; ?></tr>
            <?php foreach ($this->data->list as $row): ?>
                <tr>
                    <?php foreach ($res['list'] as $key => $label): ?>
                        <td><?=($r==='area' && $key==='name' && (int)$row->parent_id) ? '<span class="muted">└ </span>'.h($row->name) : $cell($key,$row)?></td>
                    <?php endforeach; ?>
                    <?php if(empty($res['readonly'])): ?>
                        <td><div class="ops">
                            <a href="/plugin/edit?r=<?=h($r)?>&id=<?=h($row->id)?>">编辑</a>
                            <button class="link danger" data-post="/plugin/del" data-r="<?=h($r)?>" data-id="<?=h($row->id)?>" data-confirm="确定删除？">删除</button>
                        </div></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
