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
    <!-- 记住账号（2026-11-18）：30 天内免登录（App 重启也不用再登），手机号也记在本机，下次自动填好 -->
    <label class="remember"><input type="checkbox" name="remember" value="1" checked> 记住账号（30 天内免登录）</label>
    <button class="btn primary block" type="submit">登录</button>
    <!-- 商户 App 里显示版本号（App 注入的 QindianApp.version()），浏览器里不显示 -->
    <p class="app-version" data-app-version hidden></p>
</form>
<script>
(function () {
    var form = document.querySelector('.login-box');
    var phone = form.querySelector('[name=phone]');
    var remember = form.querySelector('[name=remember]');
    try {
        var saved = localStorage.getItem('shop_phone');
        if (saved && !phone.value) { phone.value = saved; form.querySelector('[name=password]').focus(); }
        if (localStorage.getItem('shop_remember') === '0') remember.checked = false;
    } catch (e) {}
    form.addEventListener('submit', function () {
        try {
            localStorage.setItem('shop_remember', remember.checked ? '1' : '0');
            if (remember.checked) localStorage.setItem('shop_phone', phone.value); else localStorage.removeItem('shop_phone');
        } catch (e) {}
    });
    var ver = form.querySelector('[data-app-version]');
    if (window.QindianApp && window.QindianApp.version) {
        try { ver.textContent = '亲点商户 App v' + window.QindianApp.version(); ver.hidden = false; } catch (e) {}
    }
})();
</script>
<footer class="copyright login-copyright">青岛亲点科技有限公司·技术支持</footer>
<div id="toast" class="toast" hidden></div>
<script src="<?=h($this->asset('js/shop.js'))?>"></script>
</body>
</html>
