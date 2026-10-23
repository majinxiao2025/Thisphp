<?php $r = $this->data->row; ?>
<div class="card">
    <h2><?=h($this->data->title)?></h2>
    <form class="form" method="post" action="/merchant/save" data-ajax>
        <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
        <label class="row"><span>门店名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="100"></label>
        <label class="row"><span>门店logo地址</span><input name="logo" value="<?=h($r->logo ?? '')?>" placeholder="https://..."></label>
        <label class="row"><span>门店地址</span><input name="address" value="<?=h($r->address ?? '')?>"></label>
        <label class="row"><span>联系电话</span><input name="phone" value="<?=h($r->phone ?? '')?>" maxlength="20"></label>
        <label class="row"><span>所属商圈</span>
            <select name="circle_id">
                <option value="0">未设置</option>
                <?php foreach ($this->data->circles as $c): ?><option value="<?=h($c->id)?>" <?=($r->circle_id ?? 0)==$c->id?'selected':''?>><?=h($c->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>业务员</span><input name="salesman" value="<?=h($r->salesman ?? '')?>" maxlength="50"></label>
        <label class="row"><span>主营品类</span><input name="cate_main" value="<?=h($r->cate_main ?? '')?>" maxlength="50"></label>
        <label class="row"><span>辅营品类</span><input name="cate_sub" value="<?=h($r->cate_sub ?? '')?>" maxlength="50"></label>
        <label class="row"><span>标签</span>
            <select name="tag">
                <option value="">无</option>
                <?php foreach ($this->data->tags as $t): ?><option <?=($r->tag ?? '')===$t?'selected':''?>><?=h($t)?></option><?php endforeach; ?>
            </select>
        </label>
        <div class="row"><span>开关</span>
            <div class="checks">
                <?php foreach ($this->data->switches as $k => $label): ?>
                    <label><input type="checkbox" name="<?=h($k)?>" value="1" <?=(int)($r->$k ?? ($k==='is_show'||$k==='show_sales'?1:0))===1?'checked':''?>> <?=h($label)?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="row"><span>销量</span><input name="sales" type="number" min="0" value="<?=h($r->sales ?? 0)?>"></label>
        <label class="row"><span>热度</span><input name="hot" type="number" min="0" value="<?=h($r->hot ?? 0)?>"></label>
        <label class="row"><span>排序</span><input name="sort" type="number" value="<?=h($r->sort ?? 0)?>"></label>
        <label class="row"><span>营业执照名</span><input name="business_name" value="<?=h($r->business_name ?? '')?>" maxlength="100"></label>
        <label class="row"><span>营业执照图片</span><input name="license_img" value="<?=h($r->license_img ?? '')?>" placeholder="https://..."></label>
        <label class="row"><span>餐饮许可证图片</span><input name="food_license_img" value="<?=h($r->food_license_img ?? '')?>" placeholder="https://..."></label>
        <label class="row"><span>餐饮许可到期日</span><input name="food_license_end" type="date" value="<?=h($r->food_license_end ?? '')?>"></label>
        <label class="row"><span>健康证图片</span><input name="health_cert_img" value="<?=h($r->health_cert_img ?? '')?>" placeholder="https://..."></label>
        <label class="row"><span>健康证到期日</span><input name="health_cert_end" type="date" value="<?=h($r->health_cert_end ?? '')?>"></label>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/merchant">返回</a></div>
    </form>
</div>
