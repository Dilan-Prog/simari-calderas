/* Páginas de Servicio v2 — «Ir a editor en vivo» de la barra: abre el editor de la fila seleccionada. */
(function () {
    'use strict';
    var root = document.querySelector('[data-lgx-list]');
    if (!root || !window.SAP) return;
    var live = JSON.parse(root.querySelector('[data-lgx-config]').textContent).urls.live;
    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== 'live') return;
        e.preventDefault();
        var ids = window.SAP_LIST ? window.SAP_LIST.selectedIds() : [];
        if (ids.length !== 1) { SAP.status('Selecciona una sola página para abrir su editor en vivo.', 'warn'); return; }
        window.location.href = live.replace('__ID__', ids[0]);
    });
})();
