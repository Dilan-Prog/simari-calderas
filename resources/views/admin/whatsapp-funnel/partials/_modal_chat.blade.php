{{-- Modal de chat — se abre al hacer click en una tarjeta del kanban. El
     contenido (hilo de mensajes, datos del panel derecho) se carga vía AJAX
     a GET admin.whatsapp-funnel.messages en JS; este shell solo define la
     estructura estática. Mismo componente base .del-confirm-overlay que el
     resto del admin, con una caja más ancha (.wf-chat-modal-box). --}}
<div id="wfChatModal" class="del-confirm-overlay">
    <div class="del-confirm-box wf-chat-modal-box">
        <div class="wf-chat-modal-header">
            <div class="wf-chat-modal-header-left">
                <span class="wf-chat-avatar" id="wfChatModalAvatar">?</span>
                <div>
                    <h2 class="wf-chat-modal-title" id="wfChatModalName">—</h2>
                    <p class="wf-chat-modal-phone"><span id="wfChatModalPhone"></span> <span class="wf-chat-channel" id="wfChatModalChannel" hidden></span></p>
                </div>
            </div>
            <button type="button" class="table-users-manager-action-btn cancel" id="wfCloseChatModal">✕</button>
        </div>

        <div class="wf-chat-modal-body">
            {{-- Columna izquierda: hilo de mensajes --}}
            <div class="wf-chat-thread-col">
                <div class="wf-chat-thread" id="wfChatThread">
                    <p class="wf-chat-loading">Cargando conversación...</p>
                </div>

                <div class="wf-chat-composer" id="wfChatComposer">
                    <div class="wf-chat-window-notice" id="wfChatWindowNotice" style="display:none;">
                        Ventana de 24h cerrada — solo puedes enviar una plantilla aprobada.
                    </div>
                    {{-- WhatsApp QR desvinculado: el motivo lo manda el servidor (send_blocked_reason). --}}
                    <div class="wf-chat-window-notice" id="wfChatBlockedNotice" style="display:none;"></div>

                    {{-- Archivo adjunto (solo WhatsApp QR): clip, Ctrl+V o arrastrar. Ver script al final. --}}
                    <div class="wf-filechip" id="wfChatFileChip" hidden>
                        <span class="wf-filechip-ic" id="wfChatFileIc" aria-hidden="true">📎</span>
                        <img class="wf-filechip-thumb" id="wfChatFileThumb" alt="" hidden>
                        <span class="wf-filechip-name" id="wfChatFileName"></span>
                        <span class="wf-filechip-size" id="wfChatFileSize"></span>
                        <button type="button" class="wf-filechip-x" id="wfChatFileClear" aria-label="Quitar archivo" title="Quitar archivo">&times;</button>
                    </div>
                    <div class="wf-chat-composer-row" id="wfChatTextRow">
                        <button type="button" class="wf-attach-btn" id="wfChatAttachBtn" title="Adjuntar archivo (imagen, PDF, documento… máx. 16 MB). También puedes pegar una imagen con Ctrl+V o arrastrar el archivo aquí." aria-label="Adjuntar archivo"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg></button>
                        <input type="file" id="wfChatFileInput" hidden accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.dwg">
                        {{-- Menú del clip: archivo del equipo o cotización del cliente (lista: customer_quotes del JSON de mensajes). --}}
                        <div class="wf-attmenu" id="wfChatAttMenu" role="menu" hidden>
                            <div id="wfChatAttMain">
                                <button type="button" class="wf-attmenu-item" role="menuitem" id="wfChatAttLocal"><span aria-hidden="true">📁</span> Archivo de tu equipo</button>
                                <button type="button" class="wf-attmenu-item" role="menuitem" id="wfChatAttQuotes"><span aria-hidden="true">📄</span> Cotización del cliente <small id="wfChatAttQuotesCount"></small></button>
                            </div>
                            <div id="wfChatAttQuoteList" hidden>
                                <div class="wf-attmenu-head"><button type="button" class="wf-attmenu-back" id="wfChatAttBack" aria-label="Volver" title="Volver">‹</button> Cotizaciones del cliente</div>
                                <div id="wfChatAttQuoteItems"></div>
                            </div>
                        </div>
                        <textarea id="wfChatTextInput" class="wf-chat-textarea" rows="2" placeholder="Escribe un mensaje..."></textarea>
                        <button type="button" class="button-primary size-adjustment" id="wfChatSendTextBtn">Enviar</button>
                    </div>

                    <div class="wf-chat-composer-row" id="wfChatTemplateRow" style="display:none;">
                        <select id="wfChatTemplateSelect" class="wf-filter-select"></select>
                        <button type="button" class="button-primary size-adjustment" id="wfChatSendTemplateBtn">Enviar plantilla</button>
                    </div>
                </div>
            </div>

            {{-- Columna derecha: panel de datos/acciones --}}
            <div class="wf-chat-panel-col">
                <div class="wf-chat-panel-section">
                    <h3 class="wf-chat-panel-title">Datos del chat</h3>
                    <p class="wf-chat-panel-row"><strong>Teléfono:</strong> <span id="wfPanelPhone">—</span></p>
                    <p class="wf-chat-panel-row"><strong>Cliente:</strong> <span id="wfPanelCustomer">Sin cliente vinculado</span></p>
                </div>

                <div class="wf-chat-panel-section">
                    <h3 class="wf-chat-panel-title">Agente asignado</h3>
                    <select id="wfPanelAgentSelect" class="wf-filter-select"></select>
                    <button type="button" class="button-secondary size-adjustment wf-panel-btn" id="wfPanelReassignBtn">
                        Reasignar agente
                    </button>
                </div>

                <div class="wf-chat-panel-section" id="wfPanelDealSection">
                    <h3 class="wf-chat-panel-title">Negocio</h3>
                    <p class="wf-chat-panel-row" id="wfPanelDealLinked" style="display:none;">
                        Vinculado a <a href="#" id="wfPanelDealLink" target="_blank">un negocio existente</a>.
                    </p>
                    <button type="button" class="button-primary size-adjustment wf-panel-btn" id="wfPanelCreateDealBtn">
                        Crear negocio
                    </button>
                </div>

                <div class="wf-chat-panel-section">
                    <button type="button" class="button-secondary size-adjustment wf-panel-btn" disabled
                        title="Próximamente">
                        Ver en la bandeja
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Mini-modal "Crear negocio" — se abre encima del modal de chat cuando se
     pulsa el botón del panel derecho. Reutiliza el mismo shell de modal. --}}
