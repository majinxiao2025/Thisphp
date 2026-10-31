/**
 * 菜品规格/口味编辑器：把 <div data-dish-options="隐藏输入框 id"> 渲染成可增删的分组和选项
 * 隐藏输入框里存 JSON：[{"name":"份量","multi":false,"required":true,"items":[{"name":"大份","price":300}]}]，price 为加价（分）
 * 每次修改都同步到隐藏输入框，表单提交时直接带上；编辑器自己的输入框没有 name，不会被提交
 * 代理后台 global_admin 里有一份相同的文件，改的时候两边一起改
 * 2026-10-31
 */
(function () {
    'use strict';

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') node.textContent = attrs[k];
            else if (k === 'checked') node.checked = !!attrs[k];
            else if (k === 'value') node.value = attrs[k];
            else node.setAttribute(k, attrs[k]);
        });
        (children || []).forEach(function (c) { node.appendChild(c); });
        return node;
    }

    function init(box) {
        var input = document.getElementById(box.getAttribute('data-dish-options'));
        var groups = [];
        try { groups = JSON.parse(input.value || '[]') || []; } catch (e) { groups = []; }

        function sync() {
            var out = [];
            groups.forEach(function (g) {
                var items = g.items.filter(function (i) { return i.name.trim() !== ''; }).map(function (i) {
                    return {name: i.name.trim(), price: Math.max(0, Math.round((parseFloat(i.yuan) || 0) * 100))};
                });
                if (g.name.trim() !== '' && items.length) out.push({name: g.name.trim(), multi: g.multi, required: g.required, items: items});
            });
            input.value = JSON.stringify(out);
        }

        //页面上显示元，存的是分
        groups.forEach(function (g) {
            g.items = (g.items || []).map(function (i) { return {name: i.name, yuan: i.price ? (i.price / 100).toString() : ''}; });
            g.multi = !!g.multi;
            g.required = !!g.required;
        });

        function render() {
            box.innerHTML = '';
            groups.forEach(function (g, gi) {
                var name = el('input', {value: g.name, placeholder: '分组名，如 份量、辣度、加料', maxlength: '20', style: 'width:200px'});
                name.addEventListener('input', function () { g.name = name.value; sync(); });
                var multi = el('input', {type: 'checkbox', checked: g.multi});
                multi.addEventListener('change', function () { g.multi = multi.checked; sync(); });
                var required = el('input', {type: 'checkbox', checked: g.required});
                required.addEventListener('change', function () { g.required = required.checked; sync(); });
                var del = el('button', {type: 'button', 'class': 'link danger', text: '删除分组'});
                del.addEventListener('click', function () { groups.splice(gi, 1); render(); sync(); });

                var rows = el('div', {'class': 'dish-option-items'});
                g.items.forEach(function (it, ii) {
                    var itName = el('input', {value: it.name, placeholder: '选项，如 大份', maxlength: '20', style: 'width:140px'});
                    itName.addEventListener('input', function () { it.name = itName.value; sync(); });
                    var itPrice = el('input', {value: it.yuan, type: 'number', step: '0.01', min: '0', placeholder: '加价(元)', style: 'width:90px'});
                    itPrice.addEventListener('input', function () { it.yuan = itPrice.value; sync(); });
                    var itDel = el('button', {type: 'button', 'class': 'link danger', text: '删除'});
                    itDel.addEventListener('click', function () { g.items.splice(ii, 1); render(); sync(); });
                    rows.appendChild(el('div', {'class': 'filter'}, [itName, document.createTextNode(' 加价 '), itPrice, document.createTextNode(' 元 '), itDel]));
                });
                var addItem = el('button', {type: 'button', 'class': 'btn sm', text: '+ 添加选项'});
                addItem.addEventListener('click', function () { g.items.push({name: '', yuan: ''}); render(); });

                box.appendChild(el('div', {'class': 'dish-option-group'}, [
                    el('div', {'class': 'filter'}, [
                        name,
                        el('label', {}, [multi, document.createTextNode(' 可多选')]),
                        el('label', {}, [required, document.createTextNode(' 必选')]),
                        del
                    ]),
                    rows,
                    addItem
                ]));
            });
            var addGroup = el('button', {type: 'button', 'class': 'btn sm', text: '+ 添加规格分组'});
            addGroup.addEventListener('click', function () {
                groups.push({name: '', multi: false, required: true, items: [{name: '', yuan: ''}, {name: '', yuan: ''}]});
                render();
            });
            box.appendChild(addGroup);
        }

        render();
        sync();
    }

    document.querySelectorAll('[data-dish-options]').forEach(init);
})();
