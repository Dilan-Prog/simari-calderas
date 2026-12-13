/*
 * Tabla ALV compacta de solo lectura (x-sap.mini-table). Compartida por las fichas SAP.
 * Ordena por encabezado (fechas por data-sort ISO, números por data-sort numérico), clic selecciona,
 * doble clic / Detalle / clic en el folio abre (data-url de la fila), Exportar manda las filas
 * visibles a /admin/sap/tabla/exportar (.xlsx) e Imprimir abre una ventana con la tabla.
 * Evento: «sap:minitable-action» (detail.event, detail.id) para el botón de acción sin URL.
 */
(function () {
    'use strict';
    var UP = 'm18 15-6-6-6 6', DOWN = 'm6 9 6 6 6-6';

    function say(msg, tone) { if (window.SAP && SAP.status) SAP.status(msg, tone || 'info', { timeout: 6000 }); }
    function txt(el) { return (el.textContent || '').replace(/\s+/g, ' ').trim(); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }

    function init(root) {
        if (root.__mt) return;
        root.__mt = true;
        var title = root.getAttribute('data-title') || 'Tabla';
        var table = root.querySelector('table');
        var tbody = table && table.tBodies[0];
        var selInfo = root.querySelector('[data-mt-sel]');
        var sort = null; // {i, d}
        var sel = null;

        root.addEventListener('click', function (e) {
            var ev = e.target.closest('[data-mt-event]');
            if (ev && root.contains(ev)) {
                root.dispatchEvent(new CustomEvent('sap:minitable-action', { bubbles: true, detail: { event: ev.getAttribute('data-mt-event'), id: root.getAttribute('data-sap-mt') } }));
            }
        });
        if (!tbody) return;

        function rows() { return Array.prototype.slice.call(tbody.rows); }
        function label(tr) {
            var a = tr.querySelector('.sap-mt__a') || tr.querySelector('td.is-bold') || tr.cells[1];
            return a ? txt(a) : 'Registro';
        }
        function open(tr) {
            if (!tr) { say('Primero elige una fila de ' + title.toLowerCase(), 'warn'); return; }
            var url = tr.getAttribute('data-url');
            if (url) { window.location.href = url; return; }
            say(label(tr) + ': este registro no tiene una página propia', 'info');
        }
        function select(tr) {
            if (sel) sel.setAttribute('aria-selected', 'false');
            sel = tr;
            tr.setAttribute('aria-selected', 'true');
            if (selInfo) selInfo.textContent = 'Fila seleccionada: ' + label(tr);
            say('Fila ' + txt(tr.cells[0]) + ' seleccionada: ' + label(tr) + ' · doble clic o Detalle la abre', 'info');
        }
        function key(td, type) {
            var s = td.getAttribute('data-sort');
            if (s === null) s = txt(td);
            if (type === 'number' || type === 'money') { var n = parseFloat(String(s).replace(/[^\d.\-]/g, '')); return [isNaN(n) ? 1 : 0, isNaN(n) ? 0 : n]; }
            return [s === '' ? 1 : 0, String(s).toLowerCase()];
        }
        function sortBy(i, d) {
            var th = table.tHead.rows[0].cells[i + 1];
            if (!th) return;
            var type = th.getAttribute('data-type') || 'text';
            var list = rows();
            list.sort(function (a, b) {
                var x = key(a.cells[i + 1], type), y = key(b.cells[i + 1], type);
                if (x[0] !== y[0]) return x[0] - y[0];
                return (x[1] < y[1] ? -1 : (x[1] > y[1] ? 1 : 0)) * d;
            });
            list.forEach(function (tr, n) { tbody.appendChild(tr); tr.cells[0].textContent = n + 1; tr.classList.toggle('is-alt', n % 2 === 1); });
            Array.prototype.forEach.call(table.tHead.rows[0].cells, function (h, k) {
                if (k === 0) return;
                var on = k === i + 1;
                h.setAttribute('aria-sort', on ? (d > 0 ? 'ascending' : 'descending') : 'none');
                h.classList.toggle('is-sorted', on);
                var p = h.querySelector('.sap-mt__arrow path');
                if (p) p.setAttribute('d', on ? (d > 0 ? UP : DOWN) : '');
            });
            sort = { i: i, d: d };
            say(title + ' ordenada por ' + txt(th).toLowerCase() + (d > 0 ? ' ↑ ascendente' : ' ↓ descendente'), 'info');
        }

        rows().forEach(function (tr, n) { tr.classList.toggle('is-alt', n % 2 === 1); });
        tbody.addEventListener('click', function (e) {
            var a = e.target.closest('.sap-mt__a');
            var tr = e.target.closest('tr');
            if (a) { e.preventDefault(); open(tr); return; }
            if (tr) select(tr);
        });
        tbody.addEventListener('dblclick', function (e) { var tr = e.target.closest('tr'); if (tr) open(tr); });
        table.tHead.addEventListener('click', function (e) {
            var th = e.target.closest('th[data-col]');
            if (!th) return;
            var i = +th.getAttribute('data-col');
            sortBy(i, sort && sort.i === i ? -sort.d : 1);
        });
        root.querySelector('.sap-mt__bar').addEventListener('click', function (e) {
            var b = e.target.closest('[data-mt]');
            if (!b) return;
            var act = b.getAttribute('data-mt');
            if (act === 'detail') open(sel);
            else if (act === 'asc') sortBy(sort ? sort.i : 0, 1);
            else if (act === 'desc') sortBy(sort ? sort.i : 0, -1);
            else if (act === 'xlsx') exportXlsx();
            else if (act === 'print') print();
        });

        function matrix() {
            var head = Array.prototype.slice.call(table.tHead.rows[0].cells, 1).map(txt);
            var body = rows().map(function (tr) { return Array.prototype.slice.call(tr.cells, 1).map(txt); });
            return { head: head, body: body };
        }
        function exportXlsx() {
            var m = matrix();
            var f = document.createElement('form');
            f.method = 'POST';
            f.action = (window.SAP_TABLE_EXPORT_URL || '/admin/sap/tabla/exportar');
            f.style.display = 'none';
            var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            add('_token', csrf());
            add('title', title);
            add('payload', JSON.stringify({ columns: m.head, rows: m.body }));
            document.body.appendChild(f);
            f.submit();
            f.remove();
            say(title + ': se descarga el archivo .xlsx con ' + m.body.length + (m.body.length === 1 ? ' fila' : ' filas'), 'ok');
        }
        function print() {
            var m = matrix();
            var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
            var html = '<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><title>' + esc(title) + '</title>'
                + '<style>@page{size:letter landscape;margin:12mm}body{font:12px Inter,Arial,sans-serif;color:#17191c}h1{font-size:15px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #c4c9cf;padding:3px 6px;text-align:left}th{background:#e4e7eb}</style></head><body>'
                + '<h1>' + esc(title) + '</h1><table><thead><tr>' + m.head.map(function (h) { return '<th>' + esc(h) + '</th>'; }).join('') + '</tr></thead><tbody>'
                + m.body.map(function (r) { return '<tr>' + r.map(function (c) { return '<td>' + esc(c) + '</td>'; }).join('') + '</tr>'; }).join('')
                + '</tbody></table><script>window.print()<\/script></body></html>';
            var w = window.open('', '_blank');
            if (!w) { say('El navegador bloqueó la ventana de impresión', 'warn'); return; }
            w.document.open(); w.document.write(html); w.document.close();
        }
    }

    function boot(scope) { (scope || document).querySelectorAll('[data-sap-mt]').forEach(init); }
    window.SAP = window.SAP || {};
    window.SAP.miniTable = { init: boot };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { boot(); }); else boot();
})();