<div id="wfCreateDealModal" class="del-confirm-overlay">
    <div class="del-confirm-box ap-modal-box">
        <div class="ap-modal-header">
            <div class="ap-modal-header-text">
                <h2 class="del-confirm-title">Crear negocio</h2>
                <p class="del-confirm-desc">Se creará un negocio real en el pipeline de Negocios, prellenado con los datos de este chat.</p>
            </div>
            <button type="button" class="table-users-manager-action-btn cancel" id="wfCloseCreateDealModal">✕</button>
        </div>

        <div id="wfCreateDealErrors" class="ap-modal-errors" style="display:none;"></div>

        <form class="ap-modal-body" id="wfCreateDealForm">
            <div class="ap-field-group">
                <label class="supliers-manager-slider-label">Nombre del negocio <span style="color:red">*</span></label>
                <input type="text" class="users-manager-input" id="wfDealName" maxlength="255">
            </div>
            <div class="ap-field-grid" style="margin-top:12px;">
                <div class="ap-field-group">
                    <label class="supliers-manager-slider-label">Pipeline <span style="color:red">*</span></label>
                    <select id="wfDealPipelineSelect" class="wf-filter-select"></select>
                </div>
                <div class="ap-field-group">
                    <label class="supliers-manager-slider-label">Monto estimado</label>
                    <input type="number" step="0.01" min="0" class="users-manager-input" id="wfDealAmount">
                </div>
            </div>
            <div class="ap-modal-footer">
                <button type="button" class="button-secondary size-adjustment" id="wfCancelCreateDealModal">Cancelar</button>
                <button type="submit" class="button-primary size-adjustment">Crear negocio</button>
            </div>
        </form>
    </div>
</div>

