<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#e8558f">
    <meta name="csrf" content="<?=h($this->data->csrf)?>">
    <title>登录 - <?=h($this->config->info->sitename)?></title>
    <link rel="stylesheet" href="<?=h($this->asset('css/shop.css'))?>">
</head>
<body class="login-page">
<form class="login-box card form" method="post" action="/login/submit" data-ajax>
    <h1><?=h($this->config->info->sitename)?></h1>
    <p class="muted small">用平台开通的手机号登录</p>
    <label class="row"><span>手机号</span><input name="phone" type="tel" inputmode="numeric" autocomplete="username" required maxlength="11" pattern="1\d{10}" autofocus></label>
    <label class="row"><span>密码</span><input name="password" type="password" autocomplete="current-password" required maxlength="72"></label>
    <button class="btn primary block" type="submit">登录</button>
</form>
<footer class="copyright login-copyright">青岛亲点科技有限公司·技术支持</footer>
<div id="toast" class="toast" hidden></div>
<script src="<?=h($this->asset('js/shop.js'))?>"></script>
</body>
</html>
