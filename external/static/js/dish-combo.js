/**
 * 套餐内容编辑器：把 <div data-dish-combo="隐藏输入框 id"> 渲染成一行一样「名称 + 数量 + 删除」，下面一个「添加一样」
 * 隐藏输入框里存 JSON：[{"name":"可乐","count":1}]，没有内容时为空串（不是套餐）；后台保存时再整理（cls_order::comboItems()）
 * 每次修改都同步到隐藏输入框，编辑器自己的输入框没有 name，不会被提交
 * 代理后台 global_admin 里有一份相同的文件，改的时候两边一起改
 * 2026-11-16
 */
(function () {
    'use strict';

    function init(box) {
        var input = document.getElementById(box.getAttribute('data-dish-combo'));
        var items = [];
        try { items = JSON.parse(input.value || '[]') || []; } catch (e) { items = []; }
        if (!Array.isArray(items)) items = [];

        function sync() {
            var out = items.filter(function (i) { return String(i.name || '').trim() !== ''; }).map(function (i) {
                return { name: String(i.name).trim().slice(0, 20), count: Math.max(1, Math.min(99, parseInt(i.count, 10) || 1)) };
            });
            input.value = out.length ? JSON.stringify(out) : '';
        }

        function render() {
            box.innerHTML = '';
            items.forEach(function (item, index) {
                var row = document.createElement('div');
                row.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:6px';
                var name = document.createElement('input');
                name.placeholder = '如 可乐(中)';
                name.maxLength = 20;
                name.value = item.name || '';
                name.style.flex = '1';
                name.setAttribute('aria-label', '套餐里的一样');
                name.addEventListener('input', function () { item.name = name.value; sync(); });
                var count = document.createElement('input');
                count.type = 'number';
                count.min = '1';
                count.max = '99';
                count.value = item.count || 1;
                count.style.width = '64px';
                count.setAttribute('aria-label', '数量');
                count.addEventListener('input', function () { item.count = count.value; sync(); });
                var unit = document.createElement('span');
                unit.textContent = '个';
                var del = document.createElement('button');
                del.type = 'button';
                del.className = 'btn sm danger';
                del.textContent = '删除';
                del.addEventListener('click', function () { items.splice(index, 1); sync(); render(); });
                row.appendChild(name);
                row.appendChild(count);
                row.appendChild(unit);
                row.appendChild(del);
                box.appendChild(row);
            });
            var add = document.createElement('button');
            add.type = 'button';
            add.className = 'btn sm';
            add.textContent = '+ 添加一样';
            add.addEventListener('click', function () {
                items.push({ name: '', count: 1 });
                render();
                var inputs = box.querySelectorAll('input:not([type=number])');
                if (inputs.length) inputs[inputs.length - 1].focus();
            });
            box.appendChild(add);
        }

        sync();
        render();
    }

    document.querySelectorAll('[data-dish-combo]').forEach(init);
})();
