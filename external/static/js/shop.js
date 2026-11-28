/**
 * 商户后台通用交互(与代理后台 admin.js 相同) 2026-10-25
 * <form data-ajax [data-confirm="确定？"]>   表单 AJAX 提交，成功后跳 data.url 或刷新
 * <button data-post="/x/y" data-id="1" data-confirm="确定？">   POST 一个动作，附带 data-* 参数（加 data-stay 成功后不刷新）
 * <input type="checkbox" data-toggle="/x/toggle" data-id="1" data-field="is_show">   开关即时保存
 * <b data-countdown="秒数" data-done="到时显示的文字">   倒计时「X分XX秒」（退款申请自动退款提醒，2026-11-16）
 */
(function () {
    var csrf = (document.querySelector('meta[name=csrf]') || {}).content || '';

    function toast(msg, err) {
        var el = document.getElementById('toast');
        if (!el) return;
        el.textContent = msg;
        el.className = 'toast' + (err ? ' err' : '');
        el.hidden = false;
        clearTimeout(toast.t);
        toast.t = setTimeout(function () { el.hidden = true; }, Math.max(2200, String(msg).length * 150)); // 长提示多停一会儿
    }

    function post(url, body) {
        body.append('_csrf', csrf);
        return fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (r) {
            return r.json().catch(function () { return {result: 'fail', msg: '服务器错误(' + r.status + ')'}; });
        }).then(function (res) {
            if (res.result !== 'success') {
                toast(res.msg || '操作失败', true);
                throw res;
            }
            if (res.msg) toast(res.msg);
            return res;
        });
    }

    function done(res) {
        setTimeout(function () {
            if (res.data && res.data.url) location.href = res.data.url;
            else location.reload();
        }, 500);
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute('data-ajax')) return;
        e.preventDefault();
        if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
        var btn = form.querySelector('[type=submit]');
        if (btn) btn.disabled = true;
        post(form.action, new FormData(form)).then(done).catch(function () {
            if (btn) btn.disabled = false;
        });
    });

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-post]');
        if (!el) return;
        e.preventDefault();
        if (el.dataset.confirm && !confirm(el.dataset.confirm)) return;
        var body = new FormData();
        Object.keys(el.dataset).forEach(function (k) {
            if (k !== 'post' && k !== 'confirm' && k !== 'prompt' && k !== 'promptValue' && k !== 'stay') body.append(k, el.dataset[k]);
        });
        if (el.dataset.prompt) {
            // data-prompt-value 是输入框里预先填好的内容
            var v = prompt(el.dataset.prompt, el.dataset.promptValue || '');
            if (v === null) return;
            body.append('remark', v);
        }
        // data-stay：成功后不刷新页面，只显示提示（如打印小票，提示里有缺纸、离线的说明）
        if (el.hasAttribute('data-stay')) {
            el.disabled = true;
            post(el.dataset.post, body).catch(function () {}).then(function () { el.disabled = false; });
            return;
        }
        post(el.dataset.post, body).then(done).catch(function () {});
    });

    /**
     * 图片上传：<button type="button" data-upload="dish" data-target="输入框id">
     * 超过 1.8MB 的 jpg/png/webp 先在浏览器缩到最长边 2400px 转 JPEG，兼容服务器较小的上传限制
     */
    function shrink(file) {
        if (file.size <= 1.8 * 1024 * 1024 || !/^image\/(jpeg|png|webp)$/.test(file.type)) return Promise.resolve(file);
        return new Promise(function (resolve) {
            var img = new Image();
            img.onload = function () {
                var max = 2400, w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, max / Math.max(w, h));
                var c = document.createElement('canvas');
                c.width = Math.round(w * k); c.height = Math.round(h * k);
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); // png 透明底转成白底
                ctx.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(img.src);
                c.toBlob(function (b) { resolve(b ? new File([b], 'image.jpg', {type: 'image/jpeg'}) : file); }, 'image/jpeg', 0.9);
            };
            img.onerror = function () { resolve(file); };
            img.src = URL.createObjectURL(file);
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-upload]');
        if (!btn) return;
        e.preventDefault();
        var target = document.getElementById(btn.dataset.target);
        var picker = document.createElement('input');
        picker.type = 'file';
        picker.accept = 'image/jpeg,image/png,image/webp,image/gif';
        picker.onchange = function () {
            if (!picker.files.length) return;
            btn.disabled = true;
            var text = btn.textContent;
            btn.textContent = '上传中…';
            shrink(picker.files[0]).then(function (file) {
                var body = new FormData();
                body.append('file', file);
                return post('/upload/image?dir=' + encodeURIComponent(btn.dataset.upload), body);
            }).then(function (res) {
                if (target && res.data && res.data.url) {
                    target.value = res.data.url;
                    target.dispatchEvent(new Event('input', {bubbles: true}));
                }
            }).catch(function () {}).then(function () {
                btn.disabled = false;
                btn.textContent = text;
            });
        };
        picker.click();
    });

    /**
     * 图片预览：<input data-preview> 下方显示缩略图，地址改了自动刷新，点缩略图全屏看大图(点任意处或 Esc 关闭)
     */
    function isImgUrl(v) { return /^(https?:)?\/\//i.test(v) || /^\/[^\/]/.test(v); }

    document.querySelectorAll('input[data-preview]').forEach(function (input) {
        var img = document.createElement('img');
        img.className = 'preview';
        img.alt = '';
        img.title = '点击查看大图';
        (input.closest('.upload-row') || input).after(img);
        function sync() {
            var v = input.value.trim();
            img.hidden = !isImgUrl(v);
            if (!img.hidden && img.getAttribute('src') !== v) img.src = v;
        }
        img.onerror = function () { img.hidden = true; };
        input.addEventListener('input', sync);
        sync();
    });

    document.addEventListener('click', function (e) {
        var img = e.target.closest('img.preview');
        if (!img) return;
        var box = document.createElement('div');
        box.className = 'lightbox';
        var big = document.createElement('img');
        big.src = img.src;
        big.alt = '';
        box.appendChild(big);
        function close() { box.remove(); document.removeEventListener('keydown', esc); }
        function esc(ev) { if (ev.key === 'Escape') close(); }
        box.addEventListener('click', close);
        document.addEventListener('keydown', esc);
        document.body.appendChild(box);
    });

    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!el.dataset || !el.dataset.toggle) return;
        var body = new FormData();
        body.append('id', el.dataset.id);
        body.append('field', el.dataset.field);
        body.append('value', el.checked ? '1' : '0');
        post(el.dataset.toggle, body).catch(function () { el.checked = !el.checked; });
    });

    //倒计时：按页面打开时服务器给的剩余秒数算，不依赖手机时间准不准
    var cds = [].slice.call(document.querySelectorAll('[data-countdown]'));
    if (cds.length) {
        var start = Date.now();
        var tick = function () {
            var gone = Math.floor((Date.now() - start) / 1000);
            cds.forEach(function (el) {
                var left = parseInt(el.dataset.countdown, 10) - gone;
                el.textContent = left > 0 ? Math.floor(left / 60) + '分' + ('0' + left % 60).slice(-2) + '秒' : (el.dataset.done || '');
            });
        };
        setInterval(tick, 1000);
    }
})();
