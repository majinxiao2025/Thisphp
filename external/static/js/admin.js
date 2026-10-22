/**
 * 后台通用交互 2026-10-22
 * <form data-ajax [data-confirm="确定？"]>   表单 AJAX 提交，成功后跳 data.url 或刷新
 * <button data-post="/x/y" data-id="1" data-confirm="确定？">   POST 一个动作，附带 data-* 参数
 * <input type="checkbox" data-toggle="/x/toggle" data-id="1" data-field="is_show">   开关即时保存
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
        toast.t = setTimeout(function () { el.hidden = true; }, 2200);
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
            if (k !== 'post' && k !== 'confirm' && k !== 'prompt') body.append(k, el.dataset[k]);
        });
        if (el.dataset.prompt) {
            var v = prompt(el.dataset.prompt, '');
            if (v === null) return;
            body.append('remark', v);
        }
        post(el.dataset.post, body).then(done).catch(function () {});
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
})();
