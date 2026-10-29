<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?=h($this->data->csrf)?>">
    <title>登录 - <?=h($this->config->info->sitename)?></title>
    <link rel="stylesheet" href="<?=h($this->asset('css/admin.css'))?>">
</head>
<body class="login-page">
<form class="login-box card" method="post" action="/login/submit" data-ajax>
    <h1><?=h($this->config->info->sitename)?></h1>
    <label>账号<input name="username" autocomplete="username" required maxlength="50" autofocus></label>
    <label>密码<input name="password" type="password" autocomplete="current-password" required maxlength="200"></label>
    <button class="btn primary block" type="submit">登录</button>
</form>
<div style="position:fixed;left:0;right:0;bottom:16px;text-align:center;font-size:12px;color:var(--muted)">青岛亲点科技有限公司·技术支持</div>
<div id="toast" class="toast" hidden></div>
<script src="<?=h($this->asset('js/admin.js'))?>"></script>
</body>
</html>
