/*
 * Une la barra estándar con el Editor en vivo sin tocar el editor: lee su indicador (#leDirtyIndicator) y usa su botón
 * «Guardar cambios» (#leSaveBtn). Guardar de la barra y Ctrl+S = ese botón; Atrás, Finalizar y Cancelar preguntan
 * «¿Desea guardar los cambios?» cuando hay cambios. Va antes del script del editor (su aviso de salida se registra después).
 */
(function () {
    'use strict';
    var SAP = window.SAP;
    var ind = document.getElementById('leDirtyIndicator'), btn = document.getElementById('leSaveBtn');
    if (!SAP || !SAP.dirty || !ind || !btn) return;
    var leaving = false, exit = null;
    // Si el guardado falla, el editor deja «Guardando…» con su botón ya habilitado: sigue habiendo cambios.
    function changed() { return ind.classList.contains('is-dirty') || (ind.classList.contains('is-saving') && !btn.disabled); }

    // Mientras guarda ya no cuenta como «sin guardar»: el editor recarga al terminar y no debe salir el aviso del navegador.
    var watch = new MutationObserver(function () {
        if (changed() !== SAP.dirty.get()) { leaving = false; SAP.dirty.set(changed()); }
    });
    watch.observe(ind, { attributes: true, attributeFilter: ['class'] });
    watch.observe(btn, { attributes: true, attributeFilter: ['disabled'] });

    // «No» (salir sin guardar): la barra ya preguntó, el editor no debe volver a preguntar con el aviso del navegador.
    document.addEventListener('sap:dirty', function (e) { if (!e.detail.dirty && changed()) leaving = true; });
    window.addEventListener('beforeunload', function (e) { if (leaving) e.stopImmediatePropagation(); });

    // «Sí» (guardar y salir): el editor recarga su página al terminar, y eso cancelaría la salida. Con el guardado ya
    // confirmado por el servidor se avisa a la barra y el editor se queda esperando mientras la página cambia.
    var realFetch = window.fetch;
    window.fetch = function (url, opt) {
        var p = realFetch.apply(window, arguments);
        if (!exit || !opt || opt.method !== 'PUT' || String(url) !== String((window.__LIVE_EDITOR__ || {}).saveUrl)) return p;
        return p.then(function (res) {
            if (!res.ok || !exit) return res;
            leaving = true;
            exit(true);
            return new Promise(function () {});
        });
    };
    SAP.dirty.onSave(function () {
        if (btn.disabled) return Promise.resolve(false);
        return new Promise(function (resolve) {
            var t = null;
            exit = function (ok) { clearInterval(t); exit = null; resolve(ok); };
            btn.click();
            // Si el guardado falla, el editor vuelve a habilitar su botón y muestra el motivo: no se sale.
            t = setInterval(function () { if (!btn.disabled && exit) exit(false); }, 150);
        });
    });
    document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'save') { e.preventDefault(); if (changed() && !btn.disabled) btn.click(); } });
})();
