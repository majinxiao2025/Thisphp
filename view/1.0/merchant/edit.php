<?php
/**
 * 添加/编辑商户：上半部分写 qd_shop(顾客端看得到)，下半部分写 qd_store(后台扩展)
 * update 2026-10-23
 */
$r = $this->data->row;
$extSwitches = array_diff_key($this->data->switches,['is_open'=>1,'shop_status'=>1,'delivery_on'=>1]);
?>
<form method="post" action="/merchant/save" data-ajax>
    <input type="hidden" name="id" value="<?=h($r->id ?? 0)?>">
    <div class="card form" style="max-width:none">
        <h2><?=h($this->data->title)?> <span class="muted">· 顾客端看得到的店铺信息</span></h2>
        <label class="row"><span>所属学校</span>
            <select name="school_id" required>
                <option value="">请选择</option>
                <?php foreach ($this->data->schools as $sc): ?><option value="<?=h($sc->id)?>" <?=($r->school_id ?? 0)==$sc->id?'selected':''?>><?=h($sc->name)?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="row"><span>门店名称</span><input name="name" value="<?=h($r->name ?? '')?>" required maxlength="50"></label>
        <div class="row"><span>门店logo</span><div class="upload-row"><input name="logo" id="m-logo" data-preview value="<?=h($r->logo ?? '')?>" placeholder="https://... 或点右边上传" aria-label="门店logo地址"><button type="button" class="btn sm" data-upload="shop" data-target="m-logo">上传图片</button></div></div>
        <label class="row"><span>食堂</span><input name="canteen" value="<?=h($r->canteen ?? '')?>" maxlength="50" placeholder="如 第一食堂"></label>
        <label class="row"><span>楼层</span><input name="floor" value="<?=h($r->floor ?? '')?>" maxlength="20" placeholder="如 一楼"></label>
        <label class="row"><span>标签</span><input name="tags" value="<?=h(implode(',',(array)($r->tags ?? [])))?>" maxlength="200" placeholder="逗号分隔，最多 10 个"></label>
        <div class="row"><span>营业时间</span><div class="checks">
            <input type="time" name="open_time" value="<?=h($r->open_time ?? '10:00')?>" required aria-label="开始"> 至
            <input type="time" name="close_time" value="<?=h($r->close_limit ?? $r->close_time ?? '22:00')?>" required aria-label="结束">
            <span class="muted">商户后台只能把结束时间改得比这个早<?php if($r && $r->close_limit !== null && $r->close_time !== $r->close_limit): ?>，商户现在设的是 <?=h($r->close_time)?> 结束<?php endif; ?></span>
        </div></div>
        <div class="row"><span>配送费</span><div class="checks"><?php if($r): ?><b><?=h($r->delivery_fee ?? '0')?> 元</b><?php endif; ?>
            <span class="muted">在「应用 → 骑手 → <a href="/plugin/items?r=multi_fee">一单多餐费</a>」按商户设置（基础配送费、叠加费、起始叠加费），新商户默认 2.3 元</span></div></div>
        <label class="row"><span>起送价(元)</span><input name="min_order" type="number" step="0.01" min="0" value="<?=h($r->min_order ?? '0')?>"></label>
        <label class="row"><span>餐盒费(元/份)</span><input name="box_fee" type="number" step="0.01" min="0" value="<?=h($r->box_fee ?? '1.00')?>"> <span class="muted">每点一份收一次（两杯奶茶收两份）；菜品单独设了的按菜品的；0 元的菜和到店自取不收；不算进起送价和满减；商户后台也能改</span></label>
        <label class="row"><span>几份内只收一份餐盒费</span><input name="box_free_count" type="number" step="1" min="0" max="99" value="<?=h((int)($r->box_free_count ?? 0))?>"> <span class="muted">如填 3：一单 1～3 份只收一份餐盒费，第 4 份起每份照收（餐盒费不同时，最便宜的 3 份按其中最贵的收一次）；一单多餐费的叠加配送费按收了几份餐盒费算，第 2 份餐盒费起每份加；0 为每份都收；商户后台也能改</span></label>
        <label class="row"><span>满减</span><input name="full_reduce" value="<?=h(clr_merchant::fullReduceText($r->full_reduce ?? []))?>" maxlength="200" placeholder="如 20-3, 40-8 表示满20减3、满40减8，不设留空"> <span class="muted">按菜品金额（不含配送费），商户承担</span></label>
        <div class="row"><span>到店自取</span><div class="checks"><label><input type="checkbox" name="pickup_allowed" value="1" <?=(int)($r->pickup_allowed ?? 1)===1?'checked':''?>> 允许这家店使用自取功能</label>
            <span class="muted">允许后商户在商户后台自己决定是否打开到店自取、自取时段（默认关闭）；不允许时两个都不生效<?php if(isset($r->pickup_on)): ?>（商户<?=(int)$r->pickup_on===1?'已打开':'未打开'?>）<?php endif; ?></span></div></div>
        <?php $pp = is_string($r->pickup_periods ?? null) ? json_decode($r->pickup_periods,true) : ($r->pickup_periods ?? []);
              $ppText = implode(', ',array_map(fn($p)=>((array)$p)['start'].'-'.((array)$p)['end'],is_array($pp) ? $pp : [])); ?>
        <div class="row"><span>自取开关</span><div class="checks"><label><input type="checkbox" name="pickup_period_on" value="1" <?=(int)($r->pickup_period_on ?? 0)===1?'checked':''?>> 在自取时段里接到店自取的单</label>
            <span class="muted">商户在商户后台也能改</span></div></div>
        <label class="row"><span>自取时段</span><input name="pickup_periods" value="<?=h($ppText)?>" maxlength="100" placeholder="如 06:00-07:30, 19:40-22:00"> <span class="muted">只能在外卖配送时段（系统设置 → 订单相关设置，默认 07:30-19:40）以外；打开自取开关后这些时段里小程序只能下自取单</span></label>
        <div class="row"><span>预约明天</span><div class="checks"><label><input type="checkbox" name="book_tomorrow" value="1" <?=(int)($r->book_tomorrow ?? 0)===1?'checked':''?>> 今天打烊后顾客可以预约明天送达</label>
            <span class="muted">不勾只能预约当天，打烊后不能下单；商户后台也能改</span></div></div>
        <label class="row"><span>人均价(元)</span><input name="avg_price" type="number" step="0.01" min="0" value="<?=h($r->avg_price ?? '0')?>"></label>
        <label class="row"><span>月销量</span><input name="monthly_sales" type="number" min="0" value="<?=h($r->monthly_sales ?? 0)?>"></label>
        <label class="row"><span>排序</span><input name="sort" type="number" value="<?=h($r->sort ?? 0)?>" placeholder="数字越小越靠前"></label>
        <label class="row"><span>门店描述</span><input name="description" value="<?=h($r->description ?? '')?>" maxlength="200"></label>
        <label class="row"><span>店铺公告</span><textarea name="notice" rows="2" maxlength="500"><?=h($r->notice ?? '')?></textarea></label>
        <div class="row"><span>公告</span><div class="checks"><label><input type="checkbox" name="notice_on" value="1" <?=(int)($r->notice_on ?? 0)===1?'checked':''?>> 在顾客端显示公告</label></div></div>
        <label class="row"><span>预计送达(分钟)</span><input name="delivery_minutes" type="number" min="10" max="240" value="<?=h($r->delivery_minutes ?? 30)?>"></label>
        <div class="row"><span>状态</span><div class="checks">
            <label><input type="checkbox" name="is_open" value="1" <?=(int)($r->is_open ?? 1)===1?'checked':''?>> 营业中</label>
            <label><input type="checkbox" name="shop_status" value="1" <?=(int)($r->shop_status ?? 1)===1?'checked':''?>> 上架(顾客端可见)</label>
            <label title="关了顾客端照常显示这家店、能看菜单，不能下外卖单；到店自取、扫桌码堂食照常"><input type="checkbox" name="delivery_on" value="1" <?=(int)($r->delivery_on ?? 1)===1?'checked':''?>> 外卖配送(关了显示「外卖停止配送」)</label>
        </div></div>
    </div>
    <div class="card form" style="max-width:none">
        <h2>后台管理信息 <span class="muted">· 顾客端看不到</span></h2>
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
        <label class="row"><span>后台标签</span>
            <select name="tag">
                <option value="">无</option>
                <?php foreach ($this->data->tags as $t): ?><option <?=($r->tag ?? '')===$t?'selected':''?>><?=h($t)?></option><?php endforeach; ?>
            </select>
        </label>
        <div class="row"><span>开关</span>
            <div class="checks">
                <?php foreach ($extSwitches as $k => $label): ?>
                    <label><input type="checkbox" name="<?=h($k)?>" value="1" <?=(int)($r->$k ?? ($k==='is_show'||$k==='show_sales'?1:0))===1?'checked':''?>> <?=h($label)?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="row"><span>热度</span><input name="hot" type="number" min="0" value="<?=h($r->hot ?? 0)?>"></label>
        <label class="row"><span>营业执照名</span><input name="business_name" value="<?=h($r->business_name ?? '')?>" maxlength="100"></label>
        <div class="row"><span>营业执照图片</span><div class="upload-row"><input name="license_img" id="m-license_img" data-preview value="<?=h($r->license_img ?? '')?>" placeholder="https://... 或点右边上传" aria-label="营业执照图片"><button type="button" class="btn sm" data-upload="shop" data-target="m-license_img">上传图片</button></div></div>
        <div class="row"><span>餐饮许可证图片</span><div class="upload-row"><input name="food_license_img" id="m-food_license_img" data-preview value="<?=h($r->food_license_img ?? '')?>" placeholder="https://... 或点右边上传" aria-label="餐饮许可证图片"><button type="button" class="btn sm" data-upload="shop" data-target="m-food_license_img">上传图片</button></div></div>
        <label class="row"><span>餐饮许可到期日</span><input name="food_license_end" type="date" value="<?=h($r->food_license_end ?? '')?>"></label>
        <div class="row"><span>健康证图片</span><div class="upload-row"><input name="health_cert_img" id="m-health_cert_img" data-preview value="<?=h($r->health_cert_img ?? '')?>" placeholder="https://... 或点右边上传" aria-label="健康证图片"><button type="button" class="btn sm" data-upload="shop" data-target="m-health_cert_img">上传图片</button></div></div>
        <label class="row"><span>健康证到期日</span><input name="health_cert_end" type="date" value="<?=h($r->health_cert_end ?? '')?>"></label>
        <div class="actions"><button class="btn primary" type="submit">保存</button> <a class="btn" href="/merchant">返回</a></div>
    </div>
</form>
