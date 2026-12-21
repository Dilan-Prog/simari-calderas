/*
 * Reseñas de productos — Ficha de la reseña (ProductReviewsV2\FichaController). Barra: Aprobar y publicar, Rechazar,
 * Ocultar (estos dos exigen motivo), Guardar respuesta, Ver pedido y Ver en la tienda. El texto del cliente no se manda
 * nunca: solo estado, motivo y la respuesta pública. Ruta: [data-rv-ficha][data-moderate-url].
 */
(function () {
    'use strict';
    // Se carga antes que sap-shell.js (pila de scripts de la vista): arranca en DOMContentLoaded.
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
    function init() {
    var SAP = window.SAP;
    var box = document.querySelector('[data-rv-ficha]');
    if (!SAP || !box) return;
    var URL_ = box.getAttribute('data-moderate-url');
    var STORE = box.getAttribute('data-store-url');
    var CAN = box.getAttribute('data-can-edit') === '1';
    function status(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function val(n) { var el = box.querySelector('[name="' + n + '"]'); return el ? String(el.value || '').trim() : ''; }
    function fieldErr(fid, msg) {
        var f = box.querySelector('[data-fid="' + fid + '"]');
        if (!f) { status(msg, 'bad'); return; }
        f.classList.add('is-err');
        var m = f.querySelector('.pyf-fld__msg');
        if (m) { m.textContent = msg; m.hidden = false; }
        var i = f.querySelector('select,textarea,.sap-f4s__disp');
        if (i) try { i.focus(); } catch (e) {}
        status(msg, 'bad');
    }
    function clear() {
        Array.prototype.forEach.call(box.querySelectorAll('.pyf-fld.is-err'), function (f) { f.classList.remove('is-err'); });
        Array.prototype.forEach.call(box.querySelectorAll('.pyf-fld__msg'), function (m) { m.hidden = true; m.textContent = ''; });
    }
    function send(estado) {
        if (!CAN) { status('No tienes permiso para moderar reseñas.', 'warn'); return; }
        clear();
        var body = { reply: val('reply') };
        if (estado) body.estado = estado;
        if (estado === 'rechazada' || estado === 'oculta') {
            body.motivo = val('motivo');
            if (!body.motivo) { fieldErr('motivo', 'Elige el motivo para ' + (estado === 'rechazada' ? 'rechazar' : 'ocultar') + ' la reseña.'); return; }
        }
        status('Guardando…', 'info');
        SAP.fetchJson(URL_, { method: 'POST', body: body }).then(function (r) {
            var d = r.data || {};
            if (!r.ok) {
                var e = d.errors || {};
                var k = Object.keys(e)[0];
                if (k) fieldErr(k, [].concat(e[k])[0]); else status(d.message || 'No se pudo guardar.', 'bad');
                return;
            }
            try { sessionStorage.setItem('lgx-flash', JSON.stringify({ msg: d.message || 'Listo', tone: 'ok' })); } catch (er) {}
            if (SAP.dirty) SAP.dirty.set(false);
            window.location.href = d.redirect || window.location.href;
        });
    }
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'rv-publish': e.preventDefault(); send('publicada'); break;
            case 'rv-reject': e.preventDefault(); send('rechazada'); break;
            case 'rv-hide': e.preventDefault(); send('oculta'); break;
            case 'rv-reply': e.preventDefault(); send(null); break;
            case 'rv-store': e.preventDefault(); if (STORE) window.open(STORE, '_blank', 'noopener'); break;
        }
    });
    if (location.hash === '#respuesta') { var t = box.querySelector('[name="reply"]'); if (t) setTimeout(function () { t.focus(); }, 200); }
    }
})();
