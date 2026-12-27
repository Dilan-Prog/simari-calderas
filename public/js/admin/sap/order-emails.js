/*
 * Correos de pedidos v2 — ficha: «Vista previa» (con lo que se está escribiendo, en un marco aislado), «Enviar prueba»
 * y botones para insertar los datos automáticos ({{order_number}}, {{total}}…) donde está el cursor.
 */
(function () {
    'use strict';
    var SAP = window.SAP, el = document.getElementById('lgxConfig');
    if (!SAP || !el) return;
    var C = JSON.parse(el.textContent), form = document.getElementById('lgxForm');
    function status(m, t) { SAP.status(m, t || 'info', { timeout: 9000 }); }

    function preview() {
        var fd = new FormData();
        ['subject', 'heading', 'intro', 'template'].forEach(function (n) { var i = form.querySelector('[name="' + n + '"]'); if (i) fd.append(n, i.value); });
        // Como formulario: el fetch de SAP espera JSON y aquí llega el HTML del correo.
        fetch(C.previewUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value, 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                var f = document.createElement('iframe');
                f.className = 'sto-prev'; f.title = 'Vista previa del correo'; f.setAttribute('sandbox', ''); f.srcdoc = html;
                SAP.dialog.open({ title: 'Vista previa · ' + C.label, content: f, width: 720, hint: 'Pedido de ejemplo', buttons: [{ id: 'close', label: 'Cerrar' }] });
            }).catch(function () { status('No se pudo armar la vista previa.', 'bad'); });
    }
    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'mail-preview') { e.preventDefault(); preview(); }
    });

    // ── Plantilla, textos y vista previa en vivo ──────────────────────────
    var P = window.EmailPicker, T = C.texts || {}, KEYS = ['subject', 'heading', 'intro'], view = form.querySelector('[data-oe-view]'), RO = C.mode === 'ver', ticket = 0, timer = null;
    function val(n) { return form.querySelector('[name="' + n + '"]'); }
    function fld(n) { return form.querySelector('.pyf-fld[data-fid="' + n + '"]'); }
    function lf(s) { return String(s || '').replace(/\r\n/g, '\n').trim(); }
    function live(wait) {
        if (!view) return;
        clearTimeout(timer);
        timer = setTimeout(function () {
            var mine = ++ticket, body = {};
            if (!RO) KEYS.concat('template').forEach(function (n) { body[n] = val(n).value; });
            SAP.fetchJson(C.previewUrl, RO ? {} : { method: 'POST', body: body }).then(function (r) {
                if (mine !== ticket) return;
                if (!r.ok) { status('No se pudo armar la vista previa.', 'bad'); return; }
                form.querySelector('[data-oe-subject]').textContent = r.data.subject; view.srcdoc = r.data.html;
            }, function () {});
        }, wait);
    }
    function paint() {
        var t = T[val('template').value];
        KEYS.forEach(function (k) {
            fld(k).hidden = !!t && t[k] === null; // la plantilla no tiene ese bloque
            if (t && t[k] === null) { fld(k).removeAttribute('data-req'); val(k).value = ''; } else fld(k).setAttribute('data-req', '1');
            P.tag(fld(k), !t ? '' : (lf(val(k).value) === lf(t[k]) ? 'De la plantilla' : true), function () { val(k).value = t[k]; val(k).dispatchEvent(new Event('input', { bubbles: true })); });
        });
        form.querySelector('[data-oe-footnote]').hidden = !t;
    }
    if (view && !RO && P) {
        P.link(form);
        var before = val('template').value;
        val('template').addEventListener('change', function () {
            var now = this.value, set = T[now] || (T[before] ? T.base : null); // entre diseños de la tienda los textos se quedan
            if (set) KEYS.forEach(function (k) { val(k).value = set[k] || ''; });
            before = now; paint(); live(0);
        });
        form.addEventListener('input', function (e) { if (KEYS.indexOf(e.target.name) >= 0) { paint(); live(400); } });
        paint();
    }
    live(0);

    var last = null;
    form.addEventListener('focusin', function (e) { if (/^(subject|heading|intro)$/.test(e.target.name || '')) last = e.target; });
    form.addEventListener('click', function (e) {
        var t = e.target.closest('[data-oe-token]');
        if (t) {
            var i = last || form.querySelector('[name="intro"]');
            i.focus();
            i.setRangeText(t.getAttribute('data-oe-token'), i.selectionStart, i.selectionEnd, 'end');
            i.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        var b = e.target.closest('[data-oe-test]');
        if (!b) return;
        var fld = form.querySelector('.pyf-fld[data-fid="to"]'), msg = fld.querySelector('.pyf-fld__msg');
        b.disabled = true;
        SAP.fetchJson(C.testUrl, { method: 'POST', body: { to: form.querySelector('[name="to"]').value.trim() } }).then(function (r) {
            b.disabled = false;
            var d = r.data || {}, m = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : d.message;
            fld.classList.toggle('is-err', !r.ok);
            msg.hidden = r.ok; msg.textContent = r.ok ? '' : m;
            status(m || (r.ok ? 'Prueba enviada.' : 'No se pudo enviar la prueba.'), r.ok ? 'ok' : 'bad');
        }, function () { b.disabled = false; status('No se pudo enviar la prueba: revisa tu conexión.', 'bad'); });
    });
})();
