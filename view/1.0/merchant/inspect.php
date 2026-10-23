<?php
$f = $this->data->f;
$img = fn($url) => $url ? '<a href="'.h($url).'" target="_blank" rel="noopener">查看</a>' : '<span class="tag danger">未上传</span>';
//资质完整度：营业执照、餐饮许可证、健康证三项
$score = fn($r) => (int)($r->license_img !== '') + (int)($r->food_license_img !== '') + (int)($r->health_cert_img !== '');
$end = function($d){
    if(!$d) return '<span class="muted">未设置</span>';
    $days = (int)floor((strtotime($d) - strtotime(date('Y-m-d'))) / 86400);
    return h($d).($days < 0 ? ' <span class="tag danger">已过期</span>' : ($days < 30 ? ' <span class="tag warn">'.$days.'天后到期</span>' : ''));
};
?>
<div class="card">
    <form class="filter" method="get" action="/merchant/inspect">
        <label>商圈
            <select name="circle_id">
                <option value="">不限</option>
                <?php foreach ($this->data->circles as $c): ?><option value="<?=h($c->id)?>" <?=($f['circle_id'] ?? '')==$c->id?'selected':''?>><?=h($c->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>商户状态
            <select name="scope">
                <option value="open">仅显示已审核</option>
                <option value="all" <?=($f['scope'] ?? '')==='all'?'selected':''?>>全部</option>
            </select>
        </label>
        <label>资质状态
            <select name="qual">
                <?php foreach ($this->data->quals as $k => [$label]): ?><option value="<?=h($k)?>" <?=($f['qual'] ?? '')===$k?'selected':''?>><?=h($label)?></option><?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="关键词"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="toolbar">
        <?php foreach (['close'=>'一键关闭营业','hide'=>'一键隐藏'] as $act => $label): ?>
            <form method="post" action="/merchant/inspect_bulk" data-ajax data-confirm="将对当前筛选出的 <?=h($this->data->count)?> 个商户执行「<?=h($label)?>」，确定？">
                <input type="hidden" name="act" value="<?=h($act)?>">
                <?php foreach ($f as $k => $v): ?><input type="hidden" name="<?=h($k)?>" value="<?=h($v)?>"><?php endforeach; ?>
                <button class="btn danger" type="submit" <?=$this->data->count?'':'disabled'?>><?=h($label)?> (<?=h($this->data->count)?>)</button>
            </form>
        <?php endforeach; ?>
        <a class="btn" href="/merchant/inspect?qual=incomplete">只看资质不全</a>
    </div>
    <div class="table-wrap">
        <table>
            <tr><th>商户</th><th>商圈</th><th>营业状态</th><th>显示状态</th><th>营业执照</th><th>营业执照名</th><th>餐饮服务许可证</th><th>餐饮许可到期日</th><th>健康证</th><th>资质完整度</th><th>地址</th></tr>
            <?php foreach ($this->data->list as $r): $sc = $score($r); ?>
                <tr>
                    <td><a href="/merchant/edit?id=<?=h($r->id)?>"><?=h($r->name)?></a> <span class="muted">#<?=h($r->id)?></span></td>
                    <td><?=h($r->circle_name ?: '-')?></td>
                    <td><?=(int)$r->is_open?'<span class="tag ok">营业</span>':'<span class="tag">休息</span>'?></td>
                    <td><?=(int)$r->is_show?'显示':'隐藏'?></td>
                    <td><?=$img($r->license_img)?></td>
                    <td><?=h($r->business_name ?: '-')?></td>
                    <td><?=$img($r->food_license_img)?></td>
                    <td><?=$end($r->food_license_end)?></td>
                    <td><?=$img($r->health_cert_img)?><?=$r->health_cert_end?'<br>'.$end($r->health_cert_end):''?></td>
                    <td><span class="tag <?=$sc===3?'ok':($sc===0?'danger':'warn')?>"><?=$sc?>/3</span></td>
                    <td><?=h($r->address)?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">没有符合条件的商户</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
