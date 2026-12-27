/*
 * Ficha de Ecommerce › Reglas de Envío: «Aplica a» muestra el campo Marca o el campo Categoría (nunca los dos).
 * Guardar, errores y barra: logistics-ficha.js.
 */
(function () {
    'use strict';
    var form = document.getElementById('lgxForm');
    var scope = form && form.querySelector('select[name="scope_type"]');
    if (!scope) return;
    var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-scope-box]'));
    // Qué falta lo decide el servidor según «Aplica a» («Selecciona una marca.»), no la revisión previa de la ficha.
    boxes.forEach(function (b) { b.querySelector('.pyf-fld').removeAttribute('data-req'); });
    function paint() {
        boxes.forEach(function (b) { b.style.display = b.getAttribute('data-scope-box') === scope.value ? 'contents' : 'none'; });
    }
    scope.addEventListener('change', paint);
    paint();
})();
