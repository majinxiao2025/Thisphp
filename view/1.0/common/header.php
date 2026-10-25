<?php
/**
 * 商户后台公共头：顶栏(标题，可带返回)
 * 控制器设置 $this->data->tab 高亮底部导航，$this->data->back 显示返回链接
 * 2026-10-25
 */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#e8558f">
    <meta name="csrf" content="<?=h($this->data->csrf)?>">
    <title><?=h($this->data->title)?> - <?=h($this->config->info->sitename)?></title>
    <link rel="stylesheet" href="<?=h($this->asset('css/shop.css'))?>">
</head>
<body>
<header class="topbar">
    <?php if(!empty($this->data->back)): ?><a class="side" href="<?=h($this->data->back)?>">‹ 返回</a><?php else: ?><span class="side"></span><?php endif; ?>
    <h1><?=h($this->data->title)?></h1>
    <span class="side right"></span>
</header>
<main class="main">
<?php if(is_array($this->data->flash ?? null)): ?><div class="notice<?=!empty($this->data->flash['ok'])?' ok':''?>"><?=h($this->data->flash['msg'] ?? '')?></div><?php endif; ?>
