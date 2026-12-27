/*
 * Elegir plantilla de correo (cotizaciones y Correos de pedidos): la lista de opciones va ligada a su <select> con F4,
 * y las etiquetas «Automático» / «Cambiado aquí» con «Restaurar» de cada texto.
 */
(function () {
    'use strict';
    function link(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-etl]'), function (box) {
            var sel = root.querySelector('[name="' + box.getAttribute('data-etl') + '"]'), all = Array.prototype.slice.call(box.querySelectorAll('button'));
            if (!sel) return;
            function paint() { all.forEach(function (b) { var on = b.getAttribute('data-value') === sel.value; b.setAttribute('aria-checked', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; }); }
            function pick(b) { if (sel.value === b.getAttribute('data-value')) return; sel.value = b.getAttribute('data-value'); sel.dispatchEvent(new Event('change', { bubbles: true })); }
            box.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) pick(b); });
            box.addEventListener('keydown', function (e) {
                var d = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key], i = all.indexOf(document.activeElement);
                if (!d || i < 0) return;
                e.preventDefault(); i = (i + d + all.length) % all.length; all[i].focus(); pick(all[i]);
            });
            sel.addEventListener('change', paint);
            paint();
        });
    }
    /** own: '' = sin etiqueta; texto = etiqueta gris; true = «Cambiado aquí» con «Restaurar». */
    function tag(fld, own, onRestore) {
        var old = fld.querySelector('.etl-tags');
        if (old && old.getAttribute('data-own') === String(own)) return;
        if (old) old.remove();
        if (own === '') return;
        var s = document.createElement('span');
        s.className = 'etl-tags'; s.setAttribute('data-own', String(own));
        s.innerHTML = '<span class="etl-tag' + (own === true ? ' is-own' : '') + '"></span>';
        s.firstChild.textContent = own === true ? 'Cambiado aquí' : own;
        if (own === true) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'etl-back'; b.textContent = 'Restaurar'; b.addEventListener('click', onRestore);
            s.appendChild(b);
        }
        fld.insertBefore(s, fld.querySelector('.pyf-fld__l').nextSibling);
    }
    window.EmailPicker = { link: link, tag: tag };
})();
