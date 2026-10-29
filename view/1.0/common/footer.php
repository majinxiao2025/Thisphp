<?php
/**
 * 商户后台公共尾：底部导航
 * 2026-10-25
 */
$tab = $this->data->tab ?? '';
$tabs = ['index'=>['/','首页','⌂'],'order'=>['/order','订单','▤'],'dish'=>['/dish','菜品','☰'],'shop'=>['/shop','店铺','✎'],'account'=>['/account','我的','☺']];
?>
<footer class="copyright">青岛亲点科技有限公司·技术支持</footer>
</main>
<nav class="tabbar">
    <?php foreach ($tabs as $k=>[$url,$label,$ico]): ?>
        <a class="<?=$tab===$k?'on':''?>" href="<?=h($url)?>"><span class="ico" aria-hidden="true"><?=h($ico)?></span><?=h($label)?></a>
    <?php endforeach; ?>
</nav>
<div id="toast" class="toast" hidden></div>
<script src="<?=h($this->asset('js/shop.js'))?>"></script>
</body>
</html>
