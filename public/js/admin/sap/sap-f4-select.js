/*
 * Capa SAP — <select data-sap-f4-select>: el select se queda (su valor, su evento change y
 * el JS de la pantalla no cambian), pero se pinta como campo con lupa y, en vez de la lista
 * nativa, abre la ayuda F4 (SAP.f4.open) con sus opciones: búsqueda, teclado y orden igual
 * que en el resto de la capa. Abre con clic, F4, Alt+↓, Enter o Espacio; ↑ ↓ siguen
 * cambiando el valor sin abrir. Sirve también para selects que se crean después (diálogos):
 * todo va por delegación en document. Tareas v2, 13 dic 2026.
 *
 * Atributos opcionales: data-f4-title (título del diálogo), data-f4-col (encabezado de la
 * columna; por omisión «Valor»).
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (!SAP.f4 || SAP.f4.select) return;
    var SEL = 'select[data-sap-f4-select]';

    function clean(s) { return String(s || '').replace(/\s+/g, ' ').trim(); }
    function title(sel) {
        var t = sel.getAttribute('data-f4-title') || sel.getAttribute('aria-label');
        if (!t && sel.id) { var l = document.querySelector('label[for="' + sel.id + '"]'); if (l) t = l.textContent; }
        if (!t && sel.getAttribute('aria-labelledby')) { var lb = document.getElementById(sel.getAttribute('aria-labelledby')); if (lb) t = lb.textContent; }
        if (!t) {
            var p = sel.closest('label');
            if (p) { var c = p.cloneNode(true); c.querySelectorAll('select, option').forEach(function (n) { n.remove(); }); t = c.textContent; }
        }
        return clean(t).replace(/\s*:\s*$/, '') || 'Ayuda para entrada';
    }
    function rows(sel) {
        var out = [];
        Array.prototype.forEach.call(sel.options, function (op) {
            if (op.disabled || op.value === '') return;
            var g = op.parentNode && op.parentNode.tagName === 'OPTGROUP' ? op.parentNode.label : '';
            out.push({ id: op.value, label: clean(op.textContent), name: clean(op.textContent), group: g });
        });
        return out;
    }
    function emptyOption(sel) {
        return Array.prototype.find.call(sel.options, function (op) { return op.value === ''; }) || null;
    }
    function setValue(sel, value) {
        if (sel.value === value) return;
        sel.value = value;
        sel.dispatchEvent(new Event('input', { bubbles: true }));
        sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function open(sel) {
        if (sel.disabled || document.querySelector('.sap-backdrop--f4')) return;
        var list = rows(sel);
        var cols = [{ key: 'name', label: sel.getAttribute('data-f4-col') || 'Valor' }];
        if (list.some(function (r) { return r.group; })) cols.push({ key: 'group', label: 'Grupo', width: '180px' });
        var empty = emptyOption(sel);
        var t = title(sel);
        SAP.f4.open({
            title: t,
            data: { columns: cols, rows: list, meta: { noun: ['opción', 'opciones'], placeholder: 'Buscar en ' + t.toLowerCase() + '…' } },
            selected: sel.value !== '' ? [sel.value] : [],
            clearLabel: empty ? clean(empty.textContent) || 'Limpiar' : 'Limpiar',
            onSelect: function (r) { if (r && r[0]) setValue(sel, String(r[0].id)); },
            onClear: function () { if (empty) setValue(sel, ''); },
            onClose: function () { try { sel.focus(); } catch (e) {} }
        });
    }

    document.addEventListener('mousedown', function (e) {
        var sel = e.target.closest && e.target.closest(SEL);
        if (!sel || e.button !== 0) return;
        e.preventDefault();
        try { sel.focus(); } catch (x) {}
        open(sel);
    }, true);
    document.addEventListener('keydown', function (e) {
        var sel = e.target.matches && e.target.matches(SEL) ? e.target : null;
        if (!sel) return;
        if (e.key === 'F4' || (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) || e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            e.stopPropagation();
            open(sel);
        }
    }, true);

    SAP.f4.select = { open: open, rows: rows };
})();
