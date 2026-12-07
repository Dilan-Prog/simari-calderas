{{-- Estilos y JS (delegado, una sola vez por página) de x-erp.tag-picker y x-erp.tag-chips. --}}
@once
@push('styles')
<style>
    .tp { position: relative; display: flex; flex-direction: column; gap: 8px; }
    .tp-chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .tp-chip { --tc: #64748b; display: inline-flex; align-items: center; gap: 6px; max-width: 100%; min-height: 28px; padding: 0 4px 0 8px; border-radius: 999px; font-size: 12.5px; font-weight: 600; line-height: 1.2; color: #1f2937; background: #f3f4f6; background: color-mix(in srgb, var(--tc) 13%, #fff); border: 1px solid #e5e7eb; border-color: color-mix(in srgb, var(--tc) 35%, #fff); }
    .tp.is-readonly .tp-chip { padding-right: 10px; }
    .tp-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 200px; }
    .tp-dot { flex: 0 0 auto; width: 10px; height: 10px; padding: 0; border: 0; border-radius: 50%; background: var(--tc); cursor: pointer; box-shadow: 0 0 0 2px rgba(255,255,255,.8); }
    i.tp-dot { cursor: default; }
    button.tp-dot { width: 12px; height: 12px; margin: 0 -1px; }
    .tp-x { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 50%; background: transparent; color: #6b7280; font-size: 16px; line-height: 1; cursor: pointer; }
    .tp-x:hover, .tp-x:focus-visible { background: rgba(0,0,0,.08); color: #111827; }
    .tp-empty { font-size: 12.5px; color: #9ca3af; }
    .tp-add { position: relative; }
    .tp-input { width: 100%; box-sizing: border-box; height: 36px; padding: 0 10px; border: 1px dashed #cbd5e1; border-radius: 8px; background: transparent; font-size: 13.5px; color: inherit; outline: none; }
    .tp-input:focus { border-style: solid; border-color: var(--erp-accent, #ea580c); background: #fff; }
    .tp.is-busy .tp-input { opacity: .6; }
    .tp-menu { position: absolute; z-index: 60; left: 0; right: 0; top: calc(100% + 4px); max-height: 260px; overflow-y: auto; padding: 4px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; box-shadow: 0 10px 30px rgba(15,23,42,.14); }
    .tp-opt { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 36px; padding: 6px 10px; border: 0; border-radius: 7px; background: transparent; font-size: 13.5px; text-align: left; color: #111827; cursor: pointer; }
    .tp-opt.is-active, .tp-opt:hover { background: #f3f4f6; }
    .tp-opt .tp-dot { width: 10px; height: 10px; box-shadow: none; }
    .tp-opt-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .tp-opt-count { flex: 0 0 auto; font-size: 11.5px; color: #9ca3af; }
    .tp-opt--new { font-weight: 600; color: var(--erp-accent-dark, #c2410c); }
    .tp-opt-msg { padding: 8px 10px; font-size: 12.5px; color: #9ca3af; }
    .tp-pal { position: absolute; z-index: 70; display: grid; grid-template-columns: repeat(5, 26px); gap: 6px; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; box-shadow: 0 10px 30px rgba(15,23,42,.16); }
    .tp-pal button { width: 26px; height: 26px; padding: 0; border: 2px solid #fff; border-radius: 50%; cursor: pointer; box-shadow: 0 0 0 1px #e5e7eb; }
    .tp-pal button.is-on { box-shadow: 0 0 0 2px #111827; }
    /* Chips compactos para listas */
    .tpc { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 4px; min-width: 0; max-width: 100%; }
    .tpc[hidden] { display: none; }
    .tpc-chip { display: inline-flex; align-items: center; gap: 4px; max-width: 120px; height: 18px; padding: 0 6px; border-radius: 999px; background: #f3f4f6; font-size: 11px; font-weight: 600; line-height: 18px; color: #374151; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .tpc-dot { flex: 0 0 auto; width: 7px; height: 7px; border-radius: 50%; }
    .tpc-more { font-size: 11px; font-weight: 700; color: #6b7280; }
    @media (max-width: 640px) {
        .tp-input { height: 42px; font-size: 16px; } /* 16px: iOS no hace zoom al enfocar */
        .tp-chip { min-height: 32px; font-size: 13.5px; }
        .tp-x { width: 28px; height: 28px; }
        .tp-opt { min-height: 44px; font-size: 15px; }
        .tp-pal { grid-template-columns: repeat(5, 34px); }
        .tp-pal button { width: 34px; height: 34px; }
    }
</style>
@endpush
@push('scripts')
<script>
(function () {
    if (window.ErpTagPicker) return;
    var PALETTE = @json(\App\Support\ContactTags::PALETTE);
    var catalog = null, catalogAt = 0, catalogUrl = null;

    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim(); }
    function toast(ok, title) {
        if (typeof window.eqToast === 'function' && document.getElementById('eqToasts')) window.eqToast({ type: ok ? 'ok' : 'err', title: title, seconds: ok ? 3 : 6 });
        else if (typeof window.showCenterToast === 'function') window.showCenterToast(title, ok ? 'success' : 'error');
    }
    function rootOf(el) { return el && el.closest ? el.closest('[data-tp]') : null; }
    function tagsOf(root) { try { return JSON.parse(root.dataset.tpTags || '[]'); } catch (e) { return []; } }
    function editable(root) { return root.dataset.tpEditable === '1'; }

    function request(method, url, body) {
        return fetch(url, {
            method: method, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    var msg = data && (data.message || (data.errors && Object.values(data.errors)[0][0]));
                    throw new Error(res.status === 403 ? 'No tienes permiso para editar etiquetas.' : (msg || 'No se pudo guardar la etiqueta.'));
                }
                return data;
            });
        });
    }

    function loadCatalog(root, force) {
        var url = root.dataset.tpSearch;
        if (!force && catalog && catalogUrl === url && Date.now() - catalogAt < 30000) return Promise.resolve(catalog);
        return request('GET', url).then(function (d) { catalog = d.tags || []; catalogAt = Date.now(); catalogUrl = url; return catalog; });
    }

    function chipHtml(t, canEdit) {
        return '<span class="tp-chip" data-tag-id="' + t.id + '" style="--tc: ' + esc(t.color) + '">' +
            (canEdit ? '<button type="button" class="tp-dot" data-tp-dot data-tag-id="' + t.id + '" title="Cambiar color" aria-label="Cambiar color de ' + esc(t.name) + '"></button>' : '<i class="tp-dot" aria-hidden="true"></i>') +
            '<span class="tp-name">' + esc(t.name) + '</span>' +
            (canEdit ? '<button type="button" class="tp-x" data-tp-x="' + t.id + '" aria-label="Quitar etiqueta ' + esc(t.name) + '">&times;</button>' : '') +
            '</span>';
    }

    function paint(root, tags) {
        root.dataset.tpTags = JSON.stringify(tags);
        var box = root.querySelector('[data-tp-chips]');
        if (box) box.innerHTML = tags.map(function (t) { return chipHtml(t, editable(root)); }).join('') +
            '<span class="tp-empty"' + (tags.length ? ' hidden' : '') + '>Sin etiquetas</span>';
    }

    function render(root, tags) {
        paint(root, tags);
        var key = root.dataset.tpKey;
        if (key) {
            // Otros selectores del mismo contacto (ficha + modal de edición) y chips de las listas.
            document.querySelectorAll('[data-tp]').forEach(function (r) { if (r !== root && r.dataset.tpKey === key) paint(r, tags); });
            document.querySelectorAll('[data-tag-chips="' + key + '"]').forEach(function (el) { renderCompact(el, tags); });
        }
        root.dispatchEvent(new CustomEvent('tags:changed', { bubbles: true, detail: { key: key || null, tags: tags } }));
    }

    function renderCompact(el, tags) {
        var max = parseInt(el.dataset.tagMax || '3', 10);
        var shown = tags.slice(0, max), rest = tags.slice(max);
        el.innerHTML = shown.map(function (t) {
            return '<span class="tpc-chip" data-tag-id="' + t.id + '" title="' + esc(t.name) + '"><i class="tpc-dot" style="background:' + esc(t.color) + '"></i>' + esc(t.name) + '</span>';
        }).join('') + (rest.length ? ' <span class="tpc-more" title="' + esc(rest.map(function (t) { return t.name; }).join(', ')) + '">+' + rest.length + '</span>' : '');
        el.hidden = !tags.length;
        // Tabla de clientes: el filtro por etiqueta lee data-tags de la fila.
        var row = el.closest('[data-tags]');
        if (row) row.dataset.tags = ',' + tags.map(function (t) { return t.id; }).join(',') + ',';
    }

    function closeMenu(root) {
        var menu = root && root.querySelector('[data-tp-menu]');
        var input = root && root.querySelector('[data-tp-input]');
        if (menu) { menu.hidden = true; menu.innerHTML = ''; }
        if (input) input.setAttribute('aria-expanded', 'false');
    }

    // La lista se dibuja ENCIMA de todo (position: fixed respecto a la pantalla):
    // dentro de la ficha del lead quedaba recortada / debajo de la tarjeta siguiente.
    // Si abajo no cabe, se abre hacia arriba.
    function placeMenu(input, menu) {
        var r = input.getBoundingClientRect();
        var vh = window.innerHeight || document.documentElement.clientHeight;
        var want = Math.min(260, menu.scrollHeight || 260);
        menu.style.position = 'fixed';
        menu.style.left = r.left + 'px';
        menu.style.right = 'auto';
        menu.style.width = Math.max(r.width, 200) + 'px';
        menu.style.zIndex = '2000';
        if (vh - r.bottom < want + 12 && r.top > vh - r.bottom) {
            menu.style.top = 'auto';
            menu.style.bottom = (vh - r.top + 4) + 'px';
            menu.style.maxHeight = Math.min(260, r.top - 12) + 'px';
        } else {
            menu.style.bottom = 'auto';
            menu.style.top = (r.bottom + 4) + 'px';
            menu.style.maxHeight = Math.min(260, vh - r.bottom - 12) + 'px';
        }
    }
    function repositionOpenMenus() {
        document.querySelectorAll('[data-tp-menu]:not([hidden])').forEach(function (menu) {
            var root = menu.closest('.tp');
            var input = root && root.querySelector('[data-tp-input]');
            if (input) placeMenu(input, menu);
        });
    }
    window.addEventListener('scroll', repositionOpenMenus, true);
    window.addEventListener('resize', repositionOpenMenus);

    function openMenu(root) {
        var input = root.querySelector('[data-tp-input]');
        var menu = root.querySelector('[data-tp-menu]');
        if (!input || !menu || !root.dataset.tpUrl) return;
        var q = input.value, nq = norm(q);
        var have = {}; tagsOf(root).forEach(function (t) { have[t.id] = true; });
        var draw = function (all) {
            if (document.activeElement !== input && !menu.contains(document.activeElement)) return;
            var exact = all.filter(function (t) { return norm(t.name) === nq; })[0];
            var items = all.filter(function (t) { return !have[t.id] && (!nq || norm(t.name).indexOf(nq) !== -1); });
            items.sort(function (a, b) {
                var ap = norm(a.name).indexOf(nq) === 0 ? 0 : 1, bp = norm(b.name).indexOf(nq) === 0 ? 0 : 1;
                return ap - bp || (b.count - a.count) || a.name.localeCompare(b.name);
            });
            items = items.slice(0, 8);
            var html = items.map(function (t, i) {
                return '<button type="button" class="tp-opt' + (i === 0 ? ' is-active' : '') + '" role="option" data-tp-opt="' + t.id + '">' +
                    '<i class="tp-dot" style="background:' + esc(t.color) + '"></i><span class="tp-opt-name">' + esc(t.name) + '</span>' +
                    '<span class="tp-opt-count" title="Leads y clientes con esta etiqueta">' + t.count + '</span></button>';
            }).join('');
            if (nq && !exact) {
                html += '<button type="button" class="tp-opt tp-opt--new' + (items.length ? '' : ' is-active') + '" role="option" data-tp-new="' + esc(q.trim().replace(/\s+/g, ' ').slice(0, 40)) + '">＋ Crear «' + esc(q.trim().slice(0, 40)) + '»</button>';
            } else if (nq && exact && have[exact.id] && !items.length) {
                html += '<div class="tp-opt-msg">Ya tiene la etiqueta «' + esc(exact.name) + '».</div>';
            } else if (!items.length) {
                html += '<div class="tp-opt-msg">' + (all.length ? 'Escribe para crear una etiqueta nueva.' : 'Aún no hay etiquetas: escribe para crear la primera.') + '</div>';
            }
            menu.innerHTML = html;
            menu.hidden = false;
            placeMenu(input, menu);
            input.setAttribute('aria-expanded', 'true');
        };
        loadCatalog(root).then(draw).catch(function () { draw([]); });
    }

    function attach(root, body) {
        if (root.classList.contains('is-busy')) return;
        var input = root.querySelector('[data-tp-input]');
        root.classList.add('is-busy');
        request('POST', root.dataset.tpUrl, body).then(function (d) {
            render(root, d.tags || []);
            if (input) input.value = '';
            closeMenu(root);
            catalog = null; // conteos y etiquetas nuevas
            toast(true, d.message || 'Etiqueta agregada.');
        }).catch(function (e) { toast(false, e.message); })
          .finally(function () { root.classList.remove('is-busy'); if (input) input.focus(); });
    }

    function detach(root, id) {
        var url = root.dataset.tpUrl.replace(/\/$/, '') + '/' + encodeURIComponent(id);
        var prev = tagsOf(root);
        render(root, prev.filter(function (t) { return String(t.id) !== String(id); }));
        request('DELETE', url).then(function (d) {
            render(root, d.tags || []);
            catalog = null;
            toast(true, d.message || 'Etiqueta quitada.');
        }).catch(function (e) { render(root, prev); toast(false, e.message); });
    }

    function choose(root, opt) {
        if (opt.dataset.tpOpt) attach(root, { tag_id: parseInt(opt.dataset.tpOpt, 10) });
        else if (opt.dataset.tpNew) attach(root, { name: opt.dataset.tpNew });
    }

    // ── Paleta de color ──
    var palette = null;
    function closePalette() { if (palette) { palette.remove(); palette = null; } }
    function openPalette(root, dot) {
        closePalette();
        var id = dot.dataset.tagId;
        var current = (tagsOf(root).filter(function (t) { return String(t.id) === String(id); })[0] || {}).color;
        palette = document.createElement('div');
        palette.className = 'tp-pal';
        palette.setAttribute('role', 'dialog');
        palette.setAttribute('aria-label', 'Color de la etiqueta');
        palette.innerHTML = PALETTE.map(function (c) {
            return '<button type="button" data-tp-color-pick="' + c + '" style="background:' + c + '" class="' + (c === current ? 'is-on' : '') + '" aria-label="Color ' + c + '"></button>';
        }).join('');
        palette.dataset.tagId = id;
        root.appendChild(palette);
        var r = root.getBoundingClientRect(), d = dot.getBoundingClientRect();
        var left = Math.max(0, Math.min(d.left - r.left - 8, r.width - palette.offsetWidth));
        palette.style.left = left + 'px';
        palette.style.top = (d.bottom - r.top + 6) + 'px';
        palette._root = root;
    }
    function pickColor(btn) {
        var root = palette && palette._root, id = palette && palette.dataset.tagId, color = btn.dataset.tpColorPick;
        closePalette();
        if (!root || !id) return;
        var url = root.dataset.tpColor.replace(/\/0\/color$/, '/' + encodeURIComponent(id) + '/color');
        request('PATCH', url, { color: color }).then(function (d) {
            var c = (d.tag && d.tag.color) || color;
            document.querySelectorAll('[data-tp]').forEach(function (r) {
                var tags = tagsOf(r), hit = false;
                tags.forEach(function (t) { if (String(t.id) === String(id)) { t.color = c; hit = true; } });
                if (hit) r.dataset.tpTags = JSON.stringify(tags);
            });
            document.querySelectorAll('.tp-chip[data-tag-id="' + id + '"]').forEach(function (el) { el.style.setProperty('--tc', c); });
            document.querySelectorAll('.tpc-chip[data-tag-id="' + id + '"] .tpc-dot').forEach(function (el) { el.style.background = c; });
            catalog = null;
            toast(true, 'Color actualizado.');
        }).catch(function (e) { toast(false, e.message); });
    }

    // ── Modo plantilla (modal de edición): el contacto se conoce al abrir el modal ──
    function loadFor(root, id) {
        root.dataset.tpUrl = root.dataset.tpTemplate.replace('__ID__', encodeURIComponent(id));
        root.dataset.tpKey = (root.dataset.tpKeyPrefix || 'customer') + ':' + id;
        var box = root.querySelector('[data-tp-chips]');
        root.dataset.tpTags = '[]';
        if (box) box.innerHTML = '<span class="tp-empty">Cargando…</span>';
        request('GET', root.dataset.tpUrl).then(function (d) {
            // Evita sobreescribir si mientras tanto se abrió otro contacto.
            if (root.dataset.tpUrl.indexOf('/' + encodeURIComponent(id) + '/') === -1) return;
            render(root, d.tags || []);
        }).catch(function () { if (box) box.innerHTML = '<span class="tp-empty">No se pudieron cargar las etiquetas.</span>'; });
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        // Botones que abren un modal con selector en modo plantilla (data-id del botón).
        document.querySelectorAll('[data-tp-template][data-tp-bind]').forEach(function (root) {
            var trigger = t.closest && root.dataset.tpBind ? t.closest(root.dataset.tpBind) : null;
            if (trigger && trigger.dataset.id) loadFor(root, trigger.dataset.id);
        });

        if (palette && t.closest('[data-tp-color-pick]')) { e.preventDefault(); pickColor(t.closest('[data-tp-color-pick]')); return; }
        if (palette && !t.closest('.tp-pal')) closePalette();

        var root = rootOf(t);
        document.querySelectorAll('[data-tp] [data-tp-menu]:not([hidden])').forEach(function (m) { if (rootOf(m) !== root) closeMenu(rootOf(m)); });
        if (!root || !editable(root)) return;

        var x = t.closest('[data-tp-x]');
        if (x) { e.preventDefault(); detach(root, x.dataset.tpX); return; }
        var dot = t.closest('[data-tp-dot]');
        if (dot) { e.preventDefault(); openPalette(root, dot); return; }
        var opt = t.closest('.tp-opt');
        if (opt) { e.preventDefault(); choose(root, opt); }
    });

    // Que el clic en una opción no quite el foco del campo antes de elegir (escritorio).
    document.addEventListener('mousedown', function (e) { if (e.target.closest && e.target.closest('.tp-menu')) e.preventDefault(); });

    document.addEventListener('focusin', function (e) {
        if (e.target.matches && e.target.matches('[data-tp-input]')) openMenu(rootOf(e.target));
    });
    // Al salir con Tab (o tocar fuera) se cierra la lista; el retraso deja terminar el toque en una opción.
    document.addEventListener('focusout', function (e) {
        var root = rootOf(e.target);
        if (!root || !e.target.matches('[data-tp-input]')) return;
        setTimeout(function () { if (!root.contains(document.activeElement)) closeMenu(root); }, 200);
    });
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('[data-tp-input]')) openMenu(rootOf(e.target));
    });
    document.addEventListener('keydown', function (e) {
        if (palette && e.key === 'Escape') { closePalette(); return; }
        if (!e.target.matches || !e.target.matches('[data-tp-input]')) return;
        var root = rootOf(e.target), menu = root.querySelector('[data-tp-menu]');
        var opts = menu && !menu.hidden ? Array.prototype.slice.call(menu.querySelectorAll('.tp-opt')) : [];
        var idx = opts.findIndex(function (o) { return o.classList.contains('is-active'); });
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!opts.length) { openMenu(root); return; }
            e.preventDefault();
            idx = (idx + (e.key === 'ArrowDown' ? 1 : -1) + opts.length) % opts.length;
            opts.forEach(function (o, i) { o.classList.toggle('is-active', i === idx); });
            opts[idx].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            e.preventDefault(); // nunca envía el formulario que lo contiene (modal de edición)
            if (idx >= 0 && opts[idx]) choose(root, opts[idx]);
            else if (e.target.value.trim()) attach(root, { name: e.target.value.trim() });
        } else if (e.key === 'Escape') {
            if (menu && !menu.hidden) { e.preventDefault(); e.stopPropagation(); closeMenu(root); }
        } else if (e.key === 'Backspace' && !e.target.value) {
            var tags = tagsOf(root);
            var xs = root.querySelectorAll('.tp-chip .tp-x');
            if (tags.length && xs.length) xs[xs.length - 1].focus();
        }
    });

    window.ErpTagPicker = { render: render, loadFor: loadFor, palette: PALETTE };
})();
</script>
@endpush
@endonce
