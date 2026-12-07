{{-- Redactor de Gestión de correos: destinatarios con autocompletado, editor (Quill de public/vendor),
     plantillas, «Insertar datos», adjuntos (25 MB en total), cotizaciones, autoguardado y envío. Sin build. --}}
<script>
(function () {
    'use strict';
    // Ventana de confirmación del panel (window.eqConfirm) en lugar de confirm().
    function ask(opts) { return window.eqConfirm ? window.eqConfirm(opts) : Promise.resolve(true); }
    var page = document.querySelector('[data-mx-compose-page]');
    if (!page) return;
    var form = page.querySelector('[data-mx-cform]');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var MAX = parseInt(page.getAttribute('data-max'), 10) || 26214400;
    var files = [];            // archivos nuevos (File)
    var dirty = false, sending = false, saving = false;
    var party = null;
    try { party = JSON.parse((document.querySelector('[data-mx-party-initial]') || {}).textContent || 'null'); } catch (e) {}

    function toast(ok, body) {
        if (window.eqToast) window.eqToast({ type: ok ? 'ok' : 'err', title: ok ? 'Listo' : 'Revisa el correo', body: body, seconds: ok ? 3 : 7 });
        else if (!ok && window.eqAlert) window.eqAlert({ title: 'No se pudo completar', message: body, tone: 'danger' });
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function fmtSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : (b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' B'); }
    function markDirty() { dirty = true; }
    var ICON_X = '<svg class="mx-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

    // ── Editor ──
    var quill = null, editorEl = page.querySelector('[data-mx-editor]');
    if (window.Quill) {
        quill = new Quill(editorEl, {
            theme: 'snow',
            placeholder: 'Escribe tu mensaje…',
            modules: { toolbar: [['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }], [{ color: [] }, { background: [] }], ['link', 'blockquote'], ['clean']] }
        });
        var initial = page.querySelector('[data-mx-initial]');
        if (initial && initial.innerHTML.trim() !== '') quill.clipboard.dangerouslyPasteHTML(0, initial.innerHTML, 'silent');
        quill.on('text-change', function (d, o, src) { if (src === 'user') markDirty(); });
    } else {
        // Respaldo sin Quill: área editable simple.
        editorEl.contentEditable = 'true';
        editorEl.style.minHeight = '240px'; editorEl.style.padding = '12px';
        var ini = page.querySelector('[data-mx-initial]'); if (ini) editorEl.innerHTML = ini.innerHTML;
        editorEl.addEventListener('input', markDirty);
    }
    // HTML del editor apto para correo: listas reales (Quill 2 usa <ol><li data-list>) y párrafos sin margen.
    function editorHtml() {
        var root = quill ? quill.root : editorEl;
        var tmp = document.createElement('div');
        tmp.innerHTML = root.innerHTML;
        tmp.querySelectorAll('.ql-ui').forEach(function (n) { n.remove(); });
        tmp.querySelectorAll('ol').forEach(function (ol) {
            var lis = Array.prototype.slice.call(ol.children);
            if (!lis.some(function (li) { return li.hasAttribute('data-list'); })) return;
            var frag = document.createDocumentFragment(), cur = null, curType = null;
            lis.forEach(function (li) {
                var t = li.getAttribute('data-list') === 'bullet' ? 'ul' : 'ol';
                if (t !== curType) { cur = document.createElement(t); frag.appendChild(cur); curType = t; }
                li.removeAttribute('data-list'); cur.appendChild(li);
            });
            ol.replaceWith(frag);
        });
        tmp.querySelectorAll('p').forEach(function (p) { p.setAttribute('style', 'margin:0;' + (p.getAttribute('style') || '')); });
        var html = tmp.innerHTML.trim();
        return /^(<p[^>]*>(<br>)?<\/p>)*$/.test(html) ? '' : html;
    }
    function insertText(text) {
        if (quill) {
            var r = quill.getSelection(true) || { index: quill.getLength() - 1 };
            quill.insertText(r.index, text, 'user');
            quill.setSelection(r.index + text.length, 0);
        } else {
            editorEl.focus(); document.execCommand('insertText', false, text);
        }
        markDirty();
    }
    function insertHtml(html) {
        if (quill) {
            var r = quill.getSelection(true) || { index: quill.getLength() - 1 };
            quill.clipboard.dangerouslyPasteHTML(r.index, html, 'user');
        } else { editorEl.insertAdjacentHTML('beforeend', html); }
        markDirty();
    }

    // ── Destinatarios (chips + autocompletado agrupado) ──
    var EMAIL_RE = /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]{2,}$/;
    function chipProblem(email) {
        if (/[^\x00-\x7F]/.test(email)) return 'No puede llevar acentos, ñ ni otros caracteres especiales.';
        if (/\s/.test(email)) return 'No puede llevar espacios.';
        if (!EMAIL_RE.test(email)) return 'No es una dirección de correo válida.';
        return null;
    }
    function addChip(box, email, name, type) {
        email = String(email || '').trim().replace(/^mailto:/i, ''); name = String(name || '').trim();
        if (!email) return;
        var field = box.getAttribute('data-mx-recips');
        var exists = Array.prototype.some.call(box.querySelectorAll('.mx-rchip'), function (c) { return c.getAttribute('data-email').toLowerCase() === email.toLowerCase(); });
        if (exists) return;
        var chip = document.createElement('span');
        var bad = chipProblem(email);
        chip.className = 'mx-rchip' + (bad ? ' is-bad' : '') + (type ? ' mx-rchip--' + type : '');
        chip.setAttribute('data-email', email);
        chip.innerHTML = '<span title="' + esc(bad ? email + ': ' + bad : email) + '">' + esc(name || email) + '</span>'
            + '<input type="hidden" name="' + field + '[]" value="' + esc(name ? name + ' <' + email + '>' : email) + '">'
            + '<button type="button" aria-label="Quitar ' + esc(email) + '">' + ICON_X + '</button>';
        box.insertBefore(chip, box.querySelector('input[type=text]'));
        if (bad) showErr(field, 'La dirección «' + email + '» no es válida: ' + bad.charAt(0).toLowerCase() + bad.slice(1));
        markDirty();
    }
    function commitTyped(input) {
        var box = input.closest('[data-mx-recips]');
        var parts = input.value.split(/[;,]+/);
        parts.forEach(function (p) {
            p = p.trim(); if (!p) return;
            var m = p.match(/^(.*)<([^<>]+)>\s*$/);
            if (m) addChip(box, m[2], m[1].replace(/["']/g, '').trim()); else addChip(box, p, '');
        });
        input.value = '';
        closeSugg(box);
    }
    function closeSugg(box) { var s = box.querySelector('.mx-sugg'); if (s) s.remove(); }
    var suggTimer = null;
    function suggest(input, types, onPick) {
        var box = input.parentElement;
        clearTimeout(suggTimer);
        var q = input.value.trim();
        if (q.length < 2) { closeSugg(box); return; }
        suggTimer = setTimeout(function () {
            fetch(page.getAttribute('data-contacts') + '?q=' + encodeURIComponent(q) + (types ? '&types=' + types : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    closeSugg(box);
                    if (input.value.trim() !== q || !j.groups || !j.groups.length) return;
                    var list = document.createElement('div'); list.className = 'mx-sugg';
                    j.groups.forEach(function (g) {
                        var h = document.createElement('div'); h.className = 'mx-sugg-h'; h.textContent = g.label; list.appendChild(h);
                        g.items.forEach(function (it) {
                            var b = document.createElement('button'); b.type = 'button';
                            b.innerHTML = '<b>' + esc(it.name || it.email) + '</b><small>' + esc([it.email, it.company].filter(Boolean).join(' · ')) + '</small>'
                                + (it.bounced ? '<small style="color:#b91c1c;font-weight:600">⚠ Un correo a esta dirección rebotó (no existe o la rechazaron)</small>' : '');
                            b.addEventListener('mousedown', function (e) { e.preventDefault(); onPick(it); closeSugg(box); });
                            list.appendChild(b);
                        });
                    });
                    box.appendChild(list);
                }).catch(function () {});
        }, 200);
    }
    page.querySelectorAll('[data-mx-recips]').forEach(function (box) {
        var input = box.querySelector('input[type=text]');
        box.addEventListener('click', function (e) {
            var x = e.target.closest('.mx-rchip button');
            if (x) { x.closest('.mx-rchip').remove(); markDirty(); hideErr(box.getAttribute('data-mx-recips')); return; }
            if (e.target === box) input.focus();
        });
        input.addEventListener('input', function () {
            if (/[;,]\s*$/.test(input.value)) { commitTyped(input); return; }
            suggest(input, '', function (it) {
                addChip(box, it.email, it.name, it.type);
                input.value = '';
                if (!party && it.id && ['cliente', 'proveedor', 'lead'].indexOf(it.type) !== -1) loadParty(it.type, it.id);
            });
        });
        input.addEventListener('keydown', function (e) {
            if ((e.key === 'Enter' || e.key === 'Tab') && input.value.trim() !== '') {
                var first = box.querySelector('.mx-sugg button');
                e.preventDefault();
                if (first && e.key === 'Enter') first.dispatchEvent(new MouseEvent('mousedown')); else commitTyped(input);
            } else if (e.key === 'Backspace' && input.value === '') {
                var chips = box.querySelectorAll('.mx-rchip'); if (chips.length) { chips[chips.length - 1].remove(); markDirty(); }
            } else if (e.key === 'Escape') closeSugg(box);
        });
        input.addEventListener('blur', function () { setTimeout(function () { if (input.value.trim()) commitTyped(input); closeSugg(box); }, 150); });
        input.addEventListener('paste', function () { setTimeout(function () { if (/[;,\s]/.test(input.value.trim())) commitTyped(input); }, 0); });
    });
    page.querySelectorAll('[data-mx-show]').forEach(function (b) {
        b.addEventListener('click', function () {
            var row = page.querySelector('[data-mx-rrow="' + b.getAttribute('data-mx-show') + '"]');
            row.hidden = false; b.hidden = true; row.querySelector('input[type=text]').focus();
        });
    });
    form.querySelector('[name=subject]').addEventListener('input', markDirty);

    // ── Ficha del cliente / proveedor / prospecto + «Insertar datos» ──
    function renderParty() {
        var card = page.querySelector('[data-mx-partycard]');
        var menu = page.querySelector('[data-mx-insert-menu]');
        if (!party) { card.hidden = true; menu.innerHTML = '<span class="mx-dd-h">Elige primero un cliente, proveedor o prospecto</span>'; return; }
        card.hidden = false;
        var rows = [['Empresa', party.company], ['Correo', party.email], ['Teléfono', party.phone], ['RFC', party.rfc], ['Dirección', party.address]].filter(function (r) { return r[1]; });
        card.innerHTML = '<h3>' + esc(party.type_label) + ' <button type="button" data-mx-party-clear>Quitar</button></h3>'
            + '<p class="mx-card-name">' + (party.url ? '<a href="' + esc(party.url) + '" target="_blank" rel="noopener">' + esc(party.name || party.email) + '</a>' : esc(party.name || party.email)) + '</p>'
            + '<dl class="mx-kv">' + rows.map(function (r) { return '<dt>' + r[0] + '</dt><dd>' + esc(r[1]) + '</dd>'; }).join('') + '</dl>';
        var items = [['Nombre', party.name], ['Empresa', party.company], ['Teléfono', party.phone], ['RFC', party.rfc], ['Dirección', party.address], ['Correo', party.email]].filter(function (r) { return r[1]; });
        menu.innerHTML = '<div class="mx-dd-h">' + esc(party.name || party.email) + '</div>' + items.map(function (r) {
            return '<button type="button" data-mx-ins="' + esc(r[1]) + '"><b style="min-width:70px">' + r[0] + '</b> <span class="mx-muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + esc(r[1]) + '</span></button>';
        }).join('') + (items.length > 1 ? '<hr><button type="button" data-mx-ins-all>Insertar ficha completa</button>' : '');
        loadQuotes('');
    }
    function loadParty(type, id) {
        fetch(page.getAttribute('data-party') + '?type=' + type + '&id=' + id, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; }).then(function (j) { if (j) { party = j; renderParty(); } });
    }
    page.addEventListener('click', function (e) {
        var ins = e.target.closest('[data-mx-ins]');
        if (ins) { insertText(ins.getAttribute('data-mx-ins')); ins.closest('details').open = false; return; }
        if (e.target.closest('[data-mx-ins-all]')) {
            var lines = [party.name, party.company, party.phone ? 'Tel. ' + party.phone : '', party.rfc ? 'RFC: ' + party.rfc : '', party.address].filter(Boolean);
            insertText(lines.join('\n')); e.target.closest('details').open = false; return;
        }
        if (e.target.closest('[data-mx-party-clear]')) { party = null; renderParty(); }
    });
    var pick = page.querySelector('[data-mx-partypick] input');
    if (pick) pick.addEventListener('input', function () {
        suggest(pick, 'cliente,proveedor,lead', function (it) { if (it.id) loadParty(it.type, it.id); pick.value = ''; });
    });
    renderParty();

    // ── Plantillas ──
    var tplSel = page.querySelector('[data-mx-template]');
    if (tplSel) tplSel.addEventListener('change', function () {
        var id = tplSel.value; if (!id) return;
        var url = page.getAttribute('data-template') + '?template_id=' + id + (party ? '&type=' + party.type + '&id=' + party.id : '');
        var q = form.querySelector('input[name="quote_ids[]"]'); if (q) url += '&quote_id=' + q.value;
        fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (j) {
                var subj = form.querySelector('[name=subject]');
                if (j.html) insertHtml(j.html);
                tplSel.value = '';
                if (j.subject && !subj.value.trim()) subj.value = j.subject;
                else if (j.subject && subj.value.trim() !== j.subject) {
                    ask({ title: 'Asunto de la plantilla', message: '¿Reemplazar el asunto actual por el de la plantilla?\n\n«' + j.subject + '»', confirmText: 'Reemplazar', cancelText: 'Dejar el mío' })
                        .then(function (ok) { if (ok) subj.value = j.subject; });
                }
            }).catch(function () { toast(false, 'No se pudo cargar la plantilla.'); });
    });

    // ── Adjuntos ──
    var fileInput = page.querySelector('[data-mx-files]');
    var list = page.querySelector('[data-mx-filelist]');
    function totalBytes() {
        var t = 0;
        files.forEach(function (f) { t += f.size; });
        list.querySelectorAll('[data-keep]').forEach(function (k) { t += parseInt(k.getAttribute('data-size'), 10) || 0; });
        return t;
    }
    function renderTotal() {
        var t = totalBytes(), el = page.querySelector('[data-mx-total]');
        el.textContent = t ? 'Adjuntos: ' + fmtSize(t) + ' de 25 MB' : '';
        el.classList.toggle('is-bad', t > MAX);
        if (t > MAX) showErr('attachments', 'Los adjuntos suman ' + fmtSize(t) + '; el máximo por correo es 25 MB.'); else hideErr('attachments');
    }
    fileInput.addEventListener('change', function () {
        Array.prototype.forEach.call(fileInput.files, function (f) {
            files.push(f);
            var chip = document.createElement('span'); chip.className = 'mx-file'; chip._file = f;
            chip.innerHTML = '<span title="' + esc(f.name) + '">' + esc(f.name) + '</span><small>' + fmtSize(f.size) + '</small><button type="button" aria-label="Quitar ' + esc(f.name) + '">' + ICON_X + '</button>';
            list.appendChild(chip);
        });
        fileInput.value = ''; markDirty(); renderTotal();
    });
    list.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        var chip = b.closest('.mx-file');
        if (chip._file) files = files.filter(function (f) { return f !== chip._file; });
        chip.remove(); markDirty(); renderTotal();
    });
    renderTotal();

    // ── Cotizaciones ──
    var qList = page.querySelector('[data-mx-quote-list]'), qInput = page.querySelector('[data-mx-quote-q]'), qTimer = null;
    function loadQuotes(q) {
        if (!qList) return;
        var cid = party && party.type === 'cliente' ? party.id : '';
        if (!cid && !q) { qList.innerHTML = '<span class="mx-dd-h">Elige un cliente o busca por folio</span>'; return; }
        fetch(page.getAttribute('data-quotes') + '?customer_id=' + cid + '&q=' + encodeURIComponent(q || ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); }).then(function (j) {
                var items = j.items || [];
                qList.innerHTML = items.length ? '' : '<span class="mx-dd-h">' + esc(j.message || 'Sin cotizaciones') + '</span>';
                items.forEach(function (it) {
                    var b = document.createElement('button'); b.type = 'button';
                    b.innerHTML = '<b>' + esc(it.number) + '</b> <span class="mx-muted">' + esc(it.status + ' · ' + it.total + (it.date ? ' · ' + it.date : '')) + '</span>';
                    b.addEventListener('click', function () { addQuote(it); b.closest('details').open = false; });
                    qList.appendChild(b);
                });
            }).catch(function () {});
    }
    function addQuote(it) {
        if (form.querySelector('input[name="quote_ids[]"][value="' + it.id + '"]')) return;
        var chip = document.createElement('span'); chip.className = 'mx-file mx-file--quote';
        chip.innerHTML = '<span>Cotización ' + esc(it.number) + ' (PDF)</span><input type="hidden" name="quote_ids[]" value="' + it.id + '"><button type="button" aria-label="Quitar cotización">' + ICON_X + '</button>';
        list.appendChild(chip); markDirty();
    }
    if (qInput) qInput.addEventListener('input', function () { clearTimeout(qTimer); qTimer = setTimeout(function () { loadQuotes(qInput.value.trim()); }, 250); });

    // ── Cita del original ──
    page.addEventListener('click', function (e) {
        if (e.target.closest('[data-mx-quote-remove]')) {
            var q = page.querySelector('[data-mx-quote]');
            q.querySelector('textarea[name=quoted_html]').value = '';
            q.querySelector('input[name=include_quote]').value = '0';
            q.querySelector('iframe').remove(); e.target.closest('[data-mx-quote-remove]').remove();
            q.querySelector('.mx-quote-h').firstChild.textContent = 'Mensaje original quitado ';
            markDirty();
        }
    });
    page.addEventListener('change', function (e) { if (e.target.matches('[data-mx-include-quote]')) markDirty(); });
    page.querySelectorAll('iframe[data-mx-fit]').forEach(function (f) {
        function fit() { try { var d = f.contentDocument; f.style.height = Math.min(Math.max(d.documentElement.scrollHeight + 4, 40), 600) + 'px'; } catch (e) {} }
        f.addEventListener('load', fit); fit();
    });

    // ── Errores ──
    function showErr(field, msg) { var p = page.querySelector('[data-mx-err="' + field + '"]'); if (p) { p.textContent = msg; p.hidden = false; } }
    function hideErr(field) { var p = page.querySelector('[data-mx-err="' + field + '"]'); if (p) { p.hidden = true; p.textContent = ''; } }
    function clearErrs() { page.querySelectorAll('[data-mx-err]').forEach(function (p) { p.hidden = true; p.textContent = ''; }); }

    // ── Datos del formulario ──
    function payload(withFiles) {
        page.querySelectorAll('[data-mx-recips] input[type=text]').forEach(function (i) { if (i.value.trim()) commitTyped(i); });
        var fd = new FormData(form);
        fd.append('html', editorHtml());
        if (withFiles) files.forEach(function (f) { fd.append('attachments[]', f, f.name); });
        return fd;
    }
    function request(url, fd, method) {
        return fetch(url, { method: method || 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().catch(function () { return { message: r.status === 413 ? 'Los adjuntos pesan demasiado para el servidor.' : 'Error ' + r.status }; }).then(function (j) { j._status = r.status; return j; }); });
    }
    function setStatus(t) { var s = page.querySelector('[data-mx-dstatus]'); if (s) s.textContent = t; }

    // ── Borrador (autoguardado cada 10 s si hubo cambios) ──
    function saveDraft(manual) {
        if (saving || sending || (!dirty && !manual)) return Promise.resolve();
        saving = true; dirty = false;
        setStatus('Guardando borrador…');
        return request(page.getAttribute('data-draft-save'), payload(false)).then(function (j) {
            if (j._status >= 400 || j.ok === false) {
                dirty = true;
                var msg = j.message || 'No se pudo guardar el borrador.';
                if (j.errors) { var k = Object.keys(j.errors)[0]; msg = j.errors[k][0]; }
                setStatus('Borrador sin guardar'); if (manual) toast(false, msg);
                return;
            }
            form.querySelector('[name=draft_id]').value = j.id;
            setStatus(j.message || 'Borrador guardado');
            if (manual) toast(true, 'Borrador guardado.');
        }).catch(function () { dirty = true; setStatus('Sin conexión: borrador sin guardar'); })
          .finally(function () { saving = false; });
    }
    setInterval(function () { saveDraft(false); }, 10000);
    page.querySelector('[data-mx-savedraft]').addEventListener('click', function () { dirty = true; saveDraft(true); });

    page.querySelector('[data-mx-discard]').addEventListener('click', function () {
        var id = form.querySelector('[name=draft_id]').value;
        ask({ title: '¿Descartar este correo?', message: id ? 'También se elimina el borrador guardado.' : 'Se perderá lo que escribiste.', tone: 'danger', confirmText: 'Descartar' }).then(function (ok) {
            if (!ok) return;
            dirty = false; sending = true;
            var go = function () { location.href = page.getAttribute('data-back'); };
            if (!id) return go();
            request(page.getAttribute('data-draft-discard') + '/' + id, new FormData(), 'DELETE').then(go, go);
        });
    });

    // ── Enviar ──
    function send(opts) {
        opts = opts || {};
        if (sending) return;
        clearErrs();
        var fd = payload(true);
        var hasRecip = page.querySelectorAll('[data-mx-recips] .mx-rchip').length > 0;
        if (!hasRecip) { showErr('to', 'Agrega al menos un destinatario en Para.'); toast(false, 'Agrega al menos un destinatario.'); return; }
        var bad = page.querySelector('.mx-rchip.is-bad');
        if (bad) { toast(false, 'Corrige la dirección «' + bad.getAttribute('data-email') + '».'); return; }
        if (totalBytes() > MAX) { renderTotal(); toast(false, 'Los adjuntos pasan de 25 MB.'); return; }
        if (!form.querySelector('[name=subject]').value.trim() && !opts.noSubjectOk) {
            ask({ title: '¿Enviar sin asunto?', message: 'El correo no tiene asunto.', confirmText: 'Enviar así', cancelText: 'Agregar asunto' })
                .then(function (ok) { if (ok) send({ noSubjectOk: true }); else { var s = form.querySelector('[name=subject]'); if (s) s.focus(); } });
            return;
        }
        sending = true;
        var btn = page.querySelector('[data-mx-send]'); btn.disabled = true; var label = btn.innerHTML; btn.textContent = 'Enviando…';
        setStatus('Enviando…');
        request(page.getAttribute('data-send'), fd).then(function (j) {
            if (j._status >= 400 || j.ok === false) {
                var first = null;
                if (j.errors) Object.keys(j.errors).forEach(function (k) {
                    var f = k.split('.')[0]; var msg = j.errors[k][0]; first = first || msg;
                    showErr(page.querySelector('[data-mx-err="' + f + '"]') ? f : 'html', msg);
                });
                toast(false, first || j.message || 'No se pudo enviar.');
                setStatus('');
                sending = false; btn.disabled = false; btn.innerHTML = label;
                return;
            }
            dirty = false;
            toast(true, j.message || 'Correo enviado.');
            location.href = j.redirect || page.getAttribute('data-back');
        }).catch(function () {
            toast(false, 'Sin conexión. El correo no se envió; tu texto sigue aquí.');
            sending = false; btn.disabled = false; btn.innerHTML = label; setStatus('');
        });
    }
    page.querySelector('[data-mx-send]').addEventListener('click', function () { send(); });
    document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); send(); } });

    // Menús desplegables: cerrar al hacer clic fuera.
    document.addEventListener('click', function (e) {
        page.querySelectorAll('details.mx-dd[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
    });
    window.addEventListener('beforeunload', function (e) { if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; } });
    page.querySelector('[data-mx-cback]').addEventListener('click', function (e) {
        if (dirty && !sending) { e.preventDefault(); saveDraft(true).then(function () { dirty = false; location.href = page.getAttribute('data-back'); }); }
    });

    // Enfoque inicial: Para si está vacío; si no, el texto.
    var toInput = page.querySelector('[data-mx-recips="to"] input[type=text]');
    if (!page.querySelector('[data-mx-recips="to"] .mx-rchip')) toInput.focus(); else if (quill) quill.focus();
})();
</script>
