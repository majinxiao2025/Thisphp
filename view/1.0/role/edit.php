<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/role/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>角色名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50"></label>
        <div class="row"><span>状态</span>
            <div class="checks">
                <label><input type="radio" name="status" value="1" <?=($r->status ?? 1)==1?'checked':''?>> 启用</label>
                <label><input type="radio" name="status" value="0" <?=($r->status ?? 1)==0?'checked':''?>> 禁用</label>
            </div>
        </div>
        <?php foreach ($this->data->tree as $nav):
            //不是 1 号代理：只列本代理开放的权限，整组都不开放的不显示（多代理 2026-11-17）
            $nav['items'] = array_values(array_filter($nav['items'],fn($i)=>$this->agentAllows($i['key'])));
            if(!array_filter($nav['items'],fn($i)=>empty($i['public']) && !isset($i['perm'])))continue; ?>
            <div class="row"><span><?=h($nav['title'])?></span>
                <div class="checks">
                    <?php $group = null; foreach ($nav['items'] as $item): if(!empty($item['public']) || isset($item['perm']))continue; ?>
                        <?php if(isset($item['group']) && $item['group'] !== $group): $group = $item['group']; ?><b style="flex-basis:100%;margin-top:6px"><?=h($group)?></b><?php endif; ?>
                        <label><input type="checkbox" name="perms[]" value="<?=h($item['key'])?>" <?=in_array($item['key'],$this->data->perms,true)?'checked':''?>> <?=h($item['title'])?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/role">返回</a></div>
    </form>
</div>
