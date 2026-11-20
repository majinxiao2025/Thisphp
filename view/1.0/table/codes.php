<?php
/**
 * 打印桌码：单独的页面（不带顶栏和底部导航），A4 纸一页 6 张（2 列 × 3 行），打印或存 PDF 后沿虚线剪开贴在桌上
 * 小程序码 / 普通二维码（?type=link，内容是 table_link + 桌台 id，用 cdnjs 的 qrcodejs 在页面上画）两种可切换（2026-11-21）
 * 2026-11-20
 */
$shop = $this->data->user->shop->name;
$link = $this->data->type === 'link';
$q = $this->data->id ? '&id='.(int)$this->data->id : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>桌码 - <?=h($shop)?></title>
    <style>
        @page{size:A4;margin:10mm}
        *{box-sizing:border-box}
        body{margin:0;background:#f3f3f3;color:#222;font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif}
        .bar{display:flex;gap:10px;align-items:center;justify-content:space-between;padding:12px 16px;background:#fff;border-bottom:1px solid #eee;position:sticky;top:0}
        .bar a,.bar button{height:36px;padding:0 16px;border-radius:18px;border:1px solid #e8558f;background:#e8558f;color:#fff;font-size:15px;text-decoration:none;display:inline-flex;align-items:center;cursor:pointer}
        .bar a{background:#fff;color:#e8558f}
        .tip{padding:10px 16px;font-size:13px;color:#8a5a00;background:#fff7e6}
        .sheet{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0;max-width:190mm;margin:16px auto;background:#fff}
        .card{height:92mm;border:1px dashed #bbb;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2mm;padding:4mm;break-inside:avoid;page-break-inside:avoid}
        .shop{font-size:13pt;color:#555}
        .no{font-size:26pt;font-weight:800;letter-spacing:1px}
        .card img,.card .qr{width:46mm;height:46mm}
        .card .qr img,.card .qr canvas{width:100%!important;height:100%!important}
        .switch{display:flex;gap:6px}
        .switch a{height:32px;padding:0 12px;font-size:14px;border-color:#ddd;color:#555;background:#fff}
        .switch a.on{border-color:#e8558f;color:#e8558f;font-weight:700}
        .hint{font-size:12pt;font-weight:600}
        .hint small{display:block;font-size:9pt;font-weight:400;color:#666;text-align:center;margin-top:1mm}
        .empty{padding:40px;text-align:center;color:#888}
        @media print{body{background:#fff}.bar,.tip{display:none}.sheet{margin:0;max-width:none}}
        @media (max-width:520px){.sheet{grid-template-columns:minmax(0,1fr);margin:12px}}
    </style>
</head>
<body>
<div class="bar">
    <a href="/table">‹ 返回桌台</a>
    <?php if($this->data->link !== ''): ?><span class="switch"><a class="<?=$link?'':'on'?>" href="/table/codes?type=wxa<?=h($q)?>">小程序码</a><a class="<?=$link?'on':''?>" href="/table/codes?type=link<?=h($q)?>">普通二维码</a></span><?php endif; ?>
    <?php if($this->data->list): ?><button type="button" onclick="window.print()">打印 / 存为 PDF</button><?php endif; ?>
</div>
<?php if(!$link && !$this->data->wechat): ?><div class="tip">平台还没配置小程序密钥，桌码暂时生成不出来，请联系平台。</div><?php endif; ?>
<?php if($link): ?><div class="tip">普通二维码要用微信扫才能直接点餐；平台在小程序后台配好规则之前，扫出来是一个提示页。</div><?php endif; ?>
<?php if($this->data->list): ?>
<div class="sheet">
    <?php foreach ($this->data->list as $t): ?>
        <div class="card">
            <div class="shop"><?=h($shop)?></div>
            <div class="no"><?=h($t->name)?></div>
            <?php if($link): ?>
            <div class="qr" data-qr="<?=h($this->data->link.(int)$t->id)?>" role="img" aria-label="<?=h($t->name)?> 桌码"></div>
            <?php else: ?>
            <img src="/table/qrcode?id=<?=h($t->id)?>" alt="<?=h($t->name)?> 桌码">
            <?php endif; ?>
            <div class="hint">微信扫码 · 点餐付款<small>点好后单子直接送到后厨</small></div>
        </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
    <div class="empty">没有启用中的桌台</div>
<?php endif; ?>
<?php if($link && $this->data->list): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
//普通二维码：内容是 table_link + 桌台 id，纠错等级 M，画大一点打印清楚
document.querySelectorAll('[data-qr]').forEach(function(el){
    new QRCode(el, {text: el.getAttribute('data-qr'), width: 512, height: 512, correctLevel: QRCode.CorrectLevel.M});
});
</script>
<?php endif; ?>
</body>
</html>
