<?php
/**
 * 后台公共头：顶部导航 + 侧栏(只显示有权限的页面)
 * 控制器设置 $this->data->active = 当前页面的权限 key，用来高亮
 * 2026-10-22
 */
$active = $this->data->active ?? '';
$navs = [];
foreach ($this->data->menu as $nav){
    $items = array_values(array_filter($nav['items'],fn($i)=>!empty($i['public']) || $this->can($i['perm'] ?? $i['key'])));
    if(!$items)continue;
    $nav['items'] = $items;
    $nav['on'] = in_array($active,array_column($items,'key'),true);
    $navs[] = $nav;
}
$current = array_values(array_filter($navs,fn($n)=>$n['on']))[0] ?? ($navs[0] ?? ['items'=>[]]);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?=h($this->data->csrf)?>">
    <title><?=h($this->data->title)?> - <?=h($this->config->info->sitename)?></title>
    <link rel="stylesheet" href="<?=h($this->asset('css/admin.css'))?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/"><?=h($this->config->info->sitename)?></a>
    <nav class="topnav">
        <?php foreach ($navs as $nav): ?>
            <?php //同一页面出现在多个菜单里时（如打印机），只高亮显示侧栏的那一个 ?>
            <a class="<?=$nav['title']===($current['title'] ?? null)?'on':''?>" href="<?=h($nav['items'][0]['url'])?>"><?=h($nav['title'])?></a>
        <?php endforeach; ?>
    </nav>
    <div class="user">
        <span><?=h($this->data->admin->realname ?: $this->data->admin->username)?></span>
        <button type="button" class="link" data-post="/login/logout">退出</button>
    </div>
</header>
<div class="layout">
    <aside class="sidebar">
        <?php $group = null; foreach ($current['items'] as $item): ?>
            <?php if(isset($item['group']) && $item['group'] !== $group): $group = $item['group']; ?><div class="side-group"><?=h($group)?></div><?php endif; ?>
            <a class="<?=$item['key']===$active?'on':''?>" href="<?=h($item['url'])?>"><?=h($item['title'])?></a>
        <?php endforeach; ?>
    </aside>
    <main class="main">
