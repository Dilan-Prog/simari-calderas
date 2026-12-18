@extends('admin.layouts.master')

@section('title', 'Preferencias de navegación')

{{--
    Mi perfil › Preferencias de navegación (diseño «6 · Mi perfil › Preferencias de navegación»).
    Personales: no afectan a otros usuarios ni a los permisos. Por defecto: Árbol + Carpetas, buscador al inicio.
--}}
@php
    $saveUrl = \Illuminate\Support\Facades\Route::has('admin.nav.preferences.update') ? route('admin.nav.preferences.update') : null;
    $u = auth()->user();
    $who = trim(($u->full_name ?? '') . ' · ' . (optional($u->role)->name_role_es ?: optional($u->role)->name_role), ' ·');
    $ico = fn ($d) => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
    $gridP = 'M3 3h7v7H3ZM14 3h7v7h-7ZM14 14h7v7h-7ZM3 14h7v7H3Z';
    $folderP = 'M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z';
@endphp

@section('content')
<div class="sapnav-pref" data-sapnav-pref data-save-url="{{ $saveUrl }}">
    <nav class="sapnav-pref__crumbs" aria-label="Migas"><span>Mi perfil</span><span aria-hidden="true">›</span><b>Preferencias de navegación</b></nav>
    <div>
        <h1>Preferencias de navegación</h1>
        <p class="sapnav-pref__lead">Elige cómo ves y recorres Directorios y el buscador. Solo cambia tu vista: no afecta a otros usuarios ni a tus permisos.</p>
    </div>

    <div class="sapnav-pref__cols">
        <section class="sapnav-card sapnav-card--main" aria-labelledby="sapnav-card-nav">
            <div class="sapnav-card__head">
                <h2 id="sapnav-card-nav">Navegación</h2>
                <span class="sapnav-pill">Preferencia personal</span>
            </div>
            <div class="sapnav-card__body">
                <div class="sapnav-q">
                    <div><div class="sapnav-q__t" id="sapnav-lbl-icons">1. Estilo de íconos</div><div class="sapnav-q__d">Cómo se dibujan secciones, módulos y acciones.</div></div>
                    <div class="sapnav-seg" role="radiogroup" aria-labelledby="sapnav-lbl-icons">
                        <button type="button" role="radio" data-pref="iconStyle" data-val="iconos" aria-checked="{{ $prefs['iconStyle'] === 'iconos' ? 'true' : 'false' }}">{!! $ico($gridP) !!}Íconos</button>
                        <button type="button" role="radio" data-pref="iconStyle" data-val="carpetas" aria-checked="{{ $prefs['iconStyle'] === 'carpetas' ? 'true' : 'false' }}">{!! $ico($folderP) !!}Carpetas</button>
                    </div>
                    <p class="sapnav-q__help" data-help="icons"></p>
                </div>

                <div class="sapnav-q">
                    <div><div class="sapnav-q__t" id="sapnav-lbl-nav">2. Modo de navegación</div><div class="sapnav-q__d">Cómo se abren Directorios y los resultados del buscador.</div></div>
                    <div class="sapnav-opts sapnav-opts--2" role="radiogroup" aria-labelledby="sapnav-lbl-nav">
                        <label class="sapnav-opt">
                            <input type="radio" name="navMode" value="arbol" @checked($prefs['navMode'] === 'arbol')>
                            <span class="sapnav-opt__pic" aria-hidden="true">
                                <span style="flex:1.3"><i class="g" style="width:70%"></i><i style="width:85%;margin-left:10px"></i><i class="o" style="width:75%;margin-left:10px"></i><i style="width:60%;margin-left:20px"></i><i style="width:55%;margin-left:20px"></i><i class="g" style="width:65%"></i></span>
                                <span><i style="height:14px"></i><i style="height:14px"></i><i></i></span>
                            </span>
                            <span class="sapnav-opt__row"><span class="sapnav-opt__ring" aria-hidden="true"></span><span class="sapnav-opt__txt"><b>Árbol (una columna)</b><span>Una sola columna que se despliega: sección › módulos › acciones. El buscador filtra este mismo árbol. Es el valor por defecto.</span></span></span>
                        </label>
                        <label class="sapnav-opt">
                            <input type="radio" name="navMode" value="columnas" @checked($prefs['navMode'] === 'columnas')>
                            <span class="sapnav-opt__pic" aria-hidden="true">
                                <span><i class="g"></i><i class="o"></i><i></i><i></i></span>
                                <span><i class="o"></i><i></i><i></i></span>
                                <span><i></i><i></i></span>
                                <span style="flex:1.4"><i style="height:14px"></i><i style="height:14px"></i></span>
                            </span>
                            <span class="sapnav-opt__row"><span class="sapnav-opt__ring" aria-hidden="true"></span><span class="sapnav-opt__txt"><b>Columnas</b><span>Sección › módulo › acciones en columnas lado a lado, con el resumen a la derecha.</span></span></span>
                        </label>
                    </div>
                </div>

                <div class="sapnav-q">
                    <div><div class="sapnav-q__t" id="sapnav-lbl-pos">3. Posición del buscador</div><div class="sapnav-q__d">Dónde va el grupo buscador + Directorios dentro del header.</div></div>
                    <div class="sapnav-opts sapnav-opts--3" role="radiogroup" aria-labelledby="sapnav-lbl-pos">
                        @foreach ([
                            'inicio' => ['Inicio', 'Justo a la derecha del logo. Valor por defecto.', 'flex-start'],
                            'centro' => ['Centro', 'Al centro del header.', 'center'],
                            'final' => ['Final', 'A la derecha, junto a la campana.', 'flex-end'],
                        ] as $val => [$name, $desc, $just])
                            <label class="sapnav-opt">
                                <input type="radio" name="position" value="{{ $val }}" @checked($prefs['position'] === $val)>
                                <span class="sapnav-opt__bar" aria-hidden="true">
                                    <i style="width:22px;background:#f97316"></i>
                                    <span style="flex:1;display:flex;justify-content:{{ $just }}"><i style="width:44px;height:10px;background:#3b4048;border-radius:3px"></i></span>
                                    <i style="width:10px;background:#6b7280"></i>
                                </span>
                                <span class="sapnav-opt__row"><span class="sapnav-opt__ring" aria-hidden="true"></span><span class="sapnav-opt__txt"><b>{{ $name }}</b><span>{{ $desc }}</span></span></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="sapnav-card__foot">
                <span>Por defecto: Árbol + Carpetas, buscador al inicio.</span>
                <button type="button" class="sapnav-pbtn2" data-pref-reset>Restablecer</button>
                <button type="button" class="sapnav-pbtn1" data-pref-save @disabled(! $saveUrl)>Guardar preferencias</button>
            </div>
        </section>

        <section class="sapnav-card sapnav-card--prev" aria-labelledby="sapnav-card-prev">
            <div class="sapnav-card__head">
                <h2 id="sapnav-card-prev">Vista previa</h2>
                <span class="sapnav-pill" data-prev-label></span>
            </div>
            <div class="sapnav-prev">
                <div class="sapnav-prev__bar" aria-hidden="true">
                    <i style="width:52px;height:10px;background:#f97316"></i>
                    <span style="flex:1;display:flex" data-prev-bar><i style="width:120px;height:14px;background:#2a2f36"></i></span>
                    <i style="width:12px;height:12px;background:#6b7280;border-radius:50%"></i>
                </div>
                <div class="sapnav-prev__wrap" data-prev-body aria-hidden="true"></div>
                <p class="sapnav-prev__help" data-prev-help></p>
            </div>
        </section>
    </div>
