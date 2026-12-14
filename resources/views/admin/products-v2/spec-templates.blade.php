@extends('admin.layouts.master')

@php
    use Illuminate\Support\Facades\Route as R;

    $listUrl = R::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => 'Plantillas de especificaciones', 'url' => null],
    ];
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $listUrl],
        ['id' => 'tpl-add', 'label' => 'Agregar campo', 'icon' => 'plus', 'group' => 2, 'primary' => true, 'enabled' => $canEdit,
            'permission' => ['categories', 'edit']],
    ];
    $config = [
        'dataUrl'  => url('/admin/productos-v2/plantillas-specs/categoria'),
        'storeUrl' => route('admin.products-v2.spec-templates.store'),
        'rowUrl'   => url('/admin/productos-v2/plantillas-specs'),
        'csrf'     => csrf_token(),
        'canEdit'  => $canEdit,
        'selected' => $selected,
    ];
@endphp

@section('title', 'Plantillas de especificaciones · Productos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" title="Plantillas de especificaciones" :breadcrumb="$breadcrumb" :actions="$actions" module="Ecommerce › Productos" :back="$listUrl">
    <div class="sapst" id="sapSpecTpl">
        <aside class="sapst-cats sapf-card">
            <label class="sapst-search">
                <span class="sr-only">Buscar categoría</span>
                <input type="search" id="sapstFilter" placeholder="Buscar categoría…" autocomplete="off">
            </label>
            <ul class="sapst-catlist" id="sapstCats" role="listbox" aria-label="Categorías">
                @foreach ($categories as $c)
                    <li role="option" tabindex="-1" data-id="{{ $c['id'] }}" data-label="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($c['label'])) }}"
                        aria-selected="{{ $c['id'] === $selected ? 'true' : 'false' }}" class="{{ $c['id'] === $selected ? 'is-on' : '' }} {{ $c['active'] ? '' : 'is-inactive' }}">
                        <span class="sapst-catname">{{ $c['label'] }}</span>
                        <span class="sapst-count" data-count>{{ $c['count'] ?: '' }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($categories->isEmpty())
                <p class="sapf-help">No hay categorías todavía.</p>
            @endif
        </aside>

        <section class="sapst-main sapf-card">
            <div class="sapf-card-head">
                <span>
                    <h2 class="sapf-card-title" id="sapstTitle">Plantilla</h2>
                    <span class="sapf-help">Al capturar un producto de esta categoría, «Aplicar plantilla de la categoría» agrega estos campos con su unidad. Las subcategorías heredan la plantilla de sus categorías padre. Obligatoria = solo aviso en «Lo obligatorio»; nunca impide guardar.</span>
                </span>
            </div>
            <table class="sapf-table sapst-table">
                <thead><tr><th style="width:44px">Orden</th><th>Especificación</th><th style="width:120px">Unidad</th><th style="width:110px">Obligatoria</th><th style="width:150px"></th></tr></thead>
                <tbody id="sapstRows"></tbody>
            </table>
            <p class="sapf-help" id="sapstEmpty" hidden>Esta categoría no tiene plantilla propia.</p>
            <div class="sapst-inherited" id="sapstInherited" hidden>
                <h3 class="sapf-card-title">Heredado de categorías padre</h3>
                <ul id="sapstInheritedList"></ul>
            </div>
            @if ($canEdit)
                <form class="sapst-new" id="sapstNew" autocomplete="off">
                    <input type="text" name="name" maxlength="120" placeholder="Ej. Potencia" aria-label="Especificación" required>
                    <input type="text" name="unit" maxlength="30" placeholder="Unidad (HP)" aria-label="Unidad">
                    <label class="sapst-check"><input type="checkbox" name="is_required" value="1"> Obligatoria</label>
                    <button type="submit" class="sapf-btn is-primary">Agregar</button>
                    <span class="sapf-error" id="sapstNewError" hidden></span>
                </form>
            @endif
        </section>
    </div>
</x-sap.page>

<script>
(function () {
    'use strict';
    var C = @json($config);
    var rowsBody = document.getElementById('sapstRows');
    var empty = document.getElementById('sapstEmpty');
    var title = document.getElementById('sapstTitle');
    var form = document.getElementById('sapstNew');
    var errBox = document.getElementById('sapstNewError');
    var current = C.selected || 0;
    var rows = [];

    function S() { return window.SAP || {}; }
    function say(msg, tone) { if (S().status) S().status(msg, tone || 'info'); }
    function req(url, method, body) {
        return fetch(url, { method: method, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { status: r.status, data: d }; }); });
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function firstError(d) { if (d && d.errors) { var k = Object.keys(d.errors)[0]; return d.errors[k][0]; } return (d && d.message) || 'No se pudo guardar.'; }
    function setCount() {
        var li = document.querySelector('#sapstCats li[data-id="' + current + '"] [data-count]');
        if (li) li.textContent = rows.length || '';
    }

    function render() {
        rowsBody.innerHTML = '';
        rows.forEach(function (r, i) {
            var tr = document.createElement('tr');
            tr.setAttribute('data-id', r.id);
            if (C.canEdit) {
                tr.innerHTML = '<td class="sapst-order"><button type="button" class="sapf-link" data-up title="Subir" ' + (i === 0 ? 'disabled' : '') + '>↑</button> ' +
                    '<button type="button" class="sapf-link" data-down title="Bajar" ' + (i === rows.length - 1 ? 'disabled' : '') + '>↓</button></td>' +
                    '<td><input type="text" data-f="name" maxlength="120" value="' + esc(r.name) + '" aria-label="Especificación"></td>' +
                    '<td><input type="text" data-f="unit" maxlength="30" value="' + esc(r.unit || '') + '" aria-label="Unidad"></td>' +
                    '<td><label class="sapst-check"><input type="checkbox" data-f="is_required" ' + (r.is_required ? 'checked' : '') + '> Sí</label></td>' +
                    '<td><button type="button" class="sapf-link is-danger" data-del>Quitar</button></td>';
            } else {
                tr.innerHTML = '<td>' + (i + 1) + '</td><td>' + esc(r.name) + '</td><td>' + esc(r.unit || '—') + '</td><td>' + (r.is_required ? 'Sí' : 'No') + '</td><td></td>';
            }
            rowsBody.appendChild(tr);
        });
        empty.hidden = rows.length > 0;
        setCount();
    }

    function load(id) {
        if (!id) return;
        current = id;
        document.querySelectorAll('#sapstCats li').forEach(function (li) {
            var on = String(li.getAttribute('data-id')) === String(id);
            li.classList.toggle('is-on', on); li.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        try { history.replaceState(null, '', '?categoria=' + id); } catch (x) { /* nada */ }
        req(C.dataUrl + '/' + id, 'GET').then(function (res) {
            if (res.status !== 200) { say('No se pudo cargar la plantilla.', 'bad'); return; }
            title.textContent = 'Plantilla · ' + res.data.category.label;
            rows = res.data.own || [];
            var ownNames = rows.map(function (r) { return r.name.toLowerCase(); });
            var inh = (res.data.effective || []).filter(function (e) { return ownNames.indexOf(String(e.name).toLowerCase()) < 0; });
            var box = document.getElementById('sapstInherited'), list = document.getElementById('sapstInheritedList');
            list.innerHTML = inh.map(function (e) { return '<li>' + esc(e.name) + (e.unit ? ' · ' + esc(e.unit) : '') + (e.required ? ' · obligatoria' : '') + ' <span class="sapf-muted">(' + esc(e.category) + ')</span></li>'; }).join('');
            box.hidden = !inh.length;
            render();
        });
    }

    document.getElementById('sapstCats').addEventListener('click', function (e) {
        var li = e.target.closest('li[data-id]'); if (li) load(li.getAttribute('data-id'));
    });
    document.getElementById('sapstFilter').addEventListener('input', function () {
        var q = this.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
        document.querySelectorAll('#sapstCats li').forEach(function (li) { li.hidden = q && li.getAttribute('data-label').indexOf(q) < 0; });
    });

    if (C.canEdit) {
        rowsBody.addEventListener('change', function (e) {
            var inp = e.target.closest('[data-f]'); if (!inp) return;
            var tr = inp.closest('tr'); var id = tr.getAttribute('data-id');
            var r = rows.filter(function (x) { return String(x.id) === String(id); })[0]; if (!r) return;
            var body = { name: tr.querySelector('[data-f="name"]').value, unit: tr.querySelector('[data-f="unit"]').value, is_required: tr.querySelector('[data-f="is_required"]').checked ? 1 : 0 };
            req(C.rowUrl + '/' + id, 'PUT', body).then(function (res) {
                if (res.status === 200) { Object.assign(r, res.data.row); say(res.data.message, 'ok'); }
                else { say(firstError(res.data), 'bad'); render(); }
            });
        });
        rowsBody.addEventListener('click', function (e) {
            var tr = e.target.closest('tr'); if (!tr) return;
            var id = tr.getAttribute('data-id');
            var idx = rows.findIndex(function (x) { return String(x.id) === String(id); });
            if (e.target.closest('[data-del]')) {
                var go = S().confirm ? S().confirm({ title: '¿Quitar «' + rows[idx].name + '» de la plantilla?', message: 'Los productos que ya lo tienen no cambian.', confirmLabel: 'Quitar', danger: true }) : Promise.resolve(window.confirm('¿Quitar de la plantilla?'));
                go.then(function (ok) {
                    if (!ok) return;
                    req(C.rowUrl + '/' + id, 'DELETE').then(function (res) {
                        if (res.status === 200) { rows.splice(idx, 1); render(); say(res.data.message, 'ok'); } else say('No se pudo quitar.', 'bad');
                    });
                });
                return;
            }
            var dir = e.target.closest('[data-up]') ? -1 : (e.target.closest('[data-down]') ? 1 : 0);
            if (!dir) return;
            var j = idx + dir; if (j < 0 || j >= rows.length) return;
            var tmp = rows[idx]; rows[idx] = rows[j]; rows[j] = tmp;
            render();
            req(C.dataUrl + '/' + current + '/orden', 'POST', { ids: rows.map(function (x) { return x.id; }) });
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            errBox.hidden = true;
            var body = { category_id: current, name: form.name.value, unit: form.unit.value, is_required: form.is_required.checked ? 1 : 0 };
            req(C.storeUrl, 'POST', body).then(function (res) {
                if (res.status === 200) { rows.push(res.data.row); render(); form.reset(); form.name.focus(); say(res.data.message, 'ok'); }
                else { errBox.textContent = firstError(res.data); errBox.hidden = false; }
            });
        });
        document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'tpl-add' && form) form.name.focus(); });
    }

    load(current);
})();
</script>
@endsection
