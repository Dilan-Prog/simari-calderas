/*
 * Hoja «Elementos del menú» (Ecommerce › Menús), encima de logistics-list.js:
 *  - arrastrar por el número de fila reordena dentro del mismo nivel (solo con la hoja en el orden del menú);
 *  - «Anidar bajo otro elemento» (menú de fila, enlaces #anidar-ID) abre la ayuda F4 con los padres posibles.
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var SAP = window.SAP, L = window.SAP_LIST;
    if (!SAP || !L) return;
    var cfg = JSON.parse(document.querySelector('[data-lgx-config]').textContent).items, grid = L.grid;

    function post(url, body) {
        return SAP.fetchJson(url, { method: 'POST', body: body }).then(function (r) {
            var d = r.data || {}, e = d.errors;
            SAP.status(r.ok ? d.message : (e ? e[Object.keys(e)[0]][0] : d.message || 'No se pudo completar la acción.'), r.ok ? 'ok' : 'bad', { timeout: 9000 });
            return grid.reload();
        }, function () { SAP.status('No se guardó: revisa tu conexión.', 'bad'); });
    }

    // ── Anidar ────────────────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href^="#anidar-"]');
        if (!a) return;
        e.preventDefault(); e.stopImmediatePropagation();
        document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); // cierra el menú de la fila
        var row = grid.rowById(+a.getAttribute('href').slice(8));
        if (!row) return;
        var to = function (id) { post(cfg.base + '/' + row.id + '/anidar', { parent_id: id }); };
        SAP.f4.open({
            title: 'Anidar «' + row.title + '» bajo…', url: cfg.base + '/' + row.id + '/padres', okLabel: 'Anidar',
            selected: row.parent_id ? [String(row.parent_id)] : [],
            onSelect: function (rows) { if (rows && rows[0]) to(+rows[0].id); },
            clearLabel: 'Subir a la raíz', onClear: row.parent_id ? function () { to(null); } : null
        });
    }, true);

    // ── Arrastrar por el número de fila ───────────────────────────────────
    if (!cfg.reorder) return;
    grid.el.classList.add('mnx-can-drag');
    var from = null, line = null, drop = null;
    function ordered() { return !grid.sort.col || (grid.sort.col === 'ord' && grid.sort.dir === 'asc'); }
    function end() {
        if (line) line.remove();
        from = line = drop = null;
        document.documentElement.classList.remove('mnx-dragging');
        document.removeEventListener('mousemove', move, true);
        document.removeEventListener('mouseup', up, true);
        document.removeEventListener('keydown', key, true);
    }
    function key(e) { if (e.key === 'Escape' && line) { e.preventDefault(); e.stopPropagation(); end(); SAP.status('No se movió nada', 'info'); } }
    function move(e) {
        if (!line) {
            if (Math.abs(e.clientY - from.y) < 6) return;
            if (!ordered()) { end(); SAP.status('Para arrastrar, deja la hoja en el orden del menú: ordena por «Orden» ascendente.', 'warn'); return; }
            line = document.createElement('div'); line.className = 'mnx-line'; document.body.appendChild(line);
            document.documentElement.classList.add('mnx-dragging');
        }
        e.preventDefault();
        var hit = document.elementFromPoint(e.clientX, e.clientY), tr = hit && hit.closest && hit.closest('tr[data-ri]');
        if (!tr || !grid.el.contains(tr)) { drop = null; line.hidden = true; return; }
        var row = grid.rows[+tr.getAttribute('data-ri')], b = tr.getBoundingClientRect(), box = grid.el.getBoundingClientRect();
        var after = e.clientY > b.top + b.height / 2;
        drop = { row: row, after: after };
        line.hidden = false;
        line.classList.toggle('is-no', row.parent_id !== from.row.parent_id);
        line.style.left = box.left + 'px'; line.style.width = box.width + 'px'; line.style.top = ((after ? b.bottom : b.top) - 1) + 'px';
    }
    function up() {
        var f = from, d = line && drop;
        end();
        if (!d || d.row.id === f.row.id) return;
        if (d.row.parent_id !== f.row.parent_id) { SAP.status('Solo se reordena dentro del mismo nivel. Para cambiar de padre usa «Anidar bajo otro elemento».', 'warn', { timeout: 9000 }); return; }
        var before = grid.rows.filter(function (r) { return r.parent_id === f.row.parent_id; }).map(function (r) { return r.id; });
        var order = before.filter(function (id) { return id !== f.row.id; });
        order.splice(order.indexOf(d.row.id) + (d.after ? 1 : 0), 0, f.row.id);
        if (order.join() !== before.join()) post(cfg.reorder, { order: order });
    }
    grid.el.addEventListener('mousedown', function (e) {
        var th = e.button === 0 && !e.shiftKey && !e.ctrlKey && !e.metaKey && e.target.closest('th[data-rh]');
        var row = th && grid.rows[+th.getAttribute('data-rh')];
        if (!row) return;
        from = { row: row, y: e.clientY };
        document.addEventListener('mousemove', move, true);
        document.addEventListener('mouseup', up, true);
        document.addEventListener('keydown', key, true);
    }, true);
});
