/*
 * «Pedir reseña» (diseño 3-pedir) — diálogo dentro del pedido (Ecommerce › Órdenes y Ventas › Requisiciones).
 * Botón: [data-rv-request="<url de prepare>"]. Pide al servidor los productos, contactos, plantillas y el enlace único
 * /r/{token} (vence en 90 días); «Enviar por WhatsApp» abre wa.me con el texto en otra pestaña, «Enviar por correo»
 * abre el correo (mailto:) y «Copiar enlace» lo copia. Cada envío se registra (RequestController@store).
 */
(function () {
    'use strict';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function getJson(url) { return fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); }); }
    function postJson(url, body) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); });
    }
    function copy(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(text).catch(function () { return fallback(); });
        return Promise.resolve(fallback());
        function fallback() { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (e) {} t.remove(); }
    }
    var ICON = {
        link: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
        mail: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
        wa: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/></svg>'
    };

    function open(url) {
        getJson(url).then(function (res) {
            if (!res.ok) { alert((res.data && res.data.message) || 'No se pudo abrir «Pedir reseña».'); return; }
            render(res.data);
        });
    }

    function render(D) {
        var back = document.createElement('div');
        back.className = 'rvq-back';
        var rows = D.items.map(function (it, i) {
            return '<tr><td style="width:34px"><input type="checkbox" name="p" value="' + it.product_id + '" id="rvq-p' + i + '"' + (it.checked ? ' checked' : '') + '></td>' +
                '<td><label for="rvq-p' + i + '">' + esc(it.name) + '</label>' + (it.review ? ' <span class="rvq-done">· ya calificado (' + esc(it.review) + ')</span>' : '') + (!it.delivered ? ' <span class="rvq-done" style="color:#a16207">· sin entrega</span>' : '') + '</td>' +
                '<td class="rvq-mono">' + esc(it.sku) + '</td><td>' + esc(it.qty) + '</td></tr>';
        }).join('');
        var contacts = D.contacts.length ? D.contacts.map(function (c) { return '<option value="' + c.key + '">' + esc(c.label) + '</option>'; }).join('') : '<option value="">Sin contacto en el pedido</option>';
        var tpls = D.templates.map(function (t) { return '<option value="' + t.key + '"' + (t.key === D.template ? ' selected' : '') + '>' + esc(t.label) + '</option>'; }).join('');
        var tplText = function (k) { var t = D.templates.filter(function (x) { return x.key === k; })[0]; return t ? t.text : ''; };
        var warn = D.order.cancelled ? 'El pedido está cancelado.' : (!D.order.delivered ? 'El pedido aún no se marca como entregado: el cliente puede calificar, pero lo usual es pedirla después de la entrega.' : '');
        back.innerHTML = '<div class="rvq" role="dialog" aria-modal="true" aria-labelledby="rvq-t">' +
            '<div class="rvq__h"><h2 class="rvq__t" id="rvq-t">Pedir reseña · Pedido ' + esc(D.order.number) + '</h2>' +
            '<p class="rvq__s">Se genera un enlace único de este pedido. El cliente califica sin iniciar sesión; vence el ' + esc(D.expires) + '.</p></div>' +
            '<div class="rvq__b">' + (warn ? '<div class="rvq__warn">' + esc(warn) + '</div>' : '') +
            '<div><span class="rvq__lbl">Productos a calificar</span><table><thead><tr><th></th><th>Producto</th><th>SKU</th><th>Cant.</th></tr></thead><tbody>' + rows + '</tbody></table></div>' +
            '<div class="rvq__row"><div><label class="rvq__lbl" for="rvq-c">Contacto</label><select id="rvq-c" data-f4 data-f4-title="Seleccionar contacto">' + contacts + '</select></div>' +
            '<div><label class="rvq__lbl" for="rvq-tp">Plantilla del mensaje</label><select id="rvq-tp" data-f4 data-f4-title="Seleccionar plantilla">' + tpls + '</select></div></div>' +
            '<div><label class="rvq__lbl" for="rvq-m">Mensaje</label><textarea id="rvq-m" maxlength="1000"></textarea></div>' +
            '<div class="rvq__link">' + ICON.link + '<span data-url>' + esc(D.url) + '</span><button type="button" class="rvq-btn" data-act="copiar">Copiar enlace</button></div>' +
            (D.history.length ? '<div><span class="rvq__lbl">Ya se pidió</span><ul class="rvq__hist">' + D.history.map(function (h) { return '<li>' + esc(h) + '</li>'; }).join('') + '</ul></div>' : '') +
            '<span class="rvq__err" role="alert" hidden></span></div>' +
            '<div class="rvq__f"><span class="rvq__note">Queda en el historial del pedido.</span>' +
            '<button type="button" class="rvq-btn" data-act="cancel">Cancelar</button>' +
            '<button type="button" class="rvq-btn" data-act="correo">' + ICON.mail + ' Enviar por correo</button>' +
            '<button type="button" class="rvq-btn rvq-btn--pri" data-act="whatsapp">' + ICON.wa + ' Enviar por WhatsApp</button></div></div>';
        document.body.appendChild(back);
        var msg = back.querySelector('#rvq-m');
        var tp = back.querySelector('#rvq-tp');
        var err = back.querySelector('.rvq__err');
        msg.value = D.message || tplText(tp.value);
        tp.addEventListener('change', function () { msg.value = tplText(tp.value); });
        function close() { back.remove(); document.removeEventListener('keydown', onKey); }
        function onKey(e) { if (e.key === 'Escape') close(); }
        document.addEventListener('keydown', onKey);
        back.addEventListener('click', function (e) {
            if (e.target === back) { close(); return; }
            var b = e.target.closest('[data-act]');
            if (!b) return;
            var act = b.getAttribute('data-act');
            if (act === 'cancel') { close(); return; }
            var ids = Array.prototype.map.call(back.querySelectorAll('input[name=p]:checked'), function (x) { return +x.value; });
            var c = D.contacts[+back.querySelector('#rvq-c').value] || {};
            err.hidden = true;
            if (!ids.length) { err.textContent = 'Elige al menos un producto a calificar.'; err.hidden = false; return; }
            // WhatsApp / correo: la pestaña se abre en el mismo clic (si no, el navegador la bloquea) y luego toma la URL.
            var win = act === 'whatsapp' ? window.open('about:blank', '_blank') : null;
            b.disabled = true;
            postJson(D.store, { token: D.token, product_ids: ids, contact_name: c.name || null, contact_email: c.email || null, contact_phone: c.phone || null, template: tp.value, message: msg.value, channel: act })
                .then(function (r) {
                    b.disabled = false;
                    var d = r.data || {};
                    if (!r.ok) {
                        if (win) win.close();
                        var e2 = d.errors; err.textContent = e2 ? e2[Object.keys(e2)[0]][0] : (d.message || 'No se pudo registrar.'); err.hidden = false; return;
                    }
                    if (act === 'whatsapp') { if (win) { try { win.opener = null; } catch (x) {} win.location.href = d.wa_url; } else window.open(d.wa_url, '_blank', 'noopener'); }
                    if (act === 'correo') window.location.href = d.mailto;
                    if (act === 'copiar') copy(d.url);
                    var note = back.querySelector('.rvq__note');
                    note.textContent = d.message || 'Listo.';
                    note.style.color = '#15803d';
                    if (window.SAP && SAP.status) SAP.status(d.message || 'Listo', 'ok');
                });
        });
        var first = back.querySelector('input[name=p]'); if (first) first.focus();
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-rv-request]');
        if (!b) return;
        e.preventDefault();
        open(b.getAttribute('data-rv-request'));
    });
    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== 'rv-request') return;
        var b = document.querySelector('[data-rv-request]');
        if (b) { e.preventDefault(); open(b.getAttribute('data-rv-request')); }
    });
})();
