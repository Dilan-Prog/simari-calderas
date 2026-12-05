{{--
    Modal de confirmación de «Cerrar conversación» (sustituye al confirm() del navegador).
    Cualquier <form data-lw-close-confirm> lo abre al enviarse; «Sí, cerrar» envía el formulario.
    Delegado en document: sigue funcionando aunque el refresco de la bandeja reemplace el HTML.
--}}
<dialog class="lwcm" id="lwCloseModal" aria-labelledby="lwCloseModalTitle" aria-describedby="lwCloseModalText">
    <div class="lwcm-card">
        <div class="lwcm-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="m9 10 2 2 4-4"/></svg>
        </div>
        <h3 class="lwcm-title" id="lwCloseModalTitle">¿Cerrar esta conversación?</h3>
        <p class="lwcm-text" id="lwCloseModalText"><span data-lwcm-name></span>Saldrá de la bandeja y de los contadores.</p>
        <ul class="lwcm-points">
            <li><span class="lwcm-dot"></span>Vuelve sola en cuanto el cliente escriba o llame de nuevo.</li>
            <li><span class="lwcm-dot"></span>No cambia su etapa en el embudo ni su responsable.</li>
            <li><span class="lwcm-dot"></span>La puedes ver y reabrir desde el filtro «Cerradas».</li>
        </ul>
        <div class="lwcm-actions">
            <button type="button" class="lwcm-btn lwcm-btn--ghost" data-lwcm-cancel>Cancelar</button>
            <button type="button" class="lwcm-btn lwcm-btn--primary" data-lwcm-ok>Sí, cerrar conversación</button>
        </div>
    </div>
</dialog>

<style>
    .lwcm { border: 0; padding: 0; background: transparent; max-width: calc(100vw - 32px); width: 420px; overflow: visible; }
    .lwcm::backdrop { background: rgba(17, 19, 22, .45); backdrop-filter: blur(3px); }
    .lwcm[open] .lwcm-card { animation: lwcm-in .18s ease-out; }
    @keyframes lwcm-in { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }
    .lwcm-card { background: #fff; color: #17191c; border-radius: 16px; padding: 26px 24px 20px; box-shadow: 0 24px 60px rgba(0,0,0,.22); text-align: center; font-family: inherit; }
    .lwcm-icon { width: 54px; height: 54px; margin: 0 auto 14px; border-radius: 50%; display: grid; place-items: center; background: #fff1e8; color: #ff6213; }
    .lwcm-icon svg { width: 26px; height: 26px; }
    .lwcm-title { margin: 0 0 6px; font-size: 18px; font-weight: 800; }
    .lwcm-text { margin: 0 0 14px; font-size: 14px; color: #4b5563; line-height: 1.45; }
    .lwcm-text [data-lwcm-name]:not(:empty) { display: block; font-weight: 700; color: #17191c; margin-bottom: 2px; }
    .lwcm-points { list-style: none; margin: 0 0 20px; padding: 12px 14px; border-radius: 12px; background: #f6f7f9; text-align: left; font-size: 13px; color: #374151; }
    .lwcm-points li { display: flex; gap: 9px; align-items: flex-start; padding: 3px 0; line-height: 1.4; }
    .lwcm-dot { flex: 0 0 7px; height: 7px; margin-top: 6px; border-radius: 50%; background: #ff6213; }
    .lwcm-actions { display: flex; gap: 10px; }
    .lwcm-btn { flex: 1; border-radius: 10px; padding: 11px 14px; font-size: 14px; font-weight: 700; cursor: pointer; border: 1px solid transparent; transition: background .15s, border-color .15s; font-family: inherit; }
    .lwcm-btn--ghost { background: #fff; border-color: #e3e5e8; color: #374151; }
    .lwcm-btn--ghost:hover { background: #f3f4f6; }
    .lwcm-btn--primary { background: #ff6213; color: #fff; }
    .lwcm-btn--primary:hover { background: #e0520a; }
    .lwcm-btn:focus-visible { outline: 2px solid #ff6213; outline-offset: 2px; }
    .lwcm-btn[disabled] { opacity: .7; cursor: progress; }
    .lw-shell[data-theme="dark"] .lwcm-card{ background: #1e2126; color: #eef0f3; }
    .lw-shell[data-theme="dark"] .lwcm-title,
    .lw-shell[data-theme="dark"] [data-lwcm-name]{ color: #eef0f3; }
    .lw-shell[data-theme="dark"] .lwcm-text{ color: #b4bac3; }
    .lw-shell[data-theme="dark"] .lwcm-points{ background: #272b31; color: #cfd3d9; }
    .lw-shell[data-theme="dark"] .lwcm-btn--ghost{ background: #272b31; border-color: #363b42; color: #e5e7eb; }
    .lw-shell[data-theme="dark"] .lwcm-icon{ background: rgba(255,98,19,.15); }
</style>

<script>
(function () {
    if (window.__lwCloseModal) return;
    window.__lwCloseModal = true;
    let pending = null;

    const dlg = () => document.getElementById('lwCloseModal');

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-lw-close-confirm')) return;
        if (form.__lwConfirmed) return; // ya confirmado: dejar pasar
        const d = dlg();
        if (!d || typeof d.showModal !== 'function') return; // sin <dialog>: envía directo
        e.preventDefault();
        pending = form;
        const nameEl = d.querySelector('[data-lwcm-name]');
        if (nameEl) nameEl.textContent = form.getAttribute('data-lw-close-confirm') || '';
        const ok = d.querySelector('[data-lwcm-ok]');
        ok.disabled = false;
        ok.textContent = 'Sí, cerrar conversación';
        d.showModal();
        setTimeout(() => ok.focus(), 30);
    }, true);

    document.addEventListener('click', function (e) {
        const d = dlg();
        if (!d || !d.open) return;
        if (e.target.closest('[data-lwcm-cancel]') || e.target === d) {
            d.close();
            pending = null;
        } else if (e.target.closest('[data-lwcm-ok]') && pending) {
            const ok = e.target.closest('[data-lwcm-ok]');
            ok.disabled = true;
            ok.textContent = 'Cerrando…';
            pending.__lwConfirmed = true;
            if (typeof pending.requestSubmit === 'function') pending.requestSubmit(); else pending.submit();
        }
    });
})();
</script>
