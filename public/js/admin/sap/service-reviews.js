/* Reseñas de servicio v2 — ficha (Crear / Editar): contador del comentario (máximo 240). */
(function () {
    'use strict';
    var MAX = 240;
    var area = document.querySelector('#lgxForm textarea[name="comment"]');
    if (!area) return;
    var field = area.closest('.pyf-fld'), hint = field.querySelector('.pyf-fld__hint');
    function paint() {
        // Por carácter visible, como lo cuenta el servidor (un emoji es uno, no dos).
        var n = Array.from(area.value.trim()).length;
        hint.textContent = n + ' / ' + MAX;
        field.classList.toggle('is-long', n > MAX);
    }
    area.addEventListener('input', paint);
    paint();
})();
