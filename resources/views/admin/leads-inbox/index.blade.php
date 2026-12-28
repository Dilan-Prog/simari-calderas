@extends('admin.layouts.master')
@section('title')
    {{ ($inbox ?? 'entrada') === 'correo' ? 'Inbox de correo' : 'Inbox de entrada' }} - Admin
@endsection
@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700;800&display=swap">
    @vite(['resources/css/admin/pages/erp-core.css', 'resources/css/admin/pages/erp-crm.css'])
    <style>
        /* Cambio entre Inbox de entrada e Inbox de correo (mismo estilo que el selector Bandeja/Embudo). */
        .lw-inboxes { display: inline-flex; background: var(--erp-neu-bg); border-radius: 8px; padding: 3px; gap: 2px; }
        .lw-inboxes a { display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; border-radius: 6px; font-size: 13px; font-weight: 700; color: var(--erp-text); text-decoration: none; }
        .lw-inboxes a.is-on { background: var(--erp-accent); color: #fff; }
        .lw-inboxes a b { min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: var(--erp-acc, #c81e1e); color: #fff; font-size: 11px; line-height: 18px; text-align: center; }
        .lw-inboxes a.is-on b { background: #fff; color: var(--erp-accent-dark, #c4480a); }
        /* Historial citado / aviso legal de un correo, plegado bajo el mensaje. */
        .lw-bubble-b a { color: inherit; text-decoration: underline; word-break: break-all; }
        .lw-more { margin-top: 8px; border-top: 1px dashed rgba(0,0,0,.14); padding-top: 6px; }
        .lw-more > summary { cursor: pointer; font-size: 12px; font-weight: 700; color: var(--erp-muted, #6b7280); list-style: none; }
        .lw-more > summary::-webkit-details-marker { display: none; }
        .lw-more > summary::before { content: '▸ '; }
        .lw-more[open] > summary::before { content: '▾ '; }
        .lw-more-b { margin-top: 6px; font-size: 12px; color: var(--erp-muted, #6b7280); max-height: 340px; overflow: auto; }
        /* Cerrar / reabrir conversación (encabezado de la conversación). */
        .lw-actions form { display: contents; }
        .lw-actions .lw-ic--close { color: #64748b; }
        .lw-actions .lw-close-btn:hover { border-color: var(--erp-ink); }
        .lw-actions .lw-reopen-btn .lw-ic { color: var(--lw-ok-solid, #1f9d55); }
        /* Etiquetas del lead en la lista + filtro por etiqueta (x-erp.tag-chips / tag-picker). */
        .lw-from-cust { font-size: 10.5px; font-weight: 700; color: #6b7280; white-space: nowrap; }
        .lw-cust-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 8px; }
        .lw-cust-tags + .tp .tp-empty { display: none; }
        .lw-auds { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; font-size: 13px; }
        .lw-auds li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 8px; }
        .lw-auds a { font-weight: 600; color: inherit; overflow-wrap: anywhere; }
        .lw-row-tags { display: flex; margin-top: 3px; overflow: hidden; flex-wrap: nowrap; }
        .lw-chips .lw-tag-filter { appearance: none; -webkit-appearance: none; border: 0; max-width: 170px; padding-right: 22px; cursor: pointer; text-overflow: ellipsis;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='3'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 8px center; }
        .lw-closed-tag { display: inline-flex; align-items: center; height: 20px; padding: 0 7px; border-radius: 5px; font-size: 11px; font-weight: 700; background: var(--erp-neu-bg); color: var(--erp-neu, #64748b); white-space: nowrap; }
        .lw-conv-closed { display: flex; align-items: center; gap: 8px; margin: 0 16px; padding: 8px 12px; border-radius: 9px; background: var(--erp-neu-bg); color: var(--erp-muted, #6b7280); font-size: 12.5px; }
        .lw-conv-closed b { color: var(--erp-ink); }
    .lw-mail-files{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 2px}
.lw-mail-file{display:inline-flex;align-items:center;gap:6px;max-width:100%;padding:5px 9px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;color:#111827;font-size:12px;text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lw-mail-file:hover{border-color:#ff6213;color:#c2410c}
.lw-mail-file small{color:#6b7280}
.lw-mail-file.is-off{opacity:.6;cursor:default}
.lw-input-row{flex-wrap:wrap}
.lw-wa-filechip{order:-1;flex-basis:100%;display:flex;align-items:center;gap:8px;margin:0 0 6px;padding:6px 10px;border:1px solid var(--erp-line,#e5e7eb);border-radius:10px;background:var(--erp-surface-2,#f8fafc);font-size:12.5px;max-width:100%}
.lw-wa-filechip[hidden]{display:none}
.erp-btn.lw-delete-btn{color:#b91c1c}.erp-btn.lw-delete-btn:hover{border-color:#b91c1c;color:#b91c1c;background:#fef2f2}
.lw-wa-filechip-thumb{width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--erp-line,#e5e7eb)}
.lw-wa-filechip-thumb[hidden]{display:none}
[data-wa-form].is-drop .lw-box{outline:2px dashed var(--erp-accent,#f97316);outline-offset:2px}
.lw-wa-filechip-name{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;flex:1}
.lw-wa-filechip-size{color:var(--erp-muted,#6b7280);white-space:nowrap}
.lw-wa-filechip-x{border:0;background:none;font-size:18px;line-height:1;cursor:pointer;color:var(--erp-muted,#6b7280)}
.lw-attach-btn.is-on{color:var(--erp-accent,#f97316)}
/* Clip de WhatsApp QR: menú «Archivo de tu equipo» / «Cotización del cliente». */
.lw-wa-attmenu{position:absolute;left:0;bottom:100%;margin-bottom:6px;width:min(360px,100%);max-height:340px;overflow:auto;padding:6px;background:var(--erp-surface,#fff);border:1px solid var(--erp-line,#e5e7eb);border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.12);z-index:6}
.lw-wa-attmenu[hidden],.lw-wa-attmenu [hidden]{display:none}
.lw-wa-attmenu-item,.lw-wa-quote{display:flex;align-items:center;gap:8px;width:100%;padding:8px 10px;border:0;border-radius:8px;background:none;color:var(--erp-ink,#111827);font:inherit;font-size:13px;text-align:left;cursor:pointer}
.lw-wa-attmenu-item:hover,.lw-wa-quote:hover,.lw-wa-attmenu-item:focus-visible,.lw-wa-quote:focus-visible{background:var(--erp-accent-soft,#fff1e8);outline:none}
.lw-wa-attmenu-item small{margin-left:auto;color:var(--erp-muted,#6b7280)}
.lw-wa-attmenu-head{display:flex;align-items:center;gap:6px;padding:4px 6px 6px;font-size:12px;font-weight:700;color:var(--erp-muted,#6b7280)}
.lw-wa-attmenu-back{border:0;background:none;cursor:pointer;font-size:15px;line-height:1;color:inherit;padding:2px 4px;border-radius:6px}
.lw-wa-quote{flex-direction:column;align-items:stretch;gap:2px}
.lw-wa-quote-top{display:flex;justify-content:space-between;gap:8px}
.lw-wa-quote-top b{font-weight:700}
.lw-wa-quote-top span,.lw-wa-quote-sub{font-size:11.5px;color:var(--erp-muted,#6b7280)}
.lw-wa-quote-deal{font-size:11.5px;color:var(--erp-accent,#c2410c);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lw-wa-attmenu-empty{margin:0;padding:8px 10px;font-size:12.5px;color:var(--erp-muted,#6b7280)}
</style>
@endpush
@push('scripts')
    @vite(['resources/js/admin/erp-crm.js', 'resources/js/admin/hot-highlight.js'])
    <script>
        /* La actualizacion en vivo reemplaza la conversacion: se recuerda que historiales estaban abiertos. */
        (function () {
            if (window.__lwMoreOpen) return;
            var open = window.__lwMoreOpen = new Set();
            document.addEventListener('toggle', function (e) {
                var d = e.target;
                if (d && d.matches && d.matches('details[data-lw-more]')) {
                    if (d.open) open.add(d.getAttribute('data-lw-more')); else open.delete(d.getAttribute('data-lw-more'));
                }
            }, true);
            new MutationObserver(function () {
                document.querySelectorAll('details[data-lw-more]').forEach(function (d) {
                    if (open.has(d.getAttribute('data-lw-more')) && !d.open) d.open = true;
                });
            }).observe(document.body, { childList: true, subtree: true });
        })();
    </script>
@endpush
@push('scripts')
    <script>
        /* WhatsApp QR: adjuntar archivo. Delegado en document porque al cambiar de lead la
           conversación se reemplaza (innerHTML) y los scripts de adentro no se vuelven a ejecutar. */
        (function () {
            if (window.__lwWaFile) return;
            window.__lwWaFile = true;
            var MAX = 16 * 1024 * 1024;
            function fmt(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
            function refresh(form) {
                var input = form.querySelector('[data-wa-file]'), chip = form.querySelector('[data-wa-filechip]');
                var btn = form.querySelector('[data-wa-attach]'), ta = form.querySelector('textarea[data-lw-text]');
                var f = input && input.files && input.files[0];
                // Cotización del cliente (menú del clip): va en el mismo chip; un archivo la reemplaza.
                var q = form.querySelector('[data-wa-quote-id]');
                if (f && q) { q.value = ''; }
                var qName = q && q.value ? (q.dataset.name || 'Cotización.pdf') : '';
                if (chip) chip.hidden = !(f || qName);
                if (btn) btn.classList.toggle('is-on', !!(f || qName));
                if (f) { form.querySelector('[data-wa-filename]').textContent = f.name; form.querySelector('[data-wa-filesize]').textContent = fmt(f.size); }
                else if (qName) { form.querySelector('[data-wa-filename]').textContent = qName; form.querySelector('[data-wa-filesize]').textContent = 'Cotización del cliente (PDF)'; }
                var thumb = form.querySelector('[data-wa-filethumb]');
                if (thumb) {
                    // data: (FileReader) y no blob:, que la CSP del panel no permite en img-src.
                    var isImg = f && /^image\/(png|jpe?g|gif|webp)$/.test(f.type);
                    thumb.hidden = !isImg;
                    thumb.removeAttribute('src');
                    form.querySelector('.lw-wa-filechip-ic').hidden = !!isImg;
                    if (isImg) {
                        var rd = new FileReader();
                        rd.onload = function () { if (input.files[0] === f) thumb.src = rd.result; };
                        rd.readAsDataURL(f);
                    }
                }
                if (ta) {
                    if (!ta.dataset.ph) ta.dataset.ph = ta.getAttribute('placeholder') || '';
                    ta.setAttribute('placeholder', f ? 'Texto que acompaña al archivo (opcional)…' : (qName ? 'Texto que acompaña a la cotización (opcional)…' : ta.dataset.ph));
                }
            }
            /* Pone un archivo (pegado o arrastrado) en el input del formulario. */
            function setFile(form, file) {
                var input = form && form.querySelector('[data-wa-file]');
                if (!input || !file) return false;
                if (file.size > MAX) {
                    var msg = 'WhatsApp permite archivos de hasta 16 MB. Este pesa ' + fmt(file.size) + '.';
                    if (window.eqAlert) window.eqAlert({ title: 'Archivo muy grande', message: msg, tone: 'danger' }); else alert(msg);
                    return true;
                }
                if (!file.name || file.name === 'image.png') {
                    var d = new Date(), pad = function (n) { return String(n).padStart(2, '0'); };
                    var ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                    file = new File([file], 'imagen-' + d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate()) + '-' + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds()) + '.' + ext, { type: file.type });
                }
                var dt = new DataTransfer();
                dt.items.add(file);
                input.files = dt.files;
                refresh(form);
                return true;
            }
            /* Ctrl+V de una imagen (captura de pantalla, imagen copiada) en el cuadro de WhatsApp. */
            document.addEventListener('paste', function (e) {
                var ta = e.target;
                var form = ta && ta.closest && ta.closest('[data-wa-form]');
                if (!form || !form.querySelector('[data-wa-file]') || !e.clipboardData) return;
                var items = Array.prototype.slice.call(e.clipboardData.items || []);
                var it = items.find(function (i) { return i.kind === 'file'; });
                if (!it) return; // texto normal: se pega como siempre
                var file = it.getAsFile();
                if (file && setFile(form, file)) e.preventDefault();
            });
            /* Arrastrar y soltar un archivo sobre el cuadro de WhatsApp. */
            ['dragover', 'dragleave', 'drop'].forEach(function (type) {
                document.addEventListener(type, function (e) {
                    var form = e.target && e.target.closest && e.target.closest('[data-wa-form]');
                    if (!form || !form.querySelector('[data-wa-file]')) return;
                    var hasFiles = e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1;
                    if (!hasFiles) return;
                    e.preventDefault();
                    form.classList.toggle('is-drop', type === 'dragover');
                    if (type === 'drop' && e.dataTransfer.files[0]) setFile(form, e.dataTransfer.files[0]);
                });
            });
            /* Menú del clip: «Archivo de tu equipo» / «Cotización del cliente» (lista ya renderizada en la ficha). */
            function menuOf(form) { return form && form.querySelector('[data-wa-attmenu]'); }
            function showQuotes(menu, on) {
                menu.querySelector('[data-wa-attmenu-main]').hidden = on;
                menu.querySelector('[data-wa-attmenu-quotes]').hidden = !on;
                var first = menu.querySelector(on ? '[data-wa-quote], [data-wa-att-back]' : '[data-wa-att-local]');
                if (first) first.focus();
            }
            function closeMenus(except) {
                document.querySelectorAll('[data-wa-attmenu]').forEach(function (m) { if (m !== except) m.hidden = true; });
            }
            document.addEventListener('click', function (e) {
                var t = e.target, form;
                var a = t.closest && t.closest('[data-wa-attach]');
                if (a) {
                    form = a.closest('form');
                    var menu = menuOf(form);
                    if (!menu) { var inp = form.querySelector('[data-wa-file]'); if (inp) inp.click(); return; }
                    var open = menu.hidden;
                    closeMenus(menu);
                    menu.hidden = !open;
                    if (open) showQuotes(menu, false);
                    return;
                }
                if (t.closest && t.closest('[data-wa-att-local]')) {
                    form = t.closest('form'); closeMenus();
                    var fi = form.querySelector('[data-wa-file]'); if (fi) fi.click();
                    return;
                }
                if (t.closest && t.closest('[data-wa-att-quotes]')) { showQuotes(t.closest('[data-wa-attmenu]'), true); return; }
                if (t.closest && t.closest('[data-wa-att-back]')) { showQuotes(t.closest('[data-wa-attmenu]'), false); return; }
                var pick = t.closest && t.closest('[data-wa-quote]');
                if (pick) {
                    form = pick.closest('form');
                    var q = form.querySelector('[data-wa-quote-id]');
                    var fin = form.querySelector('[data-wa-file]');
                    if (fin) fin.value = '';
                    if (q) { q.value = pick.getAttribute('data-wa-quote'); q.dataset.name = pick.getAttribute('data-wa-quote-name') || ''; }
                    closeMenus(); refresh(form);
                    var txt = form.querySelector('textarea[data-lw-text]'); if (txt && !txt.disabled) txt.focus();
                    return;
                }
                if (!(t.closest && t.closest('[data-wa-attmenu]'))) closeMenus();
                var x = t.closest && t.closest('[data-wa-fileclear]');
                if (x) {
                    form = x.closest('form');
                    form.querySelector('[data-wa-file]').value = '';
                    var qq = form.querySelector('[data-wa-quote-id]'); if (qq) qq.value = '';
                    refresh(form);
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                var open = document.querySelector('[data-wa-attmenu]:not([hidden])');
                if (!open) return;
                closeMenus();
                var b = open.closest('form') && open.closest('form').querySelector('[data-wa-attach]');
                if (b) b.focus();
            });
            document.addEventListener('change', function (e) {
                var input = e.target;
                if (!input.matches || !input.matches('[data-wa-file]')) return;
                var f = input.files && input.files[0];
                if (f && f.size > MAX) {
                    input.value = '';
                    var msg = 'WhatsApp permite archivos de hasta 16 MB. Este pesa ' + fmt(f.size) + '.';
                    if (window.eqAlert) window.eqAlert({ title: 'Archivo muy grande', message: msg, tone: 'danger' }); else alert(msg);
                }
                refresh(input.closest('form'));
            });
            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form.matches || !form.matches('[data-wa-form]')) return;
                var input = form.querySelector('[data-wa-file]'), q = form.querySelector('[data-wa-quote-id]');
                if ((input && input.files && input.files[0]) || (q && q.value)) {
                    form.querySelectorAll('.lw-send--wa').forEach(function (b) { b.disabled = true; b.style.opacity = '.6'; });
                }
            });
        })();
    </script>
@endpush
@section('content')
    @php
        $isBoard = ($view ?? 'bandeja') === 'embudo';
        $inbox = $inbox ?? 'entrada';
        $isMailInbox = $inbox === 'correo';
        $inboxTitle = $isMailInbox ? 'Inbox de correo' : 'Inbox de entrada';
        $query = request()->query();
        // La bandeja activa viaja en todos los enlaces y formularios (aunque se haya deducido de ?lead=).
        $query['inbox'] = $inbox;
        // URL de la bandeja conservando los parametros actuales; $drop los quita, $set los fija.
        $inboxUrl = function (array $set = [], array $drop = []) use ($query) {
            $params = array_merge(\Illuminate\Support\Arr::except($query, $drop), $set);
            return route('admin.leads-inbox.index', array_filter($params, fn ($v) => $v !== null && $v !== ''));
        };
        $initials = function (?string $name): string {
            $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
            $parts = array_values(array_filter($parts, fn ($p) => preg_match('/\pL/u', $p)));
            if (! $parts) { return '?'; }
            $a = mb_substr($parts[0], 0, 1);
            $b = count($parts) > 1 ? mb_substr($parts[1], 0, 1) : '';
            return mb_strtoupper($a . $b);
        };
        $subtitle = fn ($l) => $l->contact_company ?: optional($l->customer)->company ?: ($l->customer ? 'Cliente' : 'Sin identificar');
        $chIcon = [
            'whatsapp' => 'M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3z',
            'llamada' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z',
            'correo' => 'M3 6h18v12H3zM3 7l9 7 9-7',
            'formulario' => 'M6 3h9l4 4v14H6zM9 12h7M9 16h7',
            'manual' => 'M12 5v14M5 12h14',
        ];
        $icon = fn ($k) => '<svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($chIcon[$k] ?? $chIcon['manual']) . '"/></svg>';
        $stages = ['nuevo' => 'Nuevo', 'contactado' => 'Contactado', 'calificado' => 'Calificado', 'convertido' => 'Convertido'];
        $activeSource = request('source');
        $activeChip = request('chip');
        // «Cerrar conversación» solo si ya existe la columna (las migraciones no corren solas en producción).
        $canCloseConv = \App\Models\Lead::supportsInboxClose();
        $selClosed = $selected && $canCloseConv && $selected->inbox_closed_at;
        // Filtros actuales para regresar a la misma vista al cerrar / reabrir.
        $convReturn = \Illuminate\Support\Arr::only(request()->query(), ['source', 'chip', 'q', 'assigned_to', 'campaign', 'status', 'from']);
        $thread = isset($timeline) ? array_reverse(is_array($timeline) ? $timeline : (array) $timeline) : [];
        // El chat solo muestra mensajes (WhatsApp, correo), notas y el renglon de "Lead creado"; el resto vive en la Bitacora.
        $bubbleTypes = ['whatsapp', 'correo', 'nota'];
        $chLabel = ['whatsapp' => 'WhatsApp', 'correo' => 'Correo', 'nota' => 'Nota interna'];
        // WhatsApp QR puede entregar solo un identificador privado (@lid) en vez del teléfono: se muestra "sin número".
        $lidPhone = fn (?string $n) => $selected && \App\Http\Controllers\Backend\Crm\LeadInboxController::isLidNumber($selected, $n);
        $phoneDigits = $selected && ! $lidPhone($selected->whatsapp_target) ? preg_replace('/\D+/', '', (string) $selected->whatsapp_target) : '';
        $firstName = $selected ? trim(explode(' ', trim((string) $selected->contact_name))[0] ?? '') : '';
        // Respuestas rapidas configurables (Bandeja de leads > Respuestas rapidas): solo las activas en el canal
        // de WhatsApp de este lead (API o QR); {nombre} y {empresa} ya vienen reemplazados.
        $quickReplies = $selected
            ? \App\Models\LeadQuickReply::forChannel(($wa['channel'] ?? null) === 'qr' ? 'wa_qr' : 'wa_api', $selected)
            : [];
    @endphp

    <div class="lw-shell {{ $selected ? 'has-lead' : '' }}" data-lw>
        @include('admin.leads-inbox._close_modal')
        {{-- Confirmaciones y errores salen como aviso emergente (mismo estilo que las notificaciones), no como barra fija. --}}
        @if (session('success') || session('error') || $errors->any())
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (!window.eqToast) return;
                    @if (session('success'))
                        window.eqToast({ type: 'ok', title: 'Listo', body: @json(session('success'), JSON_UNESCAPED_UNICODE), seconds: 5 });
                    @endif
                    @if (session('error'))
                        window.eqToast({ type: 'err', title: 'No se pudo completar', body: @json(session('error'), JSON_UNESCAPED_UNICODE) });
                    @endif
                    @if ($errors->any())
                        window.eqToast({ type: 'err', title: 'Revisa los datos', body: @json($errors->first(), JSON_UNESCAPED_UNICODE) });
                    @endif
                });
            </script>
        @endif

        <header class="lw-top">
            <h1 class="lw-title">{{ $inboxTitle }}</h1>
            {{-- Cambio rápido entre las dos bandejas (también están en el menú Ventas > Bandeja de leads). --}}
            <nav class="lw-inboxes" aria-label="Bandejas">
                @foreach (['entrada' => 'Entrada', 'correo' => 'Correo'] as $ik => $il)
                    <a class="{{ $inbox === $ik ? 'is-on' : '' }}" href="{{ route('admin.leads-inbox.index', ['inbox' => $ik]) }}" @if ($inbox === $ik) aria-current="page" @endif>
                        {{ $il }}
                        @if (($inboxCounts[$ik]['nuevos'] ?? 0) > 0)<b title="Sin atender">{{ $inboxCounts[$ik]['nuevos'] }}</b>@endif
                    </a>
                @endforeach
            </nav>
            <div class="lw-toggle" role="tablist" aria-label="Vista">
                <a class="{{ ! $isBoard ? 'is-on' : '' }}" href="{{ $inboxUrl(['view' => 'bandeja'], ['lead']) }}" role="tab" aria-selected="{{ $isBoard ? 'false' : 'true' }}">Bandeja</a>
                <a href="{{ route('admin.whatsapp-funnel.index') }}" role="tab" aria-selected="false" title="Ir al Embudo de Venta">Embudo</a>
            </div>
            <details class="crm-new lw-new">
                <summary class="erp-btn erp-btn--sm">+ Nuevo lead</summary>
                <form method="POST" action="{{ route('admin.leads-inbox.store') }}" class="erp-card crm-new-form">
                    @csrf
                    <h2 class="erp-card-title">Registrar lead manual</h2>
                    <label class="erp-field">Nombre<input class="erp-input" type="text" name="name" value="{{ old('name') }}"></label>
                    <label class="erp-field">Teléfono<input class="erp-input" type="text" name="phone" value="{{ old('phone') }}"></label>
                    <label class="erp-field">Correo<input class="erp-input" type="text" name="email" value="{{ old('email') }}"></label>
                    <label class="erp-field">Origen
                        <select class="erp-select" name="source">
                            @foreach (\App\Models\Lead::SOURCES as $k => $label)
                                <option value="{{ $k }}" @selected($k === ($isMailInbox ? 'correo' : 'manual'))>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="erp-field">Notas<textarea class="erp-input" name="notes" rows="3">{{ old('notes') }}</textarea></label>
                    <div class="erp-form-actions"><button class="erp-btn erp-btn--primary" type="submit">Registrar</button></div>
                </form>
            </details>
            @if (! $isBoard && $selected)
                <a class="erp-btn erp-btn--sm lw-full-btn" href="{{ route('admin.leads-inbox.show', $selected) }}">Abrir ficha completa</a>
            @endif
            <button type="button" class="lw-theme-toggle" data-lw-theme-toggle aria-label="Modo oscuro" aria-pressed="false" title="Modo oscuro">
                <svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg><span>Modo oscuro</span>
            </button>
            <div class="lw-kpis">
                <span class="lw-kpi {{ ($kpis['sin_atender'] ?? 0) ? 'is-bad' : '' }}"><strong>{{ $kpis['sin_atender'] ?? 0 }}</strong> sin atender</span>
                <span class="lw-kpi"><strong>{{ isset($kpis['primera_respuesta_min']) ? $kpis['primera_respuesta_min'] . ' min' : '—' }}</strong> 1.ª respuesta</span>
                @if (! $isBoard && $selected)
                    <button type="button" class="erp-btn erp-btn--sm lw-info-btn" data-lw-info>Datos</button>
                @endif
            </div>
        </header>

        @if ($isBoard)
            @include('admin.leads-inbox._board', ['board' => $board])
        @else
        <div class="lw">
            {{-- ───────── Panel izquierdo: lista ───────── --}}
            <aside class="lw-list" aria-label="Leads">
                {{-- Canales solo en la bandeja de entrada; en la de correo todo es correo. --}}
                @unless ($isMailInbox)
                <div class="lw-tiles">
                    @php
                        $tiles = [
                            [null, 'Todos', $channels['todos'] ?? 0],
                            ['whatsapp', 'WhatsApp', $channels['whatsapp'] ?? 0],
                            ['llamada', 'Llamadas', $channels['llamada'] ?? 0],
                            ['formulario', 'Formulario', $channels['formulario'] ?? 0],
                        ];
                    @endphp
                    @foreach ($tiles as [$key, $label, $n])
                        <a class="lw-tile {{ ($activeSource ?: null) === $key ? 'is-on' : '' }}" href="{{ $inboxUrl(['source' => $key], ['lead']) }}" title="{{ $label }}" aria-label="{{ $label }}: {{ $n }}">
                            @if ($key === null)
                                <svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                            @else
                                {!! $icon($key) !!}
                            @endif
                            <span class="lw-tile-n">{{ $n }}</span>
                            <span class="lw-tile-l">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
                @endunless

                <form method="GET" action="{{ route('admin.leads-inbox.index') }}" class="lw-search" role="search">
                    @foreach (\Illuminate\Support\Arr::except($query, ['q', 'lead', 'page']) as $k => $v)
                        @if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <svg class="lw-search-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                    <input class="erp-input" type="search" name="q" value="{{ request('q') }}" placeholder="Buscar nombre, teléfono o correo">
                </form>

                <div class="lw-chips">
                    @foreach ([[null, 'Todos', 'todos'], ['sin_atender', 'Sin atender', 'sin_atender'], ['mios', 'Míos', 'mios'], ['sin_asignar', 'Sin asignar', 'sin_asignar']] as [$ck, $cl, $cc])
                        <a class="lw-chip {{ ($activeChip ?: null) === $ck ? 'is-on' : '' }}" href="{{ $inboxUrl(['chip' => $ck], ['lead']) }}">{{ $cl }} <b>{{ $chipCounts[$cc] ?? 0 }}</b></a>
                    @endforeach
                    {{-- Conversaciones cerradas: fuera de la bandeja hasta que el cliente vuelva a escribir. --}}
                    @if ($canCloseConv)
                        <a class="lw-chip {{ $activeChip === 'cerradas' ? 'is-on' : '' }}" href="{{ $inboxUrl(['chip' => 'cerradas'], ['lead']) }}" title="Conversaciones cerradas: vuelven a la bandeja cuando el cliente escribe">Cerradas <b>{{ $chipCounts['cerradas'] ?? 0 }}</b></a>
                    @endif
                    {{-- Leads de esta bandeja con el mismo teléfono, correo o cliente que otro (se unifican desde la ficha). --}}
                    @if (\App\Models\Lead::supportsMerge())
                        <a class="lw-chip {{ $activeChip === 'duplicados' ? 'is-on' : '' }}" href="{{ $inboxUrl(['chip' => 'duplicados'], ['lead']) }}" title="Leads con el mismo teléfono, correo o cliente que otro de esta bandeja">Duplicados <b>{{ $chipCounts['duplicados'] ?? 0 }}</b></a>
                    @endif
                    {{-- Filtro por etiqueta (?tag=ID): solo etiquetas que usa algún lead o su cliente. --}}
                    @php $leadTagOptions = \App\Models\Tag::where(fn ($w) => $w->whereHas('leads')->orWhereHas('customers', fn ($c) => $c->whereIn('customers.id', \App\Models\Lead::whereNotNull('customer_id')->select('customer_id'))))->orderBy('name')->get(['id', 'name', 'color']); $activeTag = (int) request('tag'); @endphp
                    @if ($leadTagOptions->isNotEmpty() || $activeTag)
                        <select class="lw-chip lw-tag-filter {{ $activeTag ? 'is-on' : '' }}" aria-label="Filtrar por etiqueta" onchange="location.href = this.value">
                            <option value="{{ $inboxUrl([], ['tag', 'lead']) }}">Etiqueta: todas</option>
                            @foreach ($leadTagOptions as $to)
                                <option value="{{ $inboxUrl(['tag' => $to->id], ['lead']) }}" @selected($activeTag === $to->id)>{{ $to->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                @php $rowStages = \App\Support\LeadStages::defaultPipeline()?->stages()->get() ?? collect(); @endphp
                <nav class="lw-rows">
                    @forelse ($leads as $l)
                        @php $unattended = $l->status === 'nuevo'; @endphp
                        <a class="lw-row {{ $selected && $selected->id === $l->id ? 'is-active' : '' }} {{ $unattended ? 'is-unread' : '' }} {{ $l->reply_pending_at ? 'is-hot' : '' }}" data-hot-lead="{{ $l->id }}" href="{{ $inboxUrl(['lead' => $l->id]) }}">
                            <span class="lw-av-wrap">
                                <span class="lw-av">{{ $initials($l->display_name) }}</span>
                                <span class="lw-row-ch lw-row-ch--{{ $l->source }}" title="{{ $l->source_label }}">{!! $icon($l->source) !!}</span>
                            </span>
                            <span class="lw-row-main">
                                <span class="lw-row-top">
                                    <span class="lw-row-name">{{ $l->display_name }}</span>
                                    <span class="lw-row-time"><span class="hot-dot" aria-label="Respondió"></span> {{ $l->preview_at ? $l->preview_at->diffForHumans(null, true, true) : '' }}</span>
                                </span>
                                <span class="lw-row-line">
                                    <span class="lw-row-prev {{ $unattended ? 'is-bold' : '' }}">{{ $l->preview ?: '—' }}</span>
                                    @if ($unattended)<span class="lw-unread" title="Sin atender" aria-label="Sin atender"></span>@endif
                                </span>
                                @if ($l->relationLoaded('tags'))<x-erp.tag-chips class="lw-row-tags" :tags="$l->tags" :max="3" :key="'lead:' . $l->id" />@endif
                                @if ($custTags = \App\Http\Controllers\Backend\LeadsV2\InboxDataController::customerTags($l))<x-erp.tag-chips class="lw-row-tags" :tags="$custTags" :max="3" />@endif
                                <span class="lw-row-meta">
                                    <span class="hot-tag">Respondió{{ $l->reply_pending_at ? ' · ' . $l->reply_pending_at->diffForHumans(null, true, true) : '' }}</span>
                                    @if ($canCloseConv && $l->inbox_closed_at)<span class="lw-closed-tag" title="Conversación cerrada el {{ $l->inbox_closed_at->format('d/m/Y H:i') }}">Cerrada</span>@endif
                                    <span class="lw-stage">{{ \App\Support\LeadStages::current($l, $rowStages ?? null)?->name ?? $l->status_label }}</span>
                                    @include('admin.leads-inbox._channels', ['lead' => $l, 'icon' => $icon])
                                    <span class="lw-row-who" title="{{ $l->assignee ? $l->assignee->full_name : 'Sin asignar' }}">{{ $l->assignee ? $initials($l->assignee->full_name) : '—' }}</span>
                                </span>
                            </span>
                        </a>
                    @empty
                        <x-erp.empty title="No hay leads con estos filtros" text="Ajusta la búsqueda o el canal para ver más conversaciones." />
                    @endforelse
                </nav>
            </aside>

            {{-- ───────── Panel central: conversación ───────── --}}
            <section class="lw-conv" aria-label="Conversación">
                @if ($selected)
                    <div class="lw-conv-head">
                        @if(request('from') === 'embudo')
                            <a class="lw-back" href="{{ route('admin.whatsapp-funnel.index') }}">&larr; Embudo de Venta</a>
                        @else
                            <a class="lw-back" href="{{ $inboxUrl([], ['lead']) }}">&larr; Volver</a>
                        @endif
                        <span class="lw-av lw-av--lg">{{ $initials($selected->display_name) }}</span>
                        <div class="lw-conv-who">
                            <div class="lw-conv-name">
                                <h2>{{ $selected->display_name }}</h2>
                                <p>{{ $subtitle($selected) }}</p>
                                <div class="lw-conv-ch">@include('admin.leads-inbox._channels', ['lead' => $selected, 'icon' => $icon])</div>
                            </div>
                            @if (! empty($wa['channel']))
                                <span class="lw-wa-channel lw-wa-channel--{{ $wa['channel'] }}" title="Canal de WhatsApp de esta conversación: {{ $wa['channel_label'] }}">{{ $wa['channel'] === 'qr' ? 'QR' : 'API' }}</span>
                            @endif
                            @if (($wa['ready'] ?? false) && ! ($wa['window_required'] ?? true))
                                <div class="lw-wa-state is-open">
                                    <span class="lw-wa-state-t">{{ $wa['channel_label'] ?? 'WhatsApp QR' }} · texto libre, sin ventana de 24 h</span>
                                </div>
                            @elseif ($wa['ready'] ?? false)
                                @php
                                    $winMin = $wa['window_open'] && $wa['window_until'] ? max(0, (int) now()->diffInMinutes($wa['window_until'], false)) : 0;
                                    $winPct = max(0, min(100, round($winMin / 1440 * 100)));
                                @endphp
                                <div class="lw-wa-state {{ $wa['window_open'] ? 'is-open' : 'is-closed' }}">
                                    <span class="lw-wa-state-t">
                                        @if ($wa['window_open'])
                                            Ventana de 24 h abierta · {{ intdiv($winMin, 60) }} h {{ str_pad((string) ($winMin % 60), 2, '0', STR_PAD_LEFT) }} min restantes
                                        @else
                                            Ventana de 24 h cerrada · solo plantillas
                                        @endif
                                    </span>
                                    @if ($wa['window_open'])
                                        <span class="lw-wa-bar" aria-hidden="true"><span style="width: {{ $winPct }}%"></span></span>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="lw-actions">
                            @if ($selected->contact_phone && ! $lidPhone($selected->contact_phone))
                                <a class="erp-btn erp-btn--sm" href="tel:{{ $selected->contact_phone }}" title="Llamar"><svg class="lw-ic lw-ic--call" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg><span>Llamar</span></a>
                            @endif
                            @if ($phoneDigits)
                                <a class="erp-btn erp-btn--sm" href="https://wa.me/{{ $phoneDigits }}" target="_blank" rel="noopener" title="WhatsApp"><svg class="lw-ic lw-ic--wa" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3z"/></svg><span>WhatsApp</span></a>
                            @endif
                            @if ($selected->contact_email)
                                <a class="erp-btn erp-btn--sm" href="mailto:{{ $selected->contact_email }}" data-lw-mail-open title="Correo"><svg class="lw-ic lw-ic--mail" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 7 9-7"/></svg><span>Correo</span></a>
                            @endif
                            @if ($canCloseConv)
                                @if ($selClosed)
                                    <form method="POST" action="{{ route('admin.leads-inbox.reopen', $selected) }}">
                                        @csrf
                                        @foreach ($convReturn as $rk => $rv)
                                            @if (is_scalar($rv))<input type="hidden" name="{{ $rk }}" value="{{ $rv }}">@endif
                                        @endforeach
                                        <button class="erp-btn erp-btn--sm lw-reopen-btn" type="submit" title="Reabrir conversación: vuelve a la bandeja"><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg><span>Reabrir</span></button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.leads-inbox.close', $selected) }}" data-lw-close-confirm="{{ $selected->display_name }}">
                                        @csrf
                                        @foreach ($convReturn as $rk => $rv)
                                            @if (is_scalar($rv))<input type="hidden" name="{{ $rk }}" value="{{ $rv }}">@endif
                                        @endforeach
                                        <button class="erp-btn erp-btn--sm lw-close-btn" type="submit" title="Cerrar conversación: sale de la bandeja hasta que el cliente vuelva a escribir"><svg class="lw-ic lw-ic--close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg><span>Cerrar conversación</span></button>
                                    </form>
                                @endif
                            @endif
                            @if (auth()->user()?->hasPermission('leads-inbox', 'delete'))
                                <form method="POST" action="{{ route('admin.leads-inbox.destroy', $selected) }}" onsubmit="return confirm('¿Eliminar el lead «' + this.dataset.name + '» para siempre?\n\nSe borran sus notas, tareas, llamadas y correos enviados. Los negocios y cotizaciones se conservan (solo se desligan). Esto no se puede deshacer.')" data-name="{{ $selected->display_name }}">
                                    @csrf @method('DELETE')
                                    @foreach ($convReturn as $rk => $rv)
                                        @if (is_scalar($rv))<input type="hidden" name="{{ $rk }}" value="{{ $rv }}">@endif
                                    @endforeach
                                    @if (request()->boolean('embed'))<input type="hidden" name="embed" value="1">@endif
                                    <button class="erp-btn erp-btn--sm lw-delete-btn" type="submit" title="Eliminar lead" aria-label="Eliminar lead"><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg></button>
                                </form>
                            @endif
                            <button type="button" class="lw-info-toggle" data-lw-info title="Ficha del lead" aria-label="Ficha del lead"><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M15 3v18"/></svg></button>
                        </div>
                    </div>

                    @if ($selClosed)
                        <div class="lw-conv-closed" role="status">
                            <span><b>Conversación cerrada</b> el {{ $selected->inbox_closed_at->format('d/m/Y H:i') }}@if ($selected->inboxCloser) por {{ $selected->inboxCloser->first_name }}@endif. No aparece en la bandeja; vuelve sola cuando el cliente escriba de nuevo.</span>
                        </div>
                    @endif

                    @php
                        $pipeStages = \App\Support\LeadStages::stages($selected);
                        $curStage = \App\Support\LeadStages::current($selected, $pipeStages);
                        $lostStage = $pipeStages->firstWhere('is_lost', true);
                    @endphp
                    <div class="lw-stages">
                        <ol class="lw-chevrons">
                            @foreach ($pipeStages->where('is_lost', false) as $ps)
                                <li class="{{ $curStage && $curStage->id === $ps->id ? 'is-on' : '' }}">
                                    @if ($curStage && $curStage->id === $ps->id)
                                        <span>{{ $ps->name }}</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.leads-inbox.stage.update', $selected) }}">
                                            @csrf
                                            <input type="hidden" name="pipeline_stage_id" value="{{ $ps->id }}">
                                            <button type="submit">{{ $ps->name }}</button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                        @if ($lostStage)
                            <form method="POST" action="{{ route('admin.leads-inbox.stage.update', $selected) }}" class="lw-lost {{ $curStage && $curStage->id === $lostStage->id ? 'is-on' : '' }}">
                                @csrf
                                <input type="hidden" name="pipeline_stage_id" value="{{ $lostStage->id }}">
                                <button type="submit" @disabled($curStage && $curStage->id === $lostStage->id)>{{ $lostStage->name }}</button>
                            </form>
                        @endif
                        @if (! $selected->assigned_to)
                            <form method="POST" action="{{ route('admin.leads-inbox.assign', $selected) }}">
                                @csrf
                                <input type="hidden" name="assigned_to" value="{{ auth()->id() }}">
                                <button class="erp-btn erp-btn--primary erp-btn--sm" type="submit">Tomar lead</button>
                            </form>
                        @endif
                    </div>

                    <div class="lw-thread" data-lw-thread>
                        @php $lastDay = null; @endphp
                        @forelse ($thread as $ev)
                            @php
                                $t = $ev['type'] ?? 'lead'; $at = $ev['at'] ?? null;
                                $dayKey = $at ? $at->format('Y-m-d') : null;
                                $dayLabel = ! $at ? null : ($at->isToday() ? 'Hoy' : ($at->isYesterday() ? 'Ayer' : $at->format('d/m/Y')));
                            @endphp
                            @if (in_array($t, $bubbleTypes, true) || $t === 'lead')
                                @if ($dayKey && $dayKey !== $lastDay)
                                    @php $lastDay = $dayKey; @endphp
                                    <div class="lw-day"><span>{{ $dayLabel }}</span></div>
                                @endif
                            @endif
                            @if (in_array($t, $bubbleTypes, true))
                                @php $isOut = ! empty($ev['out']); @endphp
                                <div class="lw-msg lw-msg--{{ $t }} {{ $isOut ? 'is-out' : '' }}">
                                    <div class="lw-bubble">
                                        @if ($t === 'correo' && ! empty($ev['title']))
                                            <div class="lw-bubble-h"><span class="lw-bubble-ch">{!! $icon('correo') !!}<b>{{ $ev['title'] }}</b></span></div>
                                        @elseif ($t === 'nota')
                                            <div class="lw-bubble-h"><span class="lw-bubble-ch">Nota interna{{ ! empty($ev['title']) ? ' de ' . \Illuminate\Support\Str::after($ev['title'], 'Nota de ') : '' }} · solo equipo</span></div>
                                        @endif
                                        @if ($t === 'correo' && ! empty($ev['body']))
                                            @php $mail = \App\Support\EmailBodyFormatter::split($ev['body']); @endphp
                                            <div class="lw-bubble-b">{!! \App\Support\EmailBodyFormatter::html($mail['main']) !!}</div>
                                            @if ($mail['hidden'] !== '')
                                                <details class="lw-more" data-lw-more="{{ ($ev['dir'] ?? 'x') . '-' . ($ev['email_id'] ?? $loop->index) }}"><summary>Ver historial y texto completo del correo</summary><div class="lw-bubble-b lw-more-b">{!! \App\Support\EmailBodyFormatter::html($mail['hidden']) !!}</div></details>
                                            @endif
                                        @elseif ($t === 'whatsapp')
                                            @include('admin.leads-inbox.partials._wa_media', ['media' => $ev['media'] ?? null])
                                            @if (! empty($ev['body']))
                                                {{-- Texto escapado; solo después se vuelven enlace las URL http(s) (p. ej. la ubicación). --}}
                                                <div class="lw-bubble-b">{!! preg_replace('~(https?://[^\s<>"\']+)~i', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', e($ev['body'])) !!}</div>
                                            @endif
                                        @elseif (! empty($ev['body']))<div class="lw-bubble-b">{{ $ev['body'] }}</div>@endif
                                        @if ($t === 'correo' && ! empty($ev['files']))
                                            <div class="lw-mail-files">
                                                @foreach ($ev['files'] as $f)
                                                    @if ($f['available'])
                                                        <a class="lw-mail-file" href="{{ route('admin.leads-inbox.email.attachment', [$selected->id, $f['id']]) }}" target="_blank" rel="noopener" title="Abrir {{ $f['name'] }}">📎 {{ $f['name'] }} <small>{{ $f['size'] >= 1048576 ? number_format($f['size'] / 1048576, 1) . ' MB' : max(1, (int) round($f['size'] / 1024)) . ' KB' }}</small></a>
                                                    @else
                                                        <span class="lw-mail-file is-off" title="Demasiado grande para descargarse">📎 {{ $f['name'] }}</span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                        @if ($t === 'correo')
                                            @include('admin.leads-inbox.partials._email_actions', ['ev' => $ev, 'lead' => $selected])
                                        @endif
                                        <div class="lw-bubble-t"><span>{{ $at ? $at->format('H:i') : '' }}</span>@if ($isOut && $t === 'whatsapp')<svg class="lw-tick lw-tick--{{ $ev['ack'] ?? 'sent' }}" data-wa-ack="{{ $ev['ack'] ?? 'sent' }}" viewBox="0 0 16 11" width="16" height="11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 5.8l2.6 2.6L9.5 2.5M6.5 8.4L12.4 2.5"/></svg>@endif</div>
                                    </div>
                                </div>
                            @elseif ($t === 'more')
                                <div class="lw-event lw-event--more"><a href="{{ request()->fullUrlWithQuery(['lead' => $selected->id, 'wa' => 'todo']) }}">{{ $ev['title'] }}</a></div>
                            @elseif ($t === 'lead')
                                <div class="lw-event"><span>{{ $ev['title'] ?? '' }}@if ($at)<em>{{ $at->format('H:i') }}</em>@endif</span></div>
                            @endif
                        @empty
                            <p class="lw-empty">Aún no hay actividad en este lead.</p>
                        @endforelse
                    </div>

                    <div class="lw-composer" data-lw-composer>
                        <div class="lw-tabs" role="tablist">
                            <button type="button" class="is-on" data-tab="whatsapp" role="tab">WhatsApp @if (! empty($wa['channel'])) <span class="lw-wa-channel lw-wa-channel--{{ $wa['channel'] }}">{{ $wa['channel'] === 'qr' ? 'QR' : 'API' }}</span>@endif</button>
                            <button type="button" data-tab="correo" role="tab">Correo</button>
                            <button type="button" data-tab="nota" role="tab">Nota interna</button>
                            <span class="lw-tabs-hint">Escribe <b>/</b> para respuestas rápidas</span>
                        </div>
                        @if (($wa['ready'] ?? false) && $wa['window_open'])
                            <div class="lw-quick" data-lw-quick data-lw-deals="{{ json_encode(\App\Models\LeadQuickReply::openDeals($selected), JSON_UNESCAPED_UNICODE) }}" aria-label="Respuestas rápidas">
                                @foreach ($quickReplies as $qLabel => $qText)
                                    <button type="button" data-quick-text="{{ $qText }}">{{ $qLabel }}</button>
                                @endforeach
                                <a class="lw-quick-cfg" href="{{ route('admin.leads-inbox.quick-replies.index') }}" title="Configurar respuestas rápidas" aria-label="Configurar respuestas rápidas"><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></a>
                            </div>
                        @endif
                        <div class="lw-pane lw-wa" data-pane="whatsapp" data-wa-templates="{{ route('admin.leads-inbox.whatsapp.templates', $selected) }}" data-wa-first-name="{{ trim(explode(' ', (string) $selected->contact_name)[0] ?? '') }}">
                            @if (! ($wa['ready'] ?? false))
                                <p class="lw-soon">{{ $wa['reason'] ?? 'WhatsApp no está disponible para este lead.' }}</p>
                                @if ($phoneDigits)<a class="erp-btn erp-btn--sm" href="https://wa.me/{{ $phoneDigits }}" target="_blank" rel="noopener">Abrir WhatsApp</a>@endif
                            @else
                                <form method="POST" action="{{ route('admin.leads-inbox.whatsapp.send', $selected) }}" enctype="multipart/form-data" data-wa-form data-wa-window="{{ $wa['window_open'] ? 'open' : 'closed' }}">
                                    @csrf
                                    @if (! ($wa['templates'] ?? true))
                                        {{-- WhatsApp QR: sin plantillas ni ventana de 24 h, siempre texto libre. --}}
                                        <input type="hidden" name="type" value="text">
                                    @else
                                    @unless ($wa['window_open'])
                                        <div class="lw-wa-closed">
                                            <b>Ventana de 24 h cerrada</b>
                                            <span>Para {{ \App\Support\PhoneFormat::pretty($wa['number']) }}: WhatsApp solo permite plantillas aprobadas hasta que el cliente vuelva a escribir.</span>
                                        </div>
                                    @endunless
                                    <div class="lw-wa-mode {{ $wa['window_open'] ? '' : 'is-closed' }}" role="radiogroup" aria-label="Tipo de mensaje">
                                        <label><input type="radio" name="type" value="text" data-wa-mode @checked(old('type', $wa['window_open'] ? 'text' : 'template') === 'text') @disabled(! $wa['window_open'])> Mensaje</label>
                                        <label><input type="radio" name="type" value="template" data-wa-mode @checked(old('type', $wa['window_open'] ? 'text' : 'template') === 'template')> Plantilla</label>
                                    </div>
                                    @endif
                                    <div data-wa-part="text" class="lw-input-row">
                                        <div class="lw-box">
                                            <button type="button" class="lw-emoji-btn" data-lw-emoji-toggle title="Emoji" aria-label="Insertar emoji" @disabled(! $wa['window_open'])><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9.5h.01M15 9.5h.01" stroke-width="2.6"/></svg></button>
                                            @if (! empty($wa['is_qr']))
                                                {{-- Adjuntar archivo (solo WhatsApp QR): el texto se manda como pie del archivo. --}}
                                                <button type="button" class="lw-emoji-btn lw-attach-btn" data-wa-attach title="Adjuntar archivo (imagen, PDF, documento… máx. 16 MB). También puedes pegar una imagen con Ctrl+V o arrastrar el archivo aquí." aria-label="Adjuntar archivo"><svg class="lw-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg></button>
                                                <input type="file" name="file" hidden data-wa-file accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.dwg">
                                                {{-- Cotización del cliente elegida en el menú del clip: el servidor arma su PDF. --}}
                                                <input type="hidden" name="quote_id" value="" data-wa-quote-id>
                                            @endif
                                            <textarea class="erp-input" name="text" rows="1" maxlength="4000" placeholder="Escribe tu mensaje de WhatsApp…" data-lw-text @disabled(! $wa['window_open'])>{{ old('text') }}</textarea>
                                        </div>
                                        <button class="lw-send lw-send--wa" type="submit" title="Enviar por WhatsApp" aria-label="Enviar por WhatsApp"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg><span class="sr-only">Enviar por WhatsApp</span></button>
                                        @if (! empty($wa['is_qr']))
                                        <div class="lw-wa-filechip" data-wa-filechip hidden>
                                            <span class="lw-wa-filechip-ic" aria-hidden="true">📎</span>
                                            <img class="lw-wa-filechip-thumb" data-wa-filethumb alt="" hidden>
                                            <span class="lw-wa-filechip-name" data-wa-filename></span>
                                            <span class="lw-wa-filechip-size" data-wa-filesize></span>
                                            <button type="button" class="lw-wa-filechip-x" data-wa-fileclear aria-label="Quitar archivo" title="Quitar archivo">&times;</button>
                                        </div>
                                        @php $waQuotes = app(\App\Services\QuotePdfService::class)->customerMenu($selected->customer_id); @endphp
                                        <div class="lw-wa-attmenu" data-wa-attmenu role="menu" hidden>
                                            <div data-wa-attmenu-main>
                                                <button type="button" class="lw-wa-attmenu-item" role="menuitem" data-wa-att-local><span aria-hidden="true">📁</span> Archivo de tu equipo</button>
                                                <button type="button" class="lw-wa-attmenu-item" role="menuitem" data-wa-att-quotes><span aria-hidden="true">📄</span> Cotización del cliente <small>{{ count($waQuotes) ?: '' }} ›</small></button>
                                            </div>
                                            <div data-wa-attmenu-quotes hidden>
                                                <div class="lw-wa-attmenu-head"><button type="button" class="lw-wa-attmenu-back" data-wa-att-back aria-label="Volver" title="Volver">‹</button> Cotizaciones del cliente</div>
                                                @forelse ($waQuotes as $q)
                                                    <button type="button" class="lw-wa-quote" role="menuitem" data-wa-quote="{{ $q['id'] }}" data-wa-quote-name="{{ $q['file_name'] }}">
                                                        <span class="lw-wa-quote-top"><b>{{ $q['number'] }}</b><span>{{ $q['status_label'] }}</span></span>
                                                        @if ($q['deal_label'])<span class="lw-wa-quote-deal">Negocio {{ $q['deal_label'] }}</span>@endif
                                                        <span class="lw-wa-quote-sub">{{ $q['total_label'] }}</span>
                                                    </button>
                                                @empty
                                                    <p class="lw-wa-attmenu-empty">{{ $selected->customer_id ? 'El cliente de este lead todavía no tiene cotizaciones.' : 'Este lead no tiene un cliente vinculado, así que no hay cotizaciones que mandar.' }}</p>
                                                @endforelse
                                            </div>
                                        </div>
                                        @endif
                                        <div class="lw-emoji" data-lw-emoji hidden>
                                            @foreach (['😀','😊','👍','🙏','👋','✅','🙌','😉','🤝','📞','📄','🔧','🔥','💧','⏰','🙂'] as $emo)<button type="button" data-lw-emoji-pick="{{ $emo }}">{{ $emo }}</button>@endforeach
                                        </div>
                                    </div>
                                    @if ($wa['templates'] ?? true)
                                    <div data-wa-part="template" hidden>
                                        <select class="erp-select" name="template_name" data-wa-template data-old="{{ old('template_name') }}">
                                            <option value="">Cargando plantillas…</option>
                                        </select>
                                        <input type="hidden" name="language" value="{{ old('language', 'es_MX') }}" data-wa-language>
                                        <div class="lw-wa-params" data-wa-params></div>
                                        <p class="lw-wa-hint" data-wa-hint hidden></p>
                                    </div>
                                    <div class="lw-pane-foot" data-wa-part="template" hidden><button class="lw-send lw-send--wa" type="submit" title="Enviar por WhatsApp" aria-label="Enviar por WhatsApp"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg><span class="sr-only">Enviar por WhatsApp</span></button></div>
                                    @endif
                                </form>
                            @endif
                        </div>
                        <div class="lw-pane lw-nota" data-pane="nota" hidden>
                            <form method="POST" action="{{ route('admin.leads-inbox.notes.store', $selected) }}">
                                @csrf
                                <div class="lw-input-row">
                                    <div class="lw-box lw-box--nota"><textarea class="erp-input" name="body" rows="1" maxlength="2000" placeholder="Nota para el equipo (el cliente no la ve)…" required></textarea></div>
                                    <button class="lw-send lw-send--nota" type="submit" title="Guardar nota interna" aria-label="Guardar nota interna"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg><span class="sr-only">Guardar nota interna</span></button>
                                </div>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="lw-placeholder">
                        <x-erp.empty title="Selecciona un lead" text="Elige una conversación de la lista para ver su historial y responder." />
                    </div>
                @endif
            </section>

            {{-- ───────── Panel derecho: datos ───────── --}}
            <aside class="lw-info" aria-label="Datos del lead">
                @if ($selected)
                    @php
                        $click = $selected->click_identifier;
                        $clickLabel = $click ? ('Sí · ' . strtoupper($click['type'] ?? '')) : 'No';
                    @endphp
                    <div class="lw-info-head">
                        <span class="lw-info-title">Ficha del lead</span>
                        <button type="button" class="lw-info-close" data-lw-info aria-label="Cerrar ficha">&times;</button>
                    </div>
                    @include('admin.leads-inbox._duplicates', ['lead' => $selected])

                    <details class="lw-card lw-sec" data-sec="contacto" open>
                        <summary class="lw-sec-h"><h3>Contacto</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        <dl class="lw-kv">
                            <dt>Empresa</dt>
                            <dd>{{ $selected->contact_company ?: optional($selected->customer)->company ?: '—' }}</dd>
                            <dt>Cargo</dt>
                            <dd>@if ($selected->contact_position){{ $selected->contact_position }}@else<span class="lw-cargo-def">Contacto</span>@endif</dd>
                            <dt>Teléfono</dt>
                            <dd>@if ($lidPhone($selected->contact_phone))<span title="WhatsApp solo compartió un identificador privado del contacto">sin número</span>@else{{ $selected->contact_phone ? \App\Support\PhoneFormat::pretty($selected->contact_phone) : '—' }} @if ($selected->contact_phone)<a class="lw-mini" href="tel:{{ $selected->contact_phone }}">Llamar</a>@endif @endif</dd>
                            <dt>WhatsApp</dt>
                            <dd>{{ ($wa['lid'] ?? false) && (! $selected->whatsapp_display || $lidPhone($selected->whatsapp_display)) ? 'sin número' : ($selected->whatsapp_display ? \App\Support\PhoneFormat::pretty($selected->whatsapp_display) : '—') }} @if ($wa['lid'] ?? false)<a class="lw-mini" href="#" data-wa-open>Escribir</a>@elseif ($phoneDigits)<a class="lw-mini" href="#" data-wa-open>Escribir</a>@endif</dd>
                            <dt>Correo</dt>
                            <dd>{{ $selected->contact_email ?: '—' }} @if ($selected->contact_email)<a class="lw-mini" href="mailto:{{ $selected->contact_email }}" data-lw-mail-open>Escribir</a>@endif</dd>
                            <dt>Sitio web</dt>
                            @php $custWeb = $selected->contact_website ? null : optional($selected->customer)->website; @endphp
                            <dd>@if ($custWeb){{ preg_replace('#^https?://(www\.)?#i', '', rtrim($custWeb, '/')) }} <span class="lw-from-cust">del cliente</span>@elseif ($selected->contact_website)<a class="lw-mini" href="{{ $selected->contact_website }}" target="_blank" rel="noopener noreferrer">{{ preg_replace('#^https?://(www\.)?#i', '', rtrim($selected->contact_website, '/')) }}</a>@else —@endif</dd>
                        </dl>
                        @php $lwMatches = \App\Http\Controllers\Backend\Crm\LeadContactLookupController::matchesFor($selected); @endphp
                        @if ($lwMatches)
                            <div class="lw-match" data-lw-matches>
                                <p class="lw-match-h">Coincidencias</p>
                                @foreach ($lwMatches as $lwLabel => $lwItems)
                                    <div class="lw-match-g">
                                        <span class="lw-match-l">{{ $lwLabel }}</span>
                                        <div class="lw-match-chips">
                                            @foreach ($lwItems as $it)
                                                <a class="lw-chip-m" href="{{ $it['url'] }}" title="{{ $it['subtitle'] }}" @if ($it['type'] !== 'lead') target="_blank" rel="noopener" @endif>
                                                    <em class="lw-tb lw-tb--{{ $it['type'] }}">{{ ['cliente' => 'Cliente', 'lead' => 'Lead', 'proveedor' => 'Proveedor'][$it['type']] }}</em>
                                                    <span>{{ $it['title'] }}@if (! empty($it['extra'])) · {{ $it['extra'] }}@endif</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <details class="lw-edit" data-lw-edit @if ($errors->hasAny(['name', 'company', 'position', 'phone', 'whatsapp', 'email', 'website'])) open @endif>
                            <summary class="erp-btn erp-btn--sm">Editar contacto</summary>
                            <form method="POST" action="{{ route('admin.leads-inbox.contact.update', $selected) }}" class="lw-edit-form" autocomplete="off"
                                  data-lw-lookup-url="{{ route('admin.leads-inbox.contact.lookup') }}" data-lw-lead="{{ $selected->id }}"
                                  @if (! $selected->customer_id && \Illuminate\Support\Facades\Route::has('admin.leads-inbox.customer.store')) data-lw-link-url="{{ route('admin.leads-inbox.customer.store', $selected) }}" @endif>
                                @csrf @method('PUT')
                                <label>Nombre <input class="erp-input" type="text" name="name" maxlength="150" value="{{ old('name', $selected->contact_name) }}"></label>
                                <label>Cargo <input class="erp-input" type="text" name="position" maxlength="120" value="{{ old('position', $selected->contact_position) }}" placeholder="Ej. Contacto, Compras, Gerente de mantenimiento"></label>
                                <div class="lw-lk"><label>Empresa <input class="erp-input" type="text" name="company" maxlength="150" value="{{ old('company', $selected->contact_company ?: optional($selected->customer)->company) }}" placeholder="Nombre de la empresa" data-lw-lookup="company"></label><div class="lw-lk-dd" hidden></div></div>
                                <div class="lw-lk"><label>Teléfono <input class="erp-input" type="text" name="phone" maxlength="40" inputmode="tel" value="{{ old('phone', $selected->contact_phone) }}" placeholder="449 123 4567" data-lw-lookup="phone"></label><div class="lw-lk-dd" hidden></div></div>
                                <label>WhatsApp <input class="erp-input" type="text" name="whatsapp" maxlength="40" inputmode="tel" value="{{ old('whatsapp', $selected->contact_whatsapp) }}" placeholder="Vacío = el mismo que el teléfono"></label>
                                <div class="lw-lk"><label>Correo <input class="erp-input" type="email" name="email" maxlength="150" value="{{ old('email', $selected->contact_email) }}" placeholder="correo@empresa.com" data-lw-lookup="email"></label><div class="lw-lk-dd" hidden></div></div>
                                <label>Sitio web <input class="erp-input" type="text" name="website" maxlength="255" value="{{ old('website', $selected->contact_website) }}" placeholder="www.empresa.com"></label>
                                <p class="lw-muted">Sin lada se asume México (+52).</p>
                                <div class="lw-pane-foot"><button class="erp-btn erp-btn--primary erp-btn--sm" type="submit">Guardar datos</button></div>
                            </form>
                        </details>
                        {{-- Coincidencias y búsqueda de contacto existente: estilos y script propios (la ficha se reemplaza al cambiar de lead; el script se instala una sola vez y usa delegación). --}}
                        <style>
                            .lw-cargo-def { color: var(--erp-faint, #9ca3af); font-weight: 600; }
                            .lw-match { margin-top: 10px; padding: 8px 10px; border: 1px dashed var(--erp-line, #e5e7eb); border-radius: 10px; background: var(--erp-neu-bg, #f8fafc); display: grid; gap: 6px; }
                            .lw-match-h { margin: 0; font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--erp-muted, #6b7280); }
                            .lw-match-g { display: grid; gap: 4px; }
                            .lw-match-l { font-size: 11px; font-weight: 700; color: var(--erp-muted, #6b7280); }
                            .lw-match-chips { display: flex; flex-wrap: wrap; gap: 4px; }
                            .lw-chip-m { display: inline-flex; align-items: center; gap: 5px; max-width: 100%; padding: 3px 8px 3px 3px; border: 1px solid var(--erp-line, #e5e7eb); border-radius: 999px; background: var(--erp-surface, #fff); color: var(--erp-ink, #111827); font-size: 11.5px; font-weight: 600; text-decoration: none; }
                            .lw-chip-m span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                            .lw-chip-m:hover { border-color: var(--erp-accent, #ff6213); color: var(--erp-accent-dark, #c4480a); }
                            .lw-tb { flex-shrink: 0; font-style: normal; font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; padding: 2px 6px; border-radius: 999px; background: #e0e7ff; color: #3730a3; }
                            .lw-tb--cliente { background: #dcfce7; color: #166534; }
                            .lw-tb--proveedor { background: #fef3c7; color: #92400e; }
                            .lw-lk { position: relative; }
                            .lw-lk-dd { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 280px; overflow: auto; background: var(--erp-surface, #fff); border: 1px solid var(--erp-line, #e5e7eb); border-radius: 10px; box-shadow: 0 8px 24px rgba(16, 24, 40, .14); padding: 4px; }
                            .lw-lk-dd[hidden] { display: none; }
                            .lw-lk-it { display: grid; grid-template-columns: auto 1fr; gap: 2px 8px; align-items: start; padding: 6px; border-radius: 7px; cursor: pointer; }
                            .lw-lk-it:hover, .lw-lk-it.is-on { background: var(--erp-neu-bg, #f3f4f6); }
                            .lw-lk-it .lw-tb { grid-row: span 2; margin-top: 1px; }
                            .lw-lk-t { font-size: 12.5px; font-weight: 700; color: var(--erp-ink, #111827); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                            .lw-lk-s { font-size: 11px; color: var(--erp-muted, #6b7280); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                            .lw-lk-a { grid-column: 2; display: flex; flex-wrap: wrap; gap: 8px; margin-top: 2px; }
                            .lw-lk-a a, .lw-lk-a button { border: 0; padding: 0; background: none; cursor: pointer; font-size: 11px; font-weight: 700; color: var(--erp-accent-dark, #c4480a); text-decoration: none; }
                            .lw-lk-empty { margin: 0; padding: 6px; font-size: 11.5px; color: var(--erp-muted, #6b7280); }
                        </style>
                        <script>
                        (function () {
                            if (window.__lwContactLookup) return;
                            window.__lwContactLookup = true;
                            var LABEL = { cliente: 'Cliente', lead: 'Lead', proveedor: 'Proveedor' };
                            var timers = new WeakMap(), ctrls = new WeakMap();
                            function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
                            function ddOf(input) { var w = input.closest('.lw-lk'); return w && w.querySelector('.lw-lk-dd'); }
                            function hide(dd) { if (dd) { dd.hidden = true; dd.innerHTML = ''; } }
                            function enough(field, q) { return field === 'phone' ? q.replace(/\D+/g, '').length >= 4 : q.trim().length >= 2; }
                            function render(input, list) {
                                var dd = ddOf(input), form = input.form;
                                if (!dd) return;
                                if (!list.length) { dd.innerHTML = '<p class="lw-lk-empty">Sin coincidencias en clientes, leads ni proveedores.</p>'; dd.hidden = false; return; }
                                var canLink = form && form.getAttribute('data-lw-link-url');
                                dd.innerHTML = list.map(function (it, i) {
                                    return '<div class="lw-lk-it" data-i="' + i + '">' +
                                        '<em class="lw-tb lw-tb--' + esc(it.type) + '">' + esc(LABEL[it.type] || it.type) + '</em>' +
                                        '<span class="lw-lk-t">' + esc(it.title) + '</span>' +
                                        '<span class="lw-lk-s">' + esc(it.subtitle || '') + '</span>' +
                                        '<span class="lw-lk-a"><a href="' + esc(it.url) + '" target="_blank" rel="noopener" data-lk-open>Ver</a>' +
                                        (it.type === 'cliente' && canLink ? '<button type="button" data-lk-link="' + esc(it.id) + '">Ligar este lead al cliente</button>' : '') +
                                        '</span></div>';
                                }).join('');
                                dd.__items = list;
                                dd.hidden = false;
                            }
                            function search(input) {
                                var form = input.form, field = input.getAttribute('data-lw-lookup'), q = input.value || '';
                                if (!form || !enough(field, q)) { hide(ddOf(input)); return; }
                                var prev = ctrls.get(input); if (prev) prev.abort();
                                var ctrl = new AbortController(); ctrls.set(input, ctrl);
                                var url = form.getAttribute('data-lw-lookup-url') + '?field=' + encodeURIComponent(field) + '&q=' + encodeURIComponent(q) + '&lead=' + encodeURIComponent(form.getAttribute('data-lw-lead') || '');
                                fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl.signal, credentials: 'same-origin' })
                                    .then(function (r) { return r.ok ? r.json() : { suggestions: [] }; })
                                    .then(function (d) { if (document.activeElement === input || ddOf(input).contains(document.activeElement)) render(input, d.suggestions || []); })
                                    .catch(function () {});
                            }
                            document.addEventListener('input', function (e) {
                                var input = e.target;
                                if (!input.matches || !input.matches('[data-lw-lookup]')) return;
                                clearTimeout(timers.get(input));
                                timers.set(input, setTimeout(function () { search(input); }, 400));
                            });
                            document.addEventListener('keydown', function (e) {
                                if (e.key === 'Escape' && e.target.matches && e.target.matches('[data-lw-lookup]')) hide(ddOf(e.target));
                            });
                            document.addEventListener('mousedown', function (e) {
                                document.querySelectorAll('.lw-lk-dd:not([hidden])').forEach(function (dd) { if (!dd.closest('.lw-lk').contains(e.target)) hide(dd); });
                            });
                            document.addEventListener('click', function (e) {
                                var dd = e.target.closest && e.target.closest('.lw-lk-dd');
                                if (!dd) return;
                                var row = e.target.closest('.lw-lk-it');
                                if (!row || e.target.closest('[data-lk-open]')) return;
                                var it = (dd.__items || [])[+row.getAttribute('data-i')];
                                var input = dd.closest('.lw-lk').querySelector('[data-lw-lookup]');
                                var form = input && input.form;
                                if (!it || !input) return;
                                var link = e.target.closest('[data-lk-link]');
                                if (link) {
                                    if (!confirm('¿Ligar este lead al cliente "' + it.title + '"?')) return;
                                    link.disabled = true;
                                    var body = new FormData();
                                    body.append('_token', form.querySelector('input[name="_token"]').value);
                                    body.append('link_customer_id', it.id);
                                    if (/[?&]embed=1\b/.test(location.search)) body.append('embed', '1'); // Ficha del lead del Embudo: sigue incrustada
                                    fetch(form.getAttribute('data-lw-link-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, d: d }; }); })
                                        .then(function (res) {
                                            if (res.ok && res.d.redirect) { location.href = res.d.redirect; return; }
                                            link.disabled = false;
                                            alert(res.status === 403 ? 'No tienes permiso para ligar leads a clientes.' : (res.d.message || 'No se pudo ligar el lead al cliente.'));
                                        })
                                        .catch(function () { link.disabled = false; alert('No se pudo ligar el lead al cliente.'); });
                                    return;
                                }
                                var field = input.getAttribute('data-lw-lookup');
                                var value = field === 'company' ? (it.company || it.title) : (field === 'phone' ? it.phone : it.email);
                                if (value) input.value = value;
                                var name = form && form.querySelector('input[name="name"]');
                                if (name && !name.value.trim() && it.name && field !== 'company') name.value = it.name;
                                hide(dd);
                                input.focus();
                            });
                        })();
                        </script>
                        </div>
                    </details>

                    @include('admin.leads-inbox.partials._lead_tags', ['lead' => $selected])
                    @include('admin.leads-inbox.partials._lead_audiences', ['audiences' => $leadAudiences ?? null])
                    <details class="lw-card lw-sec" data-sec="lead" open>
                        <summary class="lw-sec-h"><h3>Lead</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        <form method="POST" action="{{ route('admin.leads-inbox.stage.update', $selected) }}" class="lw-field">
                            @csrf
                            <label>Etapa (Embudo de Venta)
                                <select class="erp-select" name="pipeline_stage_id" onchange="this.form.submit()">
                                    @foreach ($pipeStages ?? \App\Support\LeadStages::stages($selected) as $ps)
                                        <option value="{{ $ps->id }}" @selected(($curStage ?? \App\Support\LeadStages::current($selected))?->id === $ps->id)>{{ $ps->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </form>
                        <form method="POST" action="{{ route('admin.leads-inbox.assign', $selected) }}" class="lw-field">
                            @csrf
                            <label>Responsable
                                <select class="erp-select" name="assigned_to" onchange="this.form.submit()">
                                    <option value="">Sin asignar</option>
                                    @foreach ($users as $u)
                                        <option value="{{ $u->id }}" @selected((string) $selected->assigned_to === (string) $u->id)>{{ $u->first_name }} {{ $u->last_name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </form>
                        <dl class="lw-kv"><dt>Creado</dt><dd>{{ optional($selected->created_at)->format('d/m/Y H:i') }}</dd></dl>
                        </div>
                    </details>

                    @include('admin.leads-inbox._deal', ['lead' => $selected, 'users' => $users])
                    @include('admin.leads-inbox._cross_inbox', ['lead' => $selected])

                    <details class="lw-card lw-sec" data-sec="origen">
                        <summary class="lw-sec-h"><h3>Origen</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        <dl class="lw-kv">
                            @php $llego = $selected->channel_label ?: optional($selected->customer)->channel_label; @endphp
                            <dt>Llegó por</dt><dd>{{ $llego ?: '—' }}@if ($llego && ! $selected->channel_label) <span class="lw-from-cust">del cliente</span>@endif</dd>
                            <dt>Fuente</dt><dd>{{ $selected->source_label }}@if ($selected->utm_source) · {{ $selected->utm_source }}@endif</dd>
                            <dt>Campaña</dt><dd>{{ $selected->utm_campaign ?: '—' }}</dd>
                            <dt>Palabra clave</dt><dd>{{ $selected->utm_term ?: '—' }}</dd>
                            <dt>GCLID capturado</dt><dd>{{ $clickLabel }}</dd>
                        </dl>
                        </div>
                    </details>

                    @if (isset($leadQuotes) && $leadQuotes !== null)
                    @php($canFollowQuote = (bool) auth()->user()?->hasPermission('leads-inbox', 'create'))
                    <details class="lw-card lw-sec lw-lq" data-sec="cotizaciones">
                        <summary class="lw-sec-h"><h3>Cotizaciones del cliente ({{ $leadQuotes->count() }})</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        <style>
                            .lw-lq-row { align-items: flex-start; }
                            .lw-lq-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
                            .lw-lq-main .lw-deal-quote-meta { display: block; }
                            .lw-lq-side { flex: none; display: flex; align-items: center; }
                            .lw-lq-side form { margin: 0; }
                            .lw-lq-tag { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; white-space: nowrap; text-decoration: none; }
                            .lw-lq-tag--deal { background: #e8f1fd; color: #1d4ed8; }
                            .lw-lq-tag--follow { background: #e8f7ee; color: #15803d; }
                            .lw-lq .lw-deal-quote.lw-lq-more { display: none; }
                            .lw-lq.is-all .lw-deal-quote.lw-lq-more { display: flex; }
                            .lw-lq.is-all [data-lq-toggle] { display: none; }
                            [data-theme="dark"] .lw-lq-tag--deal { background: rgba(59, 130, 246, .16); color: #93c5fd; }
                            [data-theme="dark"] .lw-lq-tag--follow { background: rgba(34, 197, 94, .14); color: #86efac; }
                        </style>
                        @forelse ($leadQuotes as $q)
                            @php($qDeal = $q->deals->first())
                            <div class="lw-deal-quote lw-lq-row {{ $loop->index >= 5 ? 'lw-lq-more' : '' }}">
                                <div class="lw-lq-main">
                                    <a class="lw-mini" href="{{ route('admin.quotes.show', $q) }}">{{ $q->quote_number }}</a>
                                    <span class="lw-deal-quote-meta"><b>${{ number_format((float) $q->total, 2) }} {{ $q->currency ?: 'MXN' }}</b> · {{ \App\Models\Quote::statusLabel((string) $q->status) }}</span>
                                    <span class="lw-deal-quote-meta">Válida hasta {{ $q->valid_until ? $q->valid_until->format('d/m/Y') : '—' }}</span>
                                </div>
                                <div class="lw-lq-side">
                                    @if ($qDeal)
                                        <a class="lw-lq-tag lw-lq-tag--deal" href="{{ route('admin.deals.show', $qDeal) }}">En negocio {{ $qDeal->folio ?: '#' . $qDeal->id }}</a>
                                    @elseif ((int) $q->lead_id === (int) $selected->id)
                                        <span class="lw-lq-tag lw-lq-tag--follow">En seguimiento</span>
                                    @elseif ($canFollowQuote)
                                        <form method="POST" action="{{ route('admin.quotes.follow-up', $q) }}">
                                            @csrf
                                            <button type="submit" class="erp-btn erp-btn--sm">Dar seguimiento</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="lw-muted">Este contacto no tiene cotizaciones.</p>
                        @endforelse
                        @if ($leadQuotes->count() > 5)
                            <button type="button" class="erp-btn erp-btn--sm" data-lq-toggle onclick="this.closest('.lw-lq').classList.add('is-all')">Ver todas ({{ $leadQuotes->count() }})</button>
                        @endif
                        </div>
                    </details>
                    @endif

                    @php($leadNotes = $selected->noteEntries->sortByDesc('id')->values())
                    <details class="lw-card lw-sec lw-notes" data-sec="notas" @if ($errors->has('body') || old('body')) open data-force-open @endif>
                        <summary class="lw-sec-h"><h3>Notas @if ($leadNotes->count())({{ $leadNotes->count() }})@endif</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        <form method="POST" action="{{ route('admin.leads-inbox.notes.store', $selected) }}">
                            @csrf
                            <textarea class="erp-input" name="body" rows="3" placeholder="Escribe una nota interna…" required>{{ old('body') }}</textarea>
                            <div class="lw-pane-foot"><button class="erp-btn erp-btn--primary erp-btn--sm" type="submit">Guardar nota</button></div>
                        </form>
                        @if ($leadNotes->count())
                            <style>
                                .lw-note-list { list-style: none; margin: 12px 0 0; padding: 0; max-height: 320px; overflow-y: auto; }
                                .lw-note-item { padding: 8px 10px; border-radius: 8px; background: #fffbea; border: 1px solid #f6e3a1; font-size: 13px; color: var(--erp-ink); }
                                .lw-note-item + .lw-note-item { margin-top: 8px; }
                                .lw-note-item p { margin: 0 0 4px; word-break: break-word; }
                                .lw-note-item span { font-size: 11px; color: var(--erp-muted); }
                                [data-theme="dark"] .lw-note-item { background: rgba(250, 204, 21, .08); border-color: rgba(250, 204, 21, .25); }
                            </style>
                            <ul class="lw-note-list">
                                @foreach ($leadNotes as $n)
                                    <li class="lw-note-item">
                                        <p>{!! nl2br(e($n->body)) !!}</p>
                                        <span>{{ $n->author ? (trim($n->author->first_name . ' ' . $n->author->last_name) ?: $n->author->email) : 'Sistema' }} · {{ $n->created_at?->format('d/m/Y H:i') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        </div>
                    </details>

                    <details class="lw-card lw-sec" data-sec="tarea" open>
                        <summary class="lw-sec-h"><h3>Tareas @if ($openTasks->count())({{ $openTasks->count() }})@endif</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
                        <div class="lw-sec-b">
                        @forelse ($openTasks as $t)
                            <a class="lw-task {{ $loop->first ? 'is-next' : '' }}" href="{{ route('admin.tasks.show', $t) }}">
                                @if ($loop->first && $openTasks->count() > 1)<em class="lw-task-tag">Próxima</em>@endif
                                <b>{{ $t->title }}</b>
                                <span>Vence {{ $t->due_at ? $t->due_at->format('d/m/Y H:i') : 'sin fecha' }}@if ($t->due_at && $t->due_at->isPast()) · <i class="lw-task-late">vencida</i>@endif · {{ $t->assignee?->first_name ?? 'Sin responsable' }}</span>
                            </a>
                        @empty
                            <p class="lw-muted">Sin tareas pendientes.</p>
                        @endforelse
                        <button type="button" class="erp-btn erp-btn--sm lw-newtask" data-task-modal-open="lead">+ Crear tarea</button>
                        </div>
                    </details>

                    @includeIf('admin.leads-inbox._log', ['lead' => $selected])

                    @if ($selected->customer_id)
                        <div class="lw-cta">
                            <a class="erp-btn" href="{{ route('admin.clients.information', $selected->customer_id) }}">Ver cliente</a>
                        </div>
                    @endif
                @endif
            </aside>
        </div>
        @endif

        @if ($selected && ! $isBoard)
            @include('admin.leads-inbox.partials._email_modal', ['lead' => $selected, 'emailCompose' => $emailCompose ?? null])
        @endif
    </div>

    {{-- Lo que depende del lead y vive fuera del shell: lead-switch.js lo reemplaza al cambiar de chat sin recargar. --}}
    <div data-lw-lead-extra>
    @if ($selected)
        @include('admin.tasks._form_modal', [
            'mode' => 'lead',
            'users' => $users,
            'action' => route('admin.leads-inbox.task.store', $selected),
            'eyebrow' => 'Lead · ' . $selected->display_name,
            'modalTitle' => 'Nueva tarea del lead',
            'relatedLabel' => 'Lead ' . $selected->display_name,
            'defaultAssignee' => $selected->assigned_to ?: auth()->id(),
        ])
        {{-- El compositor de WhatsApp vive en resources/js/admin/lead-composer.js. --}}
        @if (session('composer_tab') === 'whatsapp')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    var composer = document.querySelector('[data-lw-composer]');
                    var tab = composer && composer.querySelector('.lw-tabs [data-tab="whatsapp"]');
                    if (tab) tab.click();
                    if (composer) composer.scrollIntoView({ block: 'nearest' });
                });
            </script>
        @endif
    @endif
    </div>
@endsection
