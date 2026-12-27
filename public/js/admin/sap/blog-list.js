/* Blog v2 — lista: diálogo «Cambiar categoría» del lote (lo demás es logistics-list.js). */
(function () {
    'use strict';
    var SAP = window.SAP, root = document.querySelector('[data-lgx-list]');
    if (!SAP || !root) return;
    var U = JSON.parse(root.querySelector('[data-lgx-config]').textContent).urls;
    root.addEventListener('click', function (e) {
        if (!e.target.closest('[data-batch-act="category"]')) return;
        var ids = window.SAP_LIST.selectedIds();
        if (!ids.length) return;
        SAP.f4.open({
            title: 'Cambiar categoría de ' + ids.length + (ids.length === 1 ? ' artículo' : ' artículos'), url: U.categories, okLabel: 'Cambiar categoría', clearLabel: 'Dejar sin categoría',
            onSelect: function (rows) { if (rows && rows[0]) save(rows[0].id); },
            onClear: function () { save(null); }
        });
        function save(cat) {
            SAP.fetchJson(U.bulk, { method: 'POST', body: { action: 'category', ids: ids, category_id: cat } }).then(function (r) {
                var d = r.data || {};
                SAP.status(d.message || (r.ok ? 'Listo' : 'No se pudo cambiar la categoría.'), r.ok ? 'ok' : 'bad', { timeout: 9000 });
                if (r.ok) { window.SAP_LIST.clearSelection(); window.SAP_LIST.reload(); }
            });
        }
    });
})();
