<?php foreach ($this->data->groups as $title => $stats): ?>
<h3 class="stats-title"><?=h($title)?></h3>
<div class="stats">
    <?php foreach ($stats as $label => $num): ?>
        <?php if(isset($this->data->links[$label])): ?>
            <a class="stat stat-link" href="<?=h($this->data->links[$label])?>" title="查看明细"><span class="muted"><?=h($label)?> ›</span><b><?=h($num)?></b></a>
        <?php else: ?>
            <div class="stat"><span class="muted"><?=h($label)?></span><b><?=h($num)?></b></div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
<style>.stats-title{margin:18px 0 8px;font-size:15px;font-weight:600}.stats-title:first-child{margin-top:0}</style>
<?php $bad = array_values(array_filter($this->data->printers,fn($p) => $p['state'] !== 'online')); ?>
<div class="card" style="margin-top:16px">
    <h2>打印机提醒 <span class="muted small">商户总数里的 <?=count($this->data->printers)?> 家店，<?=count($this->data->printers) - count($bad)?> 家打印机在线；打印机都不在线的店顾客只能预约，每分钟刷新一次状态</span></h2>
    <?php if($bad): ?>
        <div class="table-wrap"><table>
            <tr><th>商户</th><th>打印机状态</th><th>营业开关</th></tr>
            <?php foreach ($bad as $p): ?>
                <tr>
                    <td><?=h($p['name'])?> <span class="muted small">#<?=h($p['id'])?></span></td>
                    <td><span class="tag <?=in_array($p['state'],['offline','none'],true)?'danger':'warn'?>"><?=h($p['text'])?></span><?=$p['printers'] > 1 ? ' <span class="muted small">共 '.h($p['printers']).' 台</span>' : ''?></td>
                    <td><?=$p['open']?'营业中':'<span class="muted">已关闭</span>'?></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted">所有商户的打印机都在线</p>
    <?php endif; ?>
</div>
<div class="card" style="margin-top:16px">
    <h2>待办事项</h2>
    <?php foreach ($this->data->todo as [$label,$perm,$url,$num]): if(!$this->can($perm))continue; ?>
        <p><?=h($label)?>：<?php if($num>0): ?><a href="<?=h($url)?>">有 <?=h($num)?> 条待处理</a><?php else: ?><span class="muted">暂无</span><?php endif; ?></p>
    <?php endforeach; ?>
</div>