<style>
    .wf-attach-btn{display:none;align-items:center;justify-content:center;width:38px;height:38px;flex:0 0 auto;border:1px solid var(--border-header-footer-color,#e5e7eb);border-radius:8px;background:#fff;color:#6b7280;cursor:pointer}
    #wfChatModal:has(.wf-chat-channel.is-qr) .wf-attach-btn{display:inline-flex}
    .wf-attach-btn:hover,.wf-attach-btn.is-on{border-color:#ff6213;color:#ff6213}
    .wf-filechip{display:flex;align-items:center;gap:8px;margin:0 0 8px;padding:6px 10px;border:1px solid var(--border-header-footer-color,#e5e7eb);border-radius:10px;background:#f8fafc;font-size:12.5px}
    .wf-filechip[hidden],.wf-filechip-thumb[hidden],.wf-filechip-ic[hidden]{display:none}
    .wf-filechip-thumb{width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb}
    .wf-filechip-name{text-align:left;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;flex:1}
    .wf-filechip-size{color:#6b7280;white-space:nowrap}
    .wf-filechip-x{border:0;background:none;font-size:18px;line-height:1;cursor:pointer;color:#6b7280}
    #wfChatComposer.is-drop{outline:2px dashed #ff6213;outline-offset:-4px;background:#fff7f2}
    #wfChatTextRow{position:relative}
    .wf-attmenu{position:absolute;left:0;bottom:100%;margin-bottom:6px;width:min(360px,100%);max-height:320px;overflow:auto;padding:6px;background:#fff;border:1px solid var(--border-header-footer-color,#e5e7eb);border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.14);z-index:20;text-align:left}
    .wf-attmenu[hidden],.wf-attmenu [hidden]{display:none}
    .wf-attmenu-item,.wf-quote{display:flex;align-items:center;gap:8px;width:100%;padding:8px 10px;border:0;border-radius:8px;background:none;color:#111827;font:inherit;font-size:13px;text-align:left;cursor:pointer}
    .wf-attmenu-item:hover,.wf-quote:hover,.wf-attmenu-item:focus-visible,.wf-quote:focus-visible{background:#fff1e8;outline:none}
    .wf-attmenu-item small{margin-left:auto;color:#6b7280}
    .wf-attmenu-head{display:flex;align-items:center;gap:6px;padding:4px 6px 6px;font-size:12px;font-weight:700;color:#6b7280}
    .wf-attmenu-back{border:0;background:none;cursor:pointer;font-size:15px;line-height:1;color:inherit;padding:2px 4px;border-radius:6px}
    .wf-quote{flex-direction:column;align-items:stretch;gap:2px}
    .wf-quote-top{display:flex;justify-content:space-between;gap:8px}
    .wf-quote-top span,.wf-quote-sub{font-size:11.5px;color:#6b7280}
    .wf-quote-deal{font-size:11.5px;color:#c2410c;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .wf-attmenu-empty{margin:0;padding:8px 10px;font-size:12.5px;color:#6b7280}
</style>
<script>
/* Envío de archivos desde el modal de chat del Embudo (solo WhatsApp QR).
   El bundle (whatsapp-funnel-board.js) maneja el texto; aquí solo se
   intercepta el botón Enviar cuando hay un archivo elegido y se manda como
   multipart al mismo endpoint (send-message acepta "file"). */
(function () {
    if (window.__wfChatFile) return; window.__wfChatFile = true;
    var MAX = 16 * 1024 * 1024;
    var modal = document.getElementById('wfChatModal');
    var board = document.getElementById('wfBoard');
    if (!modal || !board) return;
    var input = document.getElementById('wfChatFileInput');
    var chip = document.getElementById('wfChatFileChip');
    var thumb = document.getElementById('wfChatFileThumb');
    var ic = document.getElementById('wfChatFileIc');
    var attach = document.getElementById('wfChatAttachBtn');
    var ta = document.getElementById('wfChatTextInput');
    var sendBtn = document.getElementById('wfChatSendTextBtn');
    var composer = document.getElementById('wfChatComposer');
    var msgTpl = board.dataset.messagesUrlTemplate || '';
    var sendTpl = board.dataset.sendMessageUrlTemplate || '';
    var convId = null;

    // La conversación abierta vive dentro del bundle: se toma de la URL con la que carga el hilo.
    if (msgTpl && window.fetch) {
        var parts = msgTpl.split('__CONV_ID__');
        var esc = function (t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); };
        var re = new RegExp(esc(parts[0].replace(/^https?:\/\/[^/]+/, '')) + '(\\d+)' + esc(parts[1] || '') + '(?:[?#]|$)');
        var origFetch = window.fetch;
        window.fetch = function (url) {
            var m = null;
            try { m = String(url && url.url ? url.url : url).match(re); if (m) { if (convId !== m[1]) clearQuote(); convId = m[1]; } } catch (e) {}
            var p = origFetch.apply(this, arguments);
            if (m) {
                var id = m[1];
                // Cotizaciones del cliente para el menú del clip (vienen en el mismo JSON del hilo).
                p.then(function (r) {
                    if (r && r.ok) r.clone().json().then(function (d) { if (convId === id) renderQuotes((d && d.customer_quotes) || [], !!(d && d.quotes_customer_id)); }).catch(function () {});
                }).catch(function () {});
            }
            return p;
        };
    }

    function isQr() { var c = document.getElementById('wfChatModalChannel'); return !!(c && c.classList.contains('is-qr')); }
    function fmt(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
    function current() { return input.files && input.files[0]; }
    var quote = null; // {id, name}: cotización elegida en el menú del clip
    var menu = document.getElementById('wfChatAttMenu');
    var menuMain = document.getElementById('wfChatAttMain');
    var menuList = document.getElementById('wfChatAttQuoteList');
    var quoteItems = document.getElementById('wfChatAttQuoteItems');
    function clearQuote() { if (quote) { quote = null; if (typeof refresh === 'function') refresh(); } }
    function renderQuotes(list, hasCustomer) {
        quoteItems.innerHTML = '';
        document.getElementById('wfChatAttQuotesCount').textContent = list.length ? list.length + ' ›' : '›';
        if (!list.length) {
            var p = document.createElement('p');
            p.className = 'wf-attmenu-empty';
            p.textContent = hasCustomer ? 'El cliente todavía no tiene cotizaciones.' : 'Esta conversación no tiene un cliente vinculado, así que no hay cotizaciones que mandar.';
            quoteItems.appendChild(p);
            return;
        }
        list.forEach(function (q) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'wf-quote'; b.setAttribute('role', 'menuitem');
            b.setAttribute('data-quote-id', q.id);
            var top = document.createElement('span'); top.className = 'wf-quote-top';
            var num = document.createElement('b'); num.textContent = q.number;
            var st = document.createElement('span'); st.textContent = q.status_label || '';
            top.appendChild(num); top.appendChild(st); b.appendChild(top);
            if (q.deal_label) { var dl = document.createElement('span'); dl.className = 'wf-quote-deal'; dl.textContent = 'Negocio ' + q.deal_label; b.appendChild(dl); }
            var sub = document.createElement('span'); sub.className = 'wf-quote-sub'; sub.textContent = q.total_label || ''; b.appendChild(sub);
            b.addEventListener('click', function () {
                input.value = '';
                quote = { id: q.id, name: q.file_name || (q.number + '.pdf') };
                closeMenu(); refresh(); ta.focus();
            });
            quoteItems.appendChild(b);
        });
    }
    function showList(on) {
        menuMain.hidden = on; menuList.hidden = !on;
        var first = on ? (quoteItems.querySelector('button') || document.getElementById('wfChatAttBack')) : document.getElementById('wfChatAttLocal');
        if (first) first.focus();
    }
    function closeMenu() { menu.hidden = true; }
    function warn(msg) { (window.eqAlert || window.alert)(msg); }

    function refresh() {
        var f = current();
        if (f) quote = null; // un archivo reemplaza a la cotización elegida
        chip.hidden = !(f || quote);
        attach.classList.toggle('is-on', !!(f || quote));
        thumb.hidden = true; thumb.removeAttribute('src'); ic.hidden = false;
        if (!f && quote) {
            document.getElementById('wfChatFileName').textContent = quote.name;
            document.getElementById('wfChatFileSize').textContent = 'Cotización del cliente (PDF)';
            ta.placeholder = 'Agrega un comentario (opcional)…';
            return;
        }
        if (!f) { ta.placeholder = 'Escribe un mensaje...'; return; }
        document.getElementById('wfChatFileName').textContent = f.name;
        document.getElementById('wfChatFileSize').textContent = fmt(f.size);
        ta.placeholder = 'Agrega un comentario (opcional)…';
        if (/^image\//.test(f.type) && window.FileReader) {
            // data: URL (la CSP no permite blob: en img-src).
            var r = new FileReader();
            r.onload = function () { if (current() === f) { thumb.src = r.result; thumb.hidden = false; ic.hidden = true; } };
            r.readAsDataURL(f);
        }
    }
    function clear() { input.value = ''; quote = null; refresh(); }
    function setFile(f) {
        if (!f) return;
        if (f.size > MAX) { warn('El archivo pesa ' + fmt(f.size) + '. WhatsApp permite hasta 16 MB.'); return; }
        if (!f.name || f.name === 'image.png' || f.name === 'blob') {
            var d = new Date(), p = function (n) { return String(n).padStart(2, '0'); };
            var ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            f = new File([f], 'imagen-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + ext, { type: f.type });
        }
        try { var dt = new DataTransfer(); dt.items.add(f); input.files = dt.files; } catch (e) { warn('Tu navegador no permite adjuntar así; usa el clip.'); return; }
        refresh();
    }

    attach.addEventListener('click', function (e) {
        e.stopPropagation();
        var open = menu.hidden;
        menu.hidden = !open;
        if (open) showList(false);
    });
    document.getElementById('wfChatAttLocal').addEventListener('click', function () { closeMenu(); input.click(); });
    document.getElementById('wfChatAttQuotes').addEventListener('click', function () { showList(true); });
    document.getElementById('wfChatAttBack').addEventListener('click', function () { showList(false); });
    document.addEventListener('click', function (e) { if (!menu.hidden && !menu.contains(e.target) && e.target !== attach) closeMenu(); });
    menu.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); closeMenu(); attach.focus(); } });
    document.getElementById('wfChatFileClear').addEventListener('click', clear);
    input.addEventListener('change', function () {
        var f = current();
        if (f && f.size > MAX) { warn('El archivo pesa ' + fmt(f.size) + '. WhatsApp permite hasta 16 MB.'); clear(); return; }
        refresh();
    });
    ta.addEventListener('paste', function (e) {
        if (!isQr() || !e.clipboardData) return;
        var items = e.clipboardData.items || [];
        for (var i = 0; i < items.length; i++) {
            if (items[i].kind === 'file') { var f = items[i].getAsFile(); if (f) { e.preventDefault(); setFile(f); return; } }
        }
    });
    composer.addEventListener('dragover', function (e) {
        if (!isQr() || !e.dataTransfer || [].indexOf.call(e.dataTransfer.types || [], 'Files') < 0) return;
        e.preventDefault(); composer.classList.add('is-drop');
    });
    composer.addEventListener('dragleave', function (e) { if (!composer.contains(e.relatedTarget)) composer.classList.remove('is-drop'); });
    composer.addEventListener('drop', function (e) {
        composer.classList.remove('is-drop');
        if (!isQr() || !e.dataTransfer || !e.dataTransfer.files.length) return;
        e.preventDefault(); setFile(e.dataTransfer.files[0]);
    });

    // Al cerrar/cambiar de chat no se arrastra el archivo a otra conversación.
    new MutationObserver(function () { if (!modal.classList.contains('active') && (current() || quote || !menu.hidden)) { closeMenu(); clear(); } })
        .observe(modal, { attributes: true, attributeFilter: ['class', 'style'] });

    sendBtn.addEventListener('click', function (e) {
        var f = current(), q = quote;
        if (!f && !q) return; // texto normal: lo maneja el bundle
        e.preventDefault(); e.stopImmediatePropagation();
        if (!convId || !sendTpl) { warn('Abre de nuevo la conversación e intenta otra vez.'); return; }
        if (!isQr()) { warn('Por ahora los archivos solo se pueden enviar por WhatsApp QR.'); return; }
        var fd = new FormData();
        fd.append('type', 'text');
        fd.append('text', (ta.value || '').trim());
        if (f) fd.append('file', f); else fd.append('quote_id', q.id);
        var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var label = sendBtn.textContent;
        sendBtn.disabled = true; sendBtn.textContent = 'Enviando…';
        var id = convId;
        fetch(sendTpl.replace('__CONV_ID__', id), {
            method: 'POST', body: fd,
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { return { ok: r.ok, status: r.status, body: b }; }); })
        .then(function (res) {
            if (!res.ok) {
                var m = res.body && res.body.message;
                if (res.status === 413) m = 'El archivo es demasiado grande para el servidor.';
                warn(m || 'No se pudo enviar el archivo.');
                return;
            }
            var caption = (ta.value || '').trim(), name = f ? f.name : q.name;
            ta.value = ''; clear();
            // Recargar el hilo con el mismo flujo del bundle (click en la tarjeta);
            // si la tarjeta abre la ficha del lead, se agrega la burbuja aquí.
            var card = board.querySelector('.wf2-card[data-conv-id="' + id + '"]');
            if (card && !card.getAttribute('data-open-url')) { card.click(); return; }
            var thread = document.getElementById('wfChatThread');
            if (thread) {
                [].forEach.call(thread.querySelectorAll('.wf-chat-loading'), function (n) { n.remove(); });
                var b = document.createElement('div');
                b.className = 'wf-bubble wf-bubble-out';
                b.textContent = '📎 ' + name + (caption ? ' — ' + caption : '');
                var meta = document.createElement('span');
                meta.className = 'wf-bubble-meta'; meta.textContent = 'Enviado';
                b.appendChild(meta); thread.appendChild(b); thread.scrollTop = thread.scrollHeight;
            }
        })
        .catch(function (err) { console.error(err); warn('Error de red al enviar el archivo.'); })
        .finally(function () { sendBtn.disabled = false; sendBtn.textContent = label; });
    }, true);
})();
</script>
