/*
 * SEO Global — Ficha: vista previa de Google y contador de la descripción mientras se escribe, y comprobación de que
 * el robots.txt que entrega el servidor es el configurado (si el servidor sirve el archivo físico, lo dice).
 */
(function () {
    'use strict';
    var root = document.getElementById('lgxRoot');
    if (!root) return;
    function $(s) { return root.querySelector(s); }
    function val(n) { var e = $('[name="' + n + '"]:not([type=hidden])'); return e ? String(e.value || '').trim() : ''; }

    if (root.getAttribute('data-mode') !== 'ver') {
        var desc0 = $('[data-goo-d]').textContent;
        var draw = function () {
            var d = val('default_description').replace(/\s+/g, ' ');
            var tpl = val('title_template') || '{titulo} {sep} Equiterm Industries';
            $('[data-goo-t]').textContent = tpl.split('{sep}').join(val('title_separator') || '—').split('{titulo}').join('Calderas de vapor');
            $('[data-goo-d]').textContent = d ? (d.length > 160 ? d.slice(0, 157) + '…' : d) : desc0;
            $('[data-fid="default_description"] .pyf-fld__hint').textContent = d.length + ' / 160 · se usa cuando la página no tiene una propia';
        };
        root.addEventListener('input', draw);
        root.addEventListener('change', draw);
    }

    var box = $('[data-seo-robots]');
    if (!box) return;
    var norm = function (t) { return String(t).replace(/\r\n?/g, '\n').split('\n').map(function (l) { return l.replace(/\s+$/, ''); }).join('\n').trim(); };
    fetch(box.getAttribute('data-seo-robots'), { cache: 'no-store', credentials: 'omit' }).then(function (r) {
        if (!r.ok) throw new Error(String(r.status));
        return r.text();
    }).then(function (t) {
        box.textContent = norm(t) === norm(box.getAttribute('data-expected'))
            ? 'Publicado: el sitio entrega este mismo robots.txt.'
            : 'Atención: el sitio está entregando otro robots.txt. El servidor sirve el archivo físico o una copia en caché; avisa a sistemas.';
    }).catch(function () { box.textContent = 'No se pudo comprobar el robots.txt publicado.'; });
})();
