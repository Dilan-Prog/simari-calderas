/*
 * Pedidos v2 · Ver — acciones hacia otros módulos (ES5, sin build).
 *   Crear envío · Crear recolección · MRP · Generar CxC
 * Inserta los botones en la barra de acciones SAP (antes de Historial / Actualizar), lee su estado de
 * window.SAP_ORDER_ACTIONS.state (ActionsController@state) y abre diálogos mínimos con SAP.dialog.
 * Depende de sap-shell.js (SAP.dialog, SAP.fetchJson, SAP.toast, SAP.confirm, SAP.status, SAP.navigate).
 */
(function () {
    'use strict';

    var CFG = window.SAP_ORDER_ACTIONS || {};
    if (!CFG.state) return;

    var ICONS = {
        'oa-shipment': 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        'oa-pickup': 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.29 7 12 12l8.71-5M7.5 4.27l9 5.15',
        'oa-mrp': 'M9 3h6M10 9V3M14 9V3M6.5 21h11a2 2 0 0 0 1.8-2.9L14 9h-4l-5.3 9.1A2 2 0 0 0 6.5 21ZM7 15h10',
        'oa-cxc': 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'
    };
    var LABELS = { 'oa-shipment': 'Crear envío', 'oa-pickup': 'Crear recolección', 'oa-mrp': 'MRP', 'oa-cxc': 'Generar CxC' };
    var state = null;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n, cur) {
        if (n == null || n === '') return '—';
        var v = Number(n);
        return (v < 0 ? '−' : '') + '$' + Math.abs(v).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (cur ? ' ' + cur : '');
    }
    function say(msg, tone) { if (window.SAP && SAP.status) SAP.status(msg, tone || 'info'); }
    function go(href) { if (window.SAP && SAP.navigate) SAP.navigate(href); else window.location.href = href; }
    function done(res, verb) {
        var d = res.data || {};
        say(d.message || verb, 'ok');
        if (window.SAP && SAP.toast) {
            SAP.toast(d.message || verb, { tone: 'ok', title: LABELS[verb] || 'Listo', action: d.href ? { label: 'Abrir', onClick: function () { go(d.href); } } : null });
        }
        load();
    }

    // ---------- botones en la barra ----------
    function btn(id) { return document.querySelector('[data-sap-action="' + id + '"]'); }
    function mount() {
        var bar = document.querySelector('.sap-actionbar__buttons');
        if (!bar || btn('oa-shipment')) return !!bar;
        var anchor = btn('history') || btn('refresh');
        // Separador propio antes del grupo; si el ancla tiene un separador delante, entramos antes de él.
        if (anchor && anchor.previousElementSibling && anchor.previousElementSibling.classList.contains('sap-actionbar__sep')) {
            anchor = anchor.previousElementSibling;
        }
        var frag = document.createDocumentFragment();
        var sep = document.createElement('span');
        sep.className = 'sap-actionbar__sep'; sep.setAttribute('aria-hidden', 'true');
        frag.appendChild(sep);
        ['oa-shipment', 'oa-pickup', 'oa-mrp', 'oa-cxc'].forEach(function (id) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'sap-btn oa-btn';
            b.setAttribute('data-sap-action', id);
            b.setAttribute('data-sap-enabled', 'false');
            b.setAttribute('data-sap-tip', 'Cargando…');
            b.setAttribute('aria-label', LABELS[id]);
            b.disabled = true;
            b.innerHTML = '<svg class="sap-btn__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + ICONS[id] + '"/></svg>'
                + '<span class="sap-btn__label">' + esc(LABELS[id]) + '</span>';
            frag.appendChild(b);
        });
        if (anchor && anchor.parentNode === bar) bar.insertBefore(frag, anchor); else bar.appendChild(frag);
        return true;
    }

    function setBtn(id, on, tip, label) {
        var b = btn(id);
        if (!b) return;
        b.setAttribute('data-sap-enabled', on ? 'true' : 'false');
        b.setAttribute('data-sap-tip', tip);
        b.setAttribute('title', tip);
        var l = b.querySelector('.sap-btn__label');
        if (l) l.textContent = label || LABELS[id];
        if (window.SAP && SAP.actions && SAP.actions.reset) SAP.actions.reset(id); else b.disabled = !on;
        if (window.SAP && SAP.actions && SAP.actions.setBadge) {
            var s = state, n = '';
            if (id === 'oa-shipment' && s.shipment.existing.length) n = String(s.shipment.existing.length);
            if (id === 'oa-pickup' && s.pickup.existing.length) n = String(s.pickup.existing.length);
            SAP.actions.setBadge(id, n);
        }
    }

    function render() {
        var s = state;
        var sh = s.shipment, pk = s.pickup, mr = s.mrp, rc = s.receivable;
        setBtn('oa-shipment', sh.enabled,
            sh.enabled ? ('Crear envío de la requisición' + (sh.open ? ' · ya tiene el envío abierto ' + sh.open.label : '')) : 'Crear envío: ' + sh.reason);
        setBtn('oa-pickup', pk.enabled,
            pk.enabled ? ('Programar recolección de la requisición' + (pk.open ? ' · ya está en ' + pk.open.label : '')) : 'Crear recolección: ' + pk.reason);
        if (mr.existing) {
            // Ya calculado: abrir (o recalcular desde el diálogo). Abrirlo solo pide ver el módulo.
            setBtn('oa-mrp', true, 'MRP: requerimiento ' + mr.existing.number + ' — abrir o recalcular', 'MRP ' + mr.existing.number);
        } else {
            setBtn('oa-mrp', mr.enabled, mr.enabled ? 'MRP: calcula el requerimiento de materiales de la requisición' : 'MRP: ' + mr.reason);
        }
        if (rc.existing) {
            setBtn('oa-cxc', true, 'Ya generada: abre la cuenta por cobrar ' + rc.existing.number, 'Abrir CxC');
        } else {
            setBtn('oa-cxc', rc.enabled, rc.enabled ? 'Generar la cuenta por cobrar por ' + money(rc.preview.total, rc.preview.currency) : 'Generar CxC: ' + rc.reason);
        }
    }

    function load() {
        return SAP.fetchJson(CFG.state).then(function (r) {
            if (!r.ok || !r.data) { say('No se pudo leer el estado de las acciones de la requisición', 'warn'); return; }
            state = r.data;
            render();
        });
    }

    // ---------- formularios ----------
    function field(name, label, value, opts) {
        opts = opts || {};
        var id = 'oa-f-' + name;
        var input;
        if (opts.options) {
            input = '<select data-f4-select class="sap-select" id="' + id + '" name="' + name + '"><option value="">' + esc(opts.empty || '—') + '</option>'
                + opts.options.map(function (o) {
                    return '<option value="' + esc(o.id) + '"' + (String(o.id) === String(value) ? ' selected' : '') + '>' + esc(o.name) + '</option>';
                }).join('') + '</select>';
        } else if (opts.textarea) {
            input = '<textarea class="sap-textarea" id="' + id + '" name="' + name + '" rows="2">' + esc(value) + '</textarea>';
        } else {
            input = '<input class="sap-input" id="' + id + '" name="' + name + '" type="' + (opts.type || 'text') + '"' + (opts.min != null ? ' min="' + opts.min + '"' : '')
                + ' value="' + esc(value) + '" autocomplete="off">';
        }
        return '<div class="sap-field' + (opts.wide ? ' oa-wide' : '') + '" data-oa-field="' + name + '"><label class="sap-label" for="' + id + '">' + esc(label)
            + (opts.req ? '<span class="sap-label__req">*</span>' : '') + '</label>' + input + '<div class="sap-help" hidden></div></div>';
    }
    function existingList(rows, title) {
        if (!rows || !rows.length) return '';
        return '<div class="oa-existing"><strong>' + esc(title) + '</strong><ul>' + rows.map(function (r) {
            return '<li><a href="' + esc(r.href) + '">' + esc(r.label) + '</a> · ' + esc(r.status_label) + '</li>';
        }).join('') + '</ul></div>';
    }
    function collect(box) {
        var out = {};
        Array.prototype.forEach.call(box.querySelectorAll('[name]'), function (n) { if (n.value !== '') out[n.name] = n.value; });
        return out;
    }
    function showErrors(box, data) {
        Array.prototype.forEach.call(box.querySelectorAll('.sap-field'), function (f) {
            f.classList.remove('is-invalid');
            var h = f.querySelector('.sap-help'); if (h) { h.hidden = true; h.textContent = ''; }
        });
        var err = box.querySelector('.oa-error');
        var errors = (data && data.errors) || {};
        var unplaced = [];
        Object.keys(errors).forEach(function (k) {
            var f = box.querySelector('[data-oa-field="' + k.split('.')[0] + '"]');
            if (!f) { unplaced.push(errors[k][0]); return; }
            f.classList.add('is-invalid');
            var h = f.querySelector('.sap-help'); h.hidden = false; h.textContent = errors[k][0];
        });
        var msg = unplaced.length ? unplaced.join(' ') : (Object.keys(errors).length ? '' : ((data && data.message) || 'No se pudo completar la acción.'));
        err.hidden = !msg; err.textContent = msg;
    }

    /** POST del formulario; 409 con «existing» → confirmación y reintento con force=1. */
    function submit(url, body, box, verb) {
        return SAP.fetchJson(url, { method: 'POST', body: body }).then(function (r) {
            if (r.ok) { done(r, verb); return true; }
            if (r.status === 409 && r.data && r.data.existing && !body.force) {
                return SAP.confirm({ title: '¿Registrar otro?', message: r.data.message, confirmLabel: 'Sí, registrar otro' }).then(function (yes) {
                    if (!yes) return false;
                    body.force = 1;
                    return submit(url, body, box, verb);
                });
            }
            showErrors(box, r.data);
            say((r.data && r.data.message) || 'No se pudo completar la acción', 'bad');
            return false;
        }, function () { showErrors(box, { message: 'Error de red. Intenta de nuevo.' }); return false; });
    }

    function openShipment() {
        var s = state.shipment, p = s.prefill;
        var box = document.createElement('div');
        box.className = 'oa-form';
        box.innerHTML = existingList(s.existing, 'Envíos de la requisición')
            + '<div class="oa-grid">'
            + field('carrier_id', 'Paquetería', '', { options: s.carriers, empty: 'Sin paquetería / propio' })
            + field('guia', 'Guía', '', { req: true })
            + field('fecha_envio', 'Fecha de envío', p.fecha_envio, { type: 'date', req: true })
            + field('bultos', 'Bultos', p.bultos, { type: 'number', min: 1, req: true })
            + field('recipient_name', 'Destinatario', p.recipient_name, { req: true })
            + field('recipient_phone', 'Teléfono', p.recipient_phone)
            + field('delivery_address', 'Dirección de entrega', p.delivery_address, { textarea: true, wide: true, req: true })
            + '</div><div class="oa-error" role="alert" hidden></div>'
            + '<p class="oa-more"><a href="' + esc(s.moduleUrl) + '">Abrir el formulario completo de Envíos</a></p>';
        var body = function () {
            var b = collect(box);
            if (p.recipient_company) b.recipient_company = p.recipient_company;
            if (p.recipient_email) b.recipient_email = p.recipient_email;
            return b;
        };
        SAP.dialog.open({ closeOnBackdrop: false,
            title: 'Crear envío', hint: state.order.number, content: box, width: 620, className: 'oa-dialog',
            buttons: [
                { label: 'Cancelar', onClick: function () { return true; } },
                { id: 'ok', label: 'Crear envío', primary: true, onClick: function () { return submit(s.url, body(), box, 'oa-shipment'); } }
            ]
        });
    }

    function openPickup() {
        var s = state.pickup, p = s.prefill;
        var box = document.createElement('div');
        box.className = 'oa-form';
        box.innerHTML = existingList(s.existing, 'Recolecciones con esta requisición')
            + '<p class="oa-note">' + (p.lines ? esc(p.lines) + (p.lines === 1 ? ' partida pendiente' : ' partidas pendientes') + ' de la requisición se agregan a la recolección.'
                : 'No hay partidas pendientes: se agrega una línea con la requisición.') + '</p>'
            + '<div class="oa-grid">'
            + field('scheduled_date', 'Fecha programada', p.scheduled_date, { type: 'date', req: true })
            + field('time_window', 'Horario', '')
            + field('driver_user_id', 'Chofer', '', { options: s.drivers, empty: 'Sin asignar' })
            + field('carrier_id', 'Paquetería', '', { options: s.carriers, empty: 'Sin paquetería' })
            + field('contact_name', 'Contacto', p.contact_name)
            + field('contact_phone', 'Teléfono', p.contact_phone)
            + field('address', 'Dirección', p.address, { textarea: true, wide: true, req: true })
            + '</div><div class="oa-error" role="alert" hidden></div>'
            + '<p class="oa-more"><a href="' + esc(s.moduleUrl) + '">Abrir el formulario completo de Recolecciones</a></p>';
        SAP.dialog.open({ closeOnBackdrop: false,
            title: 'Crear recolección', hint: state.order.number, content: box, width: 620, className: 'oa-dialog',
            buttons: [
                { label: 'Cancelar', onClick: function () { return true; } },
                { id: 'ok', label: 'Programar recolección', primary: true, onClick: function () { return submit(s.url, collect(box), box, 'oa-pickup'); } }
            ]
        });
    }

    function runMrp() {
        var s = state.mrp;
        var box = document.createElement('div');
        box.className = 'oa-form';
        box.innerHTML = '<div class="oa-error" role="alert" hidden></div>';
        if (!s.existing) {
            say('Calculando el requerimiento de materiales…', 'info');
            return submit(s.url, {}, box, 'oa-mrp');
        }
        box.innerHTML = '<p>La requisición ya tiene el requerimiento <strong>' + esc(s.existing.number) + '</strong> (' + esc(s.existing.status) + ').</p>' + box.innerHTML;
        var buttons = [{ label: 'Cerrar', onClick: function () { return true; } }];
        if (s.enabled) buttons.push({ label: 'Recalcular', onClick: function () { return submit(s.url, {}, box, 'oa-mrp'); } });
        buttons.push({ id: 'ok', label: 'Abrir requerimiento', primary: true, onClick: function () { go(s.existing.href); return true; } });
        SAP.dialog.open({ title: 'MRP', hint: state.order.number, content: box, width: 460, className: 'oa-dialog', buttons: buttons });
    }

    function openReceivable() {
        var s = state.receivable;
        if (s.existing) { go(s.existing.href); return; }
        var pv = s.preview;
        var box = document.createElement('div');
        box.className = 'oa-form';
        box.innerHTML = '<table class="oa-totals"><tbody>'
            + '<tr><th>Subtotal</th><td>' + esc(money(pv.subtotal)) + '</td></tr>'
            + '<tr><th>IVA' + (pv.tax_rate != null ? ' ' + esc(Number(pv.tax_rate)) + '%' : '') + '</th><td>' + esc(money(pv.tax)) + '</td></tr>'
            + '<tr class="oa-total"><th>Total</th><td>' + esc(money(pv.total, pv.currency)) + '</td></tr>'
            + '</tbody></table>'
            + '<p class="oa-note">' + (pv.source === 'quote' ? 'Importe de la cotización origen (las partidas de la requisición no tienen precio).' : 'Importe de las partidas de la requisición (precio × cantidad − descuento) más IVA.') + '</p>'
            + '<div class="oa-grid">' + field('credit_days', 'Días de crédito', 0, { type: 'number', min: 0 }) + '</div>'
            + '<div class="oa-error" role="alert" hidden></div>';
        SAP.dialog.open({ closeOnBackdrop: false,
            title: 'Generar cuenta por cobrar', hint: state.order.number, content: box, width: 440, className: 'oa-dialog',
            buttons: [
                { label: 'Cancelar', onClick: function () { return true; } },
                { id: 'ok', label: 'Generar CxC', primary: true, onClick: function () { return submit(s.url, collect(box), box, 'oa-cxc'); } }
            ]
        });
    }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (!state || !/^oa-/.test(id || '')) return;
        if (e.preventDefault) e.preventDefault();
        if (id === 'oa-shipment') openShipment();
        else if (id === 'oa-pickup') openPickup();
        else if (id === 'oa-mrp') runMrp();
        else if (id === 'oa-cxc') openReceivable();
    });

    function init() {
        if (!(window.SAP && SAP.fetchJson && SAP.dialog)) return;
        if (mount()) load();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
