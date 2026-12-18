/*
 * Capa SAP compartida — piezas de Finanzas (CxC, CxP, pagos). Requiere sap-shell.js (SAP.dialog, SAP.fetchJson).
 *
 * SAP.deleteDialog({
 *     title: 'Eliminar cuenta por cobrar',            // título
 *     lead: 'Se eliminará CXC-2026-0012 de Textiles…', // texto principal
 *     items: [{ t: 'CXC-2026-0012', s: 'Textiles · $35,000.00' }], // lista (opcional)
 *     deps: [{ t: 'Tiene 1 pago aplicado…', block: true }, { t: 'Se desliga de la cotización', block: false }],
 *     note: 'Queda registrado en Auditoría.',          // nota bajo las dependencias (opcional)
 *     help: 'Enter confirma · Esc cancela',            // ayuda del pie, a la izquierda (una sola línea)
 *     okLabel: 'Eliminar',                             // acción corta, a la derecha
 *     danger: true,                                    // botón rojo (por defecto true)
 *     onConfirm: function () { return promesa }        // opcional; si rechaza o devuelve false, el diálogo sigue abierto
 * }) → Promise<bool>
 * Con alguna dependencia block:true la acción queda deshabilitada (title explica por qué). Esc cancela y Enter
 * confirma (salvo dentro de un textarea o si la acción está bloqueada).
 *
 * SAP.files.upload({
 *     title: 'Subir comprobante', url: '/admin/finanzas/adjuntos',
 *     data: { attachable_type: 'receivable', attachable_id: 12, kind: 'comprobante', payment_id: 7 },
 *     accept: '.pdf,.jpg,.jpeg,.png,.xml', help: 'PDF, JPG, PNG o XML · máx. 10 MB', okLabel: 'Subir',
 *     onDone: function (attachment, response) {}
 * })
 * SAP.files.view(row)   // row de FinanceAttachmentService::rows(): imagen, PDF (iframe) o XML (texto); botón Descargar
 * SAP.files.remove(row, { onDone }) // confirma con SAP.deleteDialog y llama delete_url
 * SAP.files.picker({ accept, help, name }) → { el, file() } zona para soltar un archivo dentro de otro formulario
 * SAP.files.MAX_BYTES = 10 MB; SAP.files.EXT = ['pdf','jpg','jpeg','png','xml']
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.files && SAP.deleteDialog) return;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(m, t) { if (SAP.status) SAP.status(m, t || 'info'); }

    // ── Eliminar ──────────────────────────────────────────────────────────
    SAP.deleteDialog = function (o) {
        o = o || {};
        return new Promise(function (resolve) {
            var done = false;
            var deps = o.deps || [];
            var blocked = deps.some(function (d) { return d.block; });
            var wrap = document.createElement('div');
            var html = '';
            if (o.lead) html += '<p class="sap-del__lead">' + esc(o.lead) + '</p>';
            if (o.items && o.items.length) {
                html += '<ul class="sap-del__list" aria-label="Documentos a eliminar">' + o.items.map(function (it) {
                    return '<li>' + esc(it.t) + (it.s ? ' <span>· ' + esc(it.s) + '</span>' : '') + '</li>';
                }).join('') + '</ul>';
            }
            if (deps.length) {
                html += '<ul class="sap-del__deps">' + deps.map(function (d) {
                    return '<li class="sap-del__dep' + (d.block ? ' sap-del__dep--block' : '') + '"><b>' + (d.block ? 'Bloquea' : 'Aviso') + '</b><span>' + esc(d.t) + '</span></li>';
                }).join('') + '</ul>';
            }
            if (o.note) html += '<p class="sap-del__note">' + esc(o.note) + '</p>';
            wrap.innerHTML = html;
            var help = o.help || (blocked ? 'Resuelve lo que bloquea para poder continuar · Esc cierra' : 'Enter confirma · Esc cancela');
            var h = SAP.dialog.open({
                title: o.title || 'Eliminar', content: wrap, layer: 'confirm', className: 'sap-dialog--delete',
                buttons: [
                    { id: 'cancel', label: o.cancelLabel || 'Cancelar', onClick: function () { done = true; resolve(false); } },
                    { id: 'ok', label: o.okLabel || 'Eliminar', primary: true, danger: o.danger !== false, disabled: blocked, onClick: function () {
                        if (!o.onConfirm) { done = true; resolve(true); return; }
                        var r = o.onConfirm();
                        if (r && typeof r.then === 'function') {
                            return r.then(function (v) { if (v === false) return false; done = true; resolve(true); return true; }, function () { return false; });
                        }
                        if (r === false) return false;
                        done = true; resolve(true);
                    } }
                ],
                onClose: function () { if (!done) resolve(false); }
            });
            var left = h.footer.querySelector('.sap-dialog__foot-left');
            var hs = document.createElement('span');
            hs.className = 'sap-del__help';
            hs.textContent = help;
            hs.title = help;
            left.appendChild(hs);
            if (blocked) h.buttons.ok.title = 'No se puede: ' + deps.filter(function (d) { return d.block; }).map(function (d) { return d.t; }).join(' · ');
            h.el.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.altKey || e.defaultPrevented) return;
                if (e.target.tagName === 'TEXTAREA' || (e.target.tagName === 'BUTTON' && e.target !== h.buttons.ok)) return;
                if (h.buttons.ok.disabled) return;
                e.preventDefault();
                h.buttons.ok.click();
            });
            setTimeout(function () { try { (blocked ? h.buttons.cancel : h.buttons.ok).focus(); } catch (e) {} }, 10);
        });
    };

    // ── Archivos ─────────────────────────────────────────────────────────
    var EXT = ['pdf', 'jpg', 'jpeg', 'png', 'xml'];
    var MAX = 10 * 1024 * 1024;
    function sizeTxt(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round((b || 0) / 1024)) + ' KB'; }
    function checkFile(f, exts) {
        if (!f) return 'Elige un archivo.';
        var ext = String(f.name.split('.').pop() || '').toLowerCase();
        if ((exts || EXT).indexOf(ext) < 0) return 'Solo se aceptan ' + (exts || EXT).filter(function (x) { return x !== 'jpeg'; }).map(function (x) { return x.toUpperCase(); }).join(', ') + '.';
        if (f.size > MAX) return 'El archivo pesa ' + sizeTxt(f.size) + ': el máximo es 10 MB.';
        return null;
    }

    /** Zona para soltar / elegir un archivo. o = { accept, help, exts, name, onChange } */
    function picker(o) {
        o = o || {};
        var exts = o.exts || (o.accept ? o.accept.split(',').map(function (x) { return x.replace('.', '').trim().toLowerCase(); }) : EXT);
        var id = 'sapf' + Math.random().toString(36).slice(2, 8);
        var box = document.createElement('div');
        box.innerHTML = '<label class="sap-files__drop" for="' + id + '"><input id="' + id + '" type="file" accept="' + esc(o.accept || '.pdf,.jpg,.jpeg,.png,.xml') + '"' + (o.name ? ' name="' + esc(o.name) + '"' : '') + '>' +
            '<span data-f-txt><span>Arrastra el archivo aquí o <b>elígelo</b></span><span class="sap-files__lim">' + esc(o.help || 'PDF, JPG, PNG o XML · máx. 10 MB') + '</span></span></label>' +
            '<span class="sap-dp__err" role="alert" data-f-err hidden></span>';
        var input = box.querySelector('input');
        var drop = box.querySelector('label');
        var err = box.querySelector('[data-f-err]');
        var cur = null;
        function set(f) {
            var e = f ? checkFile(f, exts) : null;
            err.hidden = !e; err.textContent = e || '';
            cur = e ? null : f;
            box.querySelector('[data-f-txt]').innerHTML = cur
                ? '<span><b>📎 ' + esc(cur.name) + '</b></span><span class="sap-files__lim">' + esc(sizeTxt(cur.size)) + ' · clic para cambiar</span>'
                : '<span>Arrastra el archivo aquí o <b>elígelo</b></span><span class="sap-files__lim">' + esc(o.help || 'PDF, JPG, PNG o XML · máx. 10 MB') + '</span>';
            if (o.onChange) o.onChange(cur);
        }
        input.addEventListener('change', function () { set(input.files && input.files[0]); });
        ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
        drop.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; if (f) set(f); });
        return { el: box, input: input, file: function () { return cur; }, error: function (m) { err.hidden = !m; err.textContent = m || ''; }, reset: function () { input.value = ''; set(null); } };
    }

    function upload(o) {
        o = o || {};
        var pk = picker({ accept: o.accept, help: o.help, exts: o.exts });
        var wrap = document.createElement('div');
        if (o.lead) { var p = document.createElement('p'); p.className = 'sap-del__lead'; p.textContent = o.lead; wrap.appendChild(p); }
        wrap.appendChild(pk.el);
        var h = SAP.dialog.open({
            title: o.title || 'Subir archivo', content: wrap, width: 520,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: o.okLabel || 'Subir', primary: true, onClick: function () {
                    var f = pk.file();
                    if (!f) { pk.error('Elige un archivo.'); return false; }
                    var fd = new FormData();
                    Object.keys(o.data || {}).forEach(function (k) { if (o.data[k] !== null && o.data[k] !== undefined && o.data[k] !== '') fd.append(k, o.data[k]); });
                    fd.append('file', f);
                    return SAP.fetchJson(o.url, { method: 'POST', body: fd }).then(function (res) {
                        if (!res.ok) {
                            var errs = res.data && res.data.errors;
                            pk.error(errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se pudo subir el archivo.'));
                            return false;
                        }
                        say('Se subió «' + f.name + '»', 'ok');
                        if (o.onDone) o.onDone(res.data.attachment, res.data);
                        return true;
                    });
                } }
            ]
        });
        return h;
    }

    function view(row) {
        if (!row) return null;
        var box = document.createElement('div');
        box.className = 'sap-files__pv';
        if (row.is_image) box.innerHTML = '<img src="' + esc(row.view_url) + '" alt="' + esc(row.name) + '">';
        else if (row.is_pdf) box.innerHTML = '<iframe src="' + esc(row.view_url) + '" title="Vista previa de ' + esc(row.name) + '"></iframe>';
        else if (row.is_xml) {
            box.innerHTML = '<pre>Cargando…</pre>';
            fetch(row.view_url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { box.querySelector('pre').textContent = t; });
        } else box.innerHTML = '<p class="sap-del__note">Sin vista previa para este tipo de archivo.</p>';
        return SAP.dialog.open({
            title: row.name, hint: [row.type, row.size, row.payment ? 'Cobro ' + row.payment : ''].filter(Boolean).join(' · '), content: box, width: 860,
            buttons: [
                { id: 'dl', label: 'Descargar', left: true, onClick: function () { window.location.href = row.download_url; return false; } },
                { id: 'close', label: 'Cerrar', primary: true }
            ]
        });
    }

    function remove(row, o) {
        o = o || {};
        return SAP.deleteDialog({
            title: o.title || 'Quitar archivo',
            lead: 'Se quitará «' + row.name + '»' + (row.payment ? ' (ligado al cobro ' + row.payment + ')' : '') + '. El archivo se borra del servidor.',
            okLabel: 'Quitar',
            onConfirm: function () {
                return SAP.fetchJson(row.delete_url, { method: 'DELETE' }).then(function (res) {
                    if (!res.ok) { say((res.data && res.data.message) || 'No se pudo quitar el archivo.', 'bad'); return false; }
                    say(res.data.message || 'Archivo quitado', 'ok');
                    if (o.onDone) o.onDone(row);
                    return true;
                });
            }
        });
    }

    SAP.files = { upload: upload, view: view, remove: remove, picker: picker, check: checkFile, size: sizeTxt, MAX_BYTES: MAX, EXT: EXT };
})();