</div>
<div class="sapnav-pref__status" role="status" aria-live="polite">
    <span data-pref-status>{{ $saveUrl ? 'Sin cambios' : 'Guardar aún no está disponible en este entorno.' }}</span>
    <span class="right">{{ $who }} · Mi perfil › Preferencias de navegación</span>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var root = document.querySelector('[data-sapnav-pref]'); if (!root) return;
    var saved = @json($prefs);
    var cur = Object.assign({}, saved);
    var DEF = { iconStyle: 'carpetas', navMode: 'arbol', position: 'inicio' };
    var JUST = { inicio: 'flex-start', centro: 'center', final: 'flex-end' };
    var statusEl = document.querySelector('[data-pref-status]');
    var G = 'M3 3h7v7H3ZM14 3h7v7h-7ZM14 14h7v7h-7ZM3 14h7v7H3Z';
    var F = 'M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z';
    var FO = 'm6 14 1.5-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.54 6a2 2 0 0 1-1.95 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H18a2 2 0 0 1 2 2v2';
    var CART = 'M8 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM19 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12';
    var TREND = 'M22 7l-8.5 8.5-5-5L2 17M16 7h6v6';
    var BOX = 'M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z';
    var EYE = 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z';
    var PLUS = 'M5 12h14M12 5v14', PEN = 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4';
    var CR = 'm9 18 6-6-6-6', CD = 'm6 9 6 6 6-6';
    function sv(d, c) { return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="' + (c || 'currentColor') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>'; }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function render() {
        var fold = cur.iconStyle === 'carpetas', tree = cur.navMode === 'arbol';
        root.querySelectorAll('[data-pref="iconStyle"]').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-val') === cur.iconStyle ? 'true' : 'false'); });
        root.querySelectorAll('input[name="navMode"]').forEach(function (i) { i.checked = i.value === cur.navMode; });
        root.querySelectorAll('input[name="position"]').forEach(function (i) { i.checked = i.value === cur.position; });
        root.querySelector('[data-help="icons"]').textContent = fold
            ? 'Secciones y módulos con carpeta (abierta cuando está expandida o elegida); las acciones siempre llevan su ícono propio (ver, crear, editar…).'
            : 'Cada sección con su ícono (carrito, tendencia, llave…) y cada acción con el suyo (ver, crear, editar…).';
        var label = (tree ? 'Árbol' : 'Columnas') + ' + ' + (fold ? 'Carpetas' : 'Íconos') + ' · buscador ' + { inicio: 'al inicio', centro: 'al centro', final: 'al final' }[cur.position];
        root.querySelector('[data-prev-label]').textContent = label;
        root.querySelector('[data-prev-bar]').style.justifyContent = JUST[cur.position];
        var body = root.querySelector('[data-prev-body]');
        body.style.alignItems = tree ? JUST[cur.position] : 'stretch';
        body.style.padding = tree ? '0 60px' : '0';
        var ic = function (d, open) { return fold ? sv(open ? FO : F, '#a16207') : sv(d); };
        if (tree) {
            var rows = [
                { n: 'Ecommerce', l: 0, i: CART, open: true, kids: true, fw: 700, h: 28 },
                { n: 'Productos', l: 1, i: BOX, open: true, kids: true, sel: true, fw: 700, h: 26 },
                { n: 'Vista general', l: 2, i: EYE, act: true, h: 26 },
                { n: 'Crear', l: 2, i: PLUS, act: true, h: 26 },
                { n: 'Editar', l: 2, i: PEN, act: true, h: 26 },
                { n: 'Categorías', l: 1, i: BOX, kids: true, fw: 500, h: 26 },
                { n: 'Marcas', l: 1, i: BOX, kids: true, fw: 500, h: 26 },
                { n: 'Ventas', l: 0, i: TREND, kids: true, fw: 700, h: 28 }
            ];
            body.innerHTML = '<div class="sapnav-prev__tree">' + rows.map(function (r) {
                return '<div class="sapnav-prev__row' + (r.sel ? ' is-sel' : '') + '" style="height:' + r.h + 'px;padding-left:' + (6 + r.l * 14) + 'px;font-weight:' + (r.fw || 400) + '">' +
                    (r.kids ? sv(r.open ? CD : CR, '#6b7280') : '<span style="width:14px"></span>') + (r.act ? sv(r.i) : ic(r.i, r.open)) + '<span>' + esc(r.n) + '</span></div>';
            }).join('') + '</div>';
        } else {
            var cols = [
                { t: 'SECCIÓN', rows: [['Ecommerce', CART, 1], ['Ventas', TREND], ['Almacén', BOX]] },
                { t: 'MÓDULO', rows: [['Productos', BOX, 1], ['Categorías', BOX], ['Marcas', BOX]] },
                { t: 'ACCIONES', rows: [['Vista general', EYE, 0, 1], ['Crear', PLUS, 0, 1], ['Editar', PEN, 0, 1]] }
            ];
            body.innerHTML = '<div class="sapnav-prev__cols">' + cols.map(function (c) {
                return '<div class="sapnav-prev__col"><b>' + c.t + '</b>' + c.rows.map(function (r) {
                    return '<div class="sapnav-prev__row' + (r[2] ? ' is-sel' : '') + '">' + (r[3] ? sv(r[1]) : ic(r[1], r[2])) + '<span>' + esc(r[0]) + '</span></div>';
                }).join('') + '</div>';
            }).join('') + '</div>';
        }
        root.querySelector('[data-prev-help]').textContent = tree
            ? 'Clic en Ecommerce despliega sus módulos; clic en el chevron de Productos despliega sus acciones. Al escribir en el buscador, el árbol se filtra.'
            : 'Clic en una sección muestra sus módulos en la siguiente columna; clic en un módulo, sus acciones y su resumen.';
        var dirty = cur.iconStyle !== saved.iconStyle || cur.navMode !== saved.navMode || cur.position !== saved.position;
        if (root.getAttribute('data-save-url')) setStatus(dirty ? 'Cambios sin guardar' : 'Sin cambios', '');
    }
    function setStatus(t, tone) { statusEl.textContent = t; statusEl.className = tone || ''; }

    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pref]');
        if (b) { cur[b.getAttribute('data-pref')] = b.getAttribute('data-val'); render(); return; }
        if (e.target.closest('[data-pref-reset]')) { cur = Object.assign({}, DEF); render(); return; }
        var s = e.target.closest('[data-pref-save]');
        if (s && !s.disabled) {
            s.disabled = true; setStatus('Guardando…', '');
            fetch(root.getAttribute('data-save-url'), {
                method: 'PUT', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || '' },
                body: JSON.stringify(cur)
            }).then(function (r) { return r.ok ? r.json() : Promise.reject(r); }).then(function (d) {
                saved = Object.assign({}, cur, (d && d.prefs) || {}); cur = Object.assign({}, saved);
                if (window.SAP_NAV && window.SAP_NAV.setPrefs) window.SAP_NAV.setPrefs(saved);
                render();
                var lbl = (saved.navMode === 'columnas' ? 'Columnas' : 'Árbol') + ' + ' + (saved.iconStyle === 'carpetas' ? 'Carpetas' : 'Íconos');
                setStatus('Preferencias guardadas: tu navegación quedó en ' + lbl + '. Solo cambia para ti.', 'ok');
                if (window.eqToast) window.eqToast({ type: 'ok', title: 'Preferencias guardadas', body: 'Tu navegación quedó en ' + lbl + '. Solo cambia para ti.', seconds: 5 });
            }).catch(function () { setStatus('No se guardaron las preferencias. Inténtalo de nuevo.', 'bad'); })
              .then(function () { s.disabled = false; });
        }
    });
    root.addEventListener('change', function (e) {
        if (e.target.name === 'navMode' || e.target.name === 'position') { cur[e.target.name] = e.target.value; render(); }
    });
    render();
})();
</script>
@endpush
