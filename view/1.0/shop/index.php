<?php
/**
 * 店铺资料：上面是顾客看得到的信息，下面是资质；配送费、起送价等由平台设置，只显示
 * 2026-10-25
 */
$r = $this->data->row;
$img = function(string $key, string $label, string $dir) use ($r){
    $id = 'f-'.$key;
    return '<div class="row"><span>'.h($label).'</span><div class="upload-row"><input name="'.h($key).'" id="'.h($id).'" data-preview value="'.h($r->$key ?? '').'" placeholder="点右边上传图片" aria-label="'.h($label).'"><button type="button" class="btn sm" data-upload="'.h($dir).'" data-target="'.h($id).'">上传</button></div></div>';
};
?>
<form class="form" method="post" action="/shop/save" data-ajax>
    <div class="card">
        <h2>店铺信息 <span class="muted">顾客在小程序里看得到</span></h2>
        <label class="row"><span>店名</span><input name="name" value="<?=h($r->name)?>" required maxlength="50"></label>
        <?=$img('logo','门店 logo','shop')?>
        <label class="row"><span>门店描述</span><input name="description" value="<?=h($r->description ?? '')?>" maxlength="200" placeholder="一句话介绍本店"></label>
        <label class="row"><span>店铺公告</span><textarea name="notice" rows="2" maxlength="500" placeholder="如 套餐都带米饭；有忌口请备注"><?=h($r->notice ?? '')?></textarea></label>
        <div class="row"><span>公告</span><div class="checks"><label><input type="checkbox" name="notice_on" value="1" <?=(int)($r->notice_on ?? 0)===1?'checked':''?>> 在顾客端显示公告</label></div></div>
        <label class="row"><span>餐盒费(元/份) <span class="muted">每点一份收一次，自取和 0 元菜不收；菜品可单独设</span></span><input name="box_fee" type="number" inputmode="decimal" step="0.01" min="0" value="<?=h($this->yuan($r->box_fee ?? 0))?>"></label>
        <label class="row"><span>几份内只收一份餐盒费 <span class="muted">如填 3：一单 1～3 份只收一份餐盒费，第 4 份起每份照收；配送费按收了几份餐盒费叠加，第 2 份餐盒费起每份加叠加费；填 0 每份都收</span></span><input name="box_free_count" type="number" inputmode="numeric" step="1" min="0" max="99" value="<?=h((int)($r->box_free_count ?? 0))?>"></label>
        <label class="row"><span>满减 <span class="muted">本店出钱，不设留空</span></span><input name="full_reduce" value="<?=h(clr_shop::fullReduceText($r->full_reduce ?? []))?>" maxlength="200" placeholder="如 20-3, 40-8 表示满20减3、满40减8"></label>
        <?php if((int)($r->pickup_allowed ?? 0)===1): ?>
        <div class="row"><span>到店自取</span><div class="checks"><label><input type="checkbox" name="pickup_on" value="1" <?=(int)($r->pickup_on ?? 0)===1?'checked':''?>> 支持顾客到店自取（免配送费，凭取餐号取餐，在订单里点「顾客已取餐」完成）</label></div></div>
        <?php else: ?>
        <input type="hidden" name="pickup_on" value="<?=h((int)($r->pickup_on ?? 0))?>">
        <?php endif; ?>
        <div class="row"><span>预约明天</span><div class="checks"><label><input type="checkbox" name="book_tomorrow" value="1" <?=(int)($r->book_tomorrow ?? 0)===1?'checked':''?>> 今天打烊后顾客可以预约明天送达（不勾只能预约当天，打烊后不能下单）</label></div></div>
        <label class="row"><span>标签 <span class="muted">逗号分隔，最多 10 个</span></span><input name="tags" value="<?=h(implode(',',(array)$r->tags))?>" maxlength="200" placeholder="如 招牌炒饭,量大"></label>
        <div class="row"><span>营业时间<?php if(!empty($r->close_limit)): ?> <span class="muted">最晚 <?=h($r->close_limit)?> 结束（平台设置）</span><?php endif; ?></span><div class="two">
            <input type="time" name="open_time" value="<?=h($r->open_time)?>" required aria-label="开始">
            <input type="time" name="close_time" value="<?=h($r->close_time)?>" required aria-label="结束">
        </div></div>
        <?php if((int)($r->pickup_allowed ?? 0)===1): ?>
        <?php $w = $this->data->window; ?>
        <div class="row"><span>自取开关</span><div class="checks"><label><input type="checkbox" name="pickup_period_on" value="1" <?=(int)($r->pickup_period_on ?? 0)===1?'checked':''?>> 在下面的自取时段里接到店自取的单</label></div></div>
        <label class="row"><span>自取时段 <span class="muted">外卖配送时间<?=$w['start'] !== '' && $w['end'] !== '' ? ' '.h($w['start'].'-'.$w['end']) : ''?>以外，打开自取开关后这些时段里顾客只能下到店自取的单（营业中、打印机在线时）</span></span><input name="pickup_periods" value="<?=h(clr_shop::pickupPeriodsText($r->pickup_periods ?? []))?>" maxlength="100" placeholder="如 06:00-07:30, 19:40-22:00"></label>
        <?php else: //平台没允许自取功能：不显示，原样提交 ?>
        <input type="hidden" name="pickup_period_on" value="<?=h((int)($r->pickup_period_on ?? 0))?>">
        <input type="hidden" name="pickup_periods" value="<?=h(clr_shop::pickupPeriodsText($r->pickup_periods ?? []))?>">
        <?php endif; ?>
        <div class="row"><span>营业状态</span><div class="checks">
            <label><input type="checkbox" name="is_open" value="1" <?=(int)$r->is_open===1?'checked':''?>> 营业中</label>
        </div></div>
        <label class="row"><span>联系电话</span><input name="phone" type="tel" value="<?=h($r->phone ?? '')?>" maxlength="20"></label>
        <label class="row"><span>门店地址</span><input name="address" value="<?=h($r->address ?? '')?>" maxlength="255"></label>
    </div>
    <div class="card" id="quals">
        <h2>营业资质 <span class="muted">点缩略图看大图</span></h2>
        <label class="row"><span>营业执照名称</span><input name="business_name" value="<?=h($r->business_name ?? '')?>" maxlength="100"></label>
        <?=$img('license_img','营业执照','shop')?>
        <?=$img('food_license_img','餐饮服务许可证','shop')?>
        <label class="row"><span>餐饮许可到期日</span><input type="date" name="food_license_end" value="<?=h($r->food_license_end ?? '')?>"></label>
        <?=$img('health_cert_img','健康证','shop')?>
        <label class="row"><span>健康证到期日</span><input type="date" name="health_cert_end" value="<?=h($r->health_cert_end ?? '')?>"></label>
    </div>
    <div class="card">
        <h2>平台设置 <span class="muted">需要修改请联系平台</span></h2>
        <div class="cells" style="margin:0">
            <div class="cell"><span class="grow">学校</span><span class="muted"><?=h($r->school_name ?: '-')?></span></div>
            <div class="cell"><span class="grow">食堂 / 楼层</span><span class="muted"><?=h(trim($r->canteen.' '.$r->floor) ?: '-')?></span></div>
            <div class="cell"><span class="grow">配送费</span><span class="muted">¥<?=h($this->yuan($r->delivery_fee))?></span></div>
            <div class="cell"><span class="grow">预计送达</span><span class="muted"><?=h($r->delivery_minutes ?? 30)?> 分钟</span></div>
            <div class="cell"><span class="grow">起送价</span><span class="muted">¥<?=h($this->yuan($r->min_order))?></span></div>
            <div class="cell"><span class="grow">顾客端展示</span><span class="<?=(int)$r->shop_status===1?'ok':'danger'?>"><?=(int)$r->shop_status===1?'已上架':'已下架'?></span></div>
        </div>
    </div>
    <button class="btn primary block" type="submit">保存</button>
</form>
