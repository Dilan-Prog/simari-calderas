/* Tarjeta «Audiencias» de las fichas de cliente y lead (AudiencesV2\ContactController). Cada cambio se guarda al momento. */
(function () {
    'use strict';
    var SAP = window.SAP;
    if (!SAP || !SAP.fetchJson) return;

    document.querySelectorAll('[data-aud-card]').forEach(function (card) {
        var url = card.getAttribute('data-url');
        var list = card.querySelector('[data-aud-list]');
        var add = card.querySelector('[data-aud-add]');
        var busy = false;

        function note(text) {
            var s = document.createElement('span');
            s.className = 'aud-card__none';
            s.textContent = text;
            list.replaceChildren(s);
        }
        function chip(a, canEdit) {
            var c = document.createElement('span');
            c.className = 'aud-chip' + (a.manual ? '' : ' is-rule');
            var link = document.createElement('a');
            link.href = a.url;
            link.textContent = link.title = a.name;
            c.appendChild(link);
            if (!a.manual) {
                var r = document.createElement('small');
                r.textContent = 'regla';
                c.appendChild(r);
            } else if (canEdit) {
                var x = document.createElement('button');
                x.type = 'button';
                x.textContent = '×';
                x.title = 'Quitar de «' + a.name + '»';
                x.setAttribute('aria-label', x.title);
                x.addEventListener('click', function () { send('/' + a.id, 'DELETE'); });
                c.appendChild(x);
            }
            return c;
        }
        function load() {
            return SAP.fetchJson(url).then(function (r) {
                if (!r.ok) { note('No se pudieron cargar las audiencias.'); return; }
                add.hidden = !r.data.canEdit;
                if (!r.data.items.length) { note('No está en ninguna audiencia.'); return; }
                list.replaceChildren.apply(list, r.data.items.map(function (a) { return chip(a, r.data.canEdit); }));
            }, function () { note('Sin conexión: no se cargaron las audiencias.'); });
        }
        function send(path, method, body) {
            if (busy) return;
            busy = true;
            SAP.fetchJson(url + path, { method: method, body: body }).then(function (r) {
                busy = false;
                SAP.status((r.data && r.data.message) || (r.ok ? 'Listo' : 'No se pudo guardar.'), r.ok ? 'ok' : 'bad');
                load();
            }, function () { busy = false; SAP.status('Sin conexión: no se guardó.', 'bad'); });
        }
        add.addEventListener('click', function () {
            SAP.f4.open({
                title: 'Agregar a audiencia',
                url: url + '/opciones',
                multi: true,
                onSelect: function (rows) {
                    var ids = (rows || []).map(function (x) { return +x.id; }).filter(Boolean);
                    if (ids.length) send('', 'POST', { audience_ids: ids });
                }
            });
        });
        load();
    });
})();
