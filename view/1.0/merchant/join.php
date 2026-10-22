<?php $f = $this->data->f; $st = $this->data->statusText; ?>
<div class="card">
    <form class="filter" method="get" action="/merchant/join">
        <label>状态
            <select name="status">
                <option value="">不限</option>
                <?php foreach ($st as $k => $v): ?><option value="<?=h($k)?>" <?=($f['status'] ?? '')===(string)$k?'selected':''?>><?=h($v)?></option><?php endforeach; ?>
            </select>
        </label>
        <label>餐饮许可
            <select name="license">
                <?php foreach ([''=>'不限','ok'=>'正常有效','soon'=>'有效期小于30天','expired'=>'已过期','none'=>'未设置'] as $k => $v): ?>
                    <option value="<?=h($k)?>" <?=($f['license'] ?? '')===$k?'selected':''?>><?=h($v)?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><input name="kw" value="<?=h($f['kw'] ?? '')?>" placeholder="商户名称/手机号"></label>
        <button class="btn primary">筛选</button>
    </form>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <tr><th>商户名称</th><th>商户地址</th><th>申请人</th><th>申请人手机号</th><th>审核状态</th><th>申请时间</th><th>餐饮许可到期日</th><th>资质</th><th>操作</th></tr>
            <?php foreach ($this->data->list as $r): $s = (int)$r->status; ?>
                <tr>
                    <td><?=h($r->name)?></td>
                    <td><?=h($r->address)?></td>
                    <td><?=h($r->applicant)?></td>
                    <td><?=h($r->applicant_mobile)?></td>
                    <td><span class="tag <?=[0=>'warn',1=>'ok',2=>'danger'][$s] ?? ''?>"><?=h($st[$s] ?? '')?></span>
                        <?php if($r->audit_remark): ?><br><span class="muted"><?=h($r->audit_remark)?></span><?php endif; ?></td>
                    <td><?=h(substr($r->created_at,0,16))?></td>
                    <td><?=h($r->food_license_end ?: '未设置')?></td>
                    <td class="muted">
                        营业执照：<?=$r->license_img?'<a href="'.h($r->license_img).'" target="_blank" rel="noopener">查看</a>':'未上传'?><br>
                        营业执照名：<?=h($r->business_name ?: '-')?><br>
                        餐饮服务许可证：<?=$r->food_license_img?'<a href="'.h($r->food_license_img).'" target="_blank" rel="noopener">查看</a>':'未上传'?>
                    </td>
                    <td><div class="ops">
                        <?php if($s!==1): ?><button class="link" data-post="/merchant/audit" data-id="<?=h($r->id)?>" data-status="1" data-confirm="确定审核通过？">通过</button><?php endif; ?>
                        <?php if($s===0): ?><button class="link danger" data-post="/merchant/audit" data-id="<?=h($r->id)?>" data-status="2" data-prompt="请填写不通过的原因">不通过</button><?php endif; ?>
                        <?php if($s===1): ?><button class="link" data-post="/merchant/audit" data-id="<?=h($r->id)?>" data-status="3" data-confirm="确定隐藏该商户？">隐藏</button><?php endif; ?>
                        <?php if($s!==4): ?><button class="link danger" data-post="/merchant/audit" data-id="<?=h($r->id)?>" data-status="4" data-confirm="确定注销该商户？">注销</button><?php endif; ?>
                        <?php if($this->can('merchant/list')): ?><a href="/merchant/edit?id=<?=h($r->id)?>">编辑</a><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if(!$this->data->list): ?><div class="empty">暂无数据</div><?php endif; ?>
    </div>
    <ul class="pager"><?=$this->page($this->data->query)?></ul>
</div>
