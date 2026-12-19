/*
 * Inventario v2 — ficha de existencias (solo lectura). Acciones de la barra: Atrás, Kárdex (pestaña), Actualizar,
 * Más (Imprimir, documento de referencia, almacén, producto). La lupa del Kárdex lleva a la ficha del producto
 * elegido en el mismo almacén (o el primero donde tenga existencias).
 */
(function () {
    'use strict';
    var C = window.INVENTORY_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    function go(url) { if (url) window.location.href = url; }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var L = C.links || {};
        switch (id) {
            case 'back': go(C.listUrl); break;
            case 'kardex': if (SAP.tabs && SAP.tabs.show) SAP.tabs.show('kardex'); else go(C.kardexUrl); break;
            case 'refresh': window.location.reload(); break;
            case 'print': window.print(); break;
            case 'more':
                var m = e.detail.menuId;
                if (m === 'print') window.print();
                else if (L[m]) go(L[m]);
                break;
        }
    });

    var finder = document.getElementById('ivfKardexProduct');
    if (finder) {
        finder.addEventListener('sap:f4-change', function (e) {
            var rows = (e.detail && e.detail.rows) || [];
            var pid = rows[0] && rows[0].id;
            if (!pid) return;
            if (SAP.status) SAP.status('Abriendo el kárdex del producto…', 'info');
            go(C.goUrl + '?product_id=' + encodeURIComponent(pid) + '&wh=' + encodeURIComponent(C.warehouseId) + '&tab=kardex');
        });
    }
    if (SAP.statusHint) SAP.statusHint('Ficha de existencias (solo lectura) · Kárdex: lupa (F4) para cambiar de producto');
})();
