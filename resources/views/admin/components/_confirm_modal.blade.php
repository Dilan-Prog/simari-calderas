{{--
    Ventana de confirmación / aviso global (mismo estilo que los modales
    .del-confirm-* del panel). Reemplaza confirm() y alert() del navegador:

        window.eqConfirm({ title, message, confirmText, cancelText, tone: 'primary'|'danger'|'info' }) → Promise<boolean>
        window.eqAlert({ title, message, okText, tone }) → Promise<void>

    Se incluye una vez en admin.layouts.master.
--}}
<div id="eqConfirmModal" class="del-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="eqConfirmTitle" style="z-index:100050">
    <div class="del-confirm-box" style="max-width:440px">
        <div class="del-confirm-icon-wrap" id="eqConfirmIcon"></div>
        <h2 class="del-confirm-title" id="eqConfirmTitle"></h2>
        <p class="del-confirm-desc" id="eqConfirmMsg" style="white-space:pre-line"></p>
        <div class="del-confirm-actions">
            <button type="button" class="button-secondary size-adjustment" id="eqConfirmCancel">Cancelar</button>
            <button type="button" class="button-primary size-adjustment" id="eqConfirmOk">Aceptar</button>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.eqConfirm) return;
    var ICONS = {
        danger: '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
        primary: '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>',
        info: '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>'
    };
    var modal = document.getElementById('eqConfirmModal');
    var title = document.getElementById('eqConfirmTitle');
    var msg = document.getElementById('eqConfirmMsg');
    var icon = document.getElementById('eqConfirmIcon');
    var okBtn = document.getElementById('eqConfirmOk');
    var cancelBtn = document.getElementById('eqConfirmCancel');
    var resolver = null;

    function close(result) {
        modal.classList.remove('active');
        document.removeEventListener('keydown', onKey, true);
        var r = resolver; resolver = null;
        if (r) r(result);
    }
    function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); close(false); }
        else if (e.key === 'Enter') { e.preventDefault(); close(true); }
    }
    function open(opts, isAlert) {
        opts = typeof opts === 'string' ? { message: opts } : (opts || {});
        if (resolver) close(false);
        var tone = opts.tone || (isAlert ? 'info' : 'primary');
        title.textContent = opts.title || (isAlert ? 'Aviso' : '¿Continuar?');
        msg.textContent = opts.message || '';
        msg.style.display = opts.message ? '' : 'none';
        icon.innerHTML = ICONS[tone] || ICONS.primary;
        icon.style.background = { info: '#dcfce7', primary: '#fff1e8' }[tone] || '';
        okBtn.textContent = opts.confirmText || opts.okText || (isAlert ? 'Entendido' : 'Aceptar');
        okBtn.classList.toggle('delete-confirmation-modal-button', tone === 'danger');
        cancelBtn.textContent = opts.cancelText || 'Cancelar';
        cancelBtn.style.display = isAlert ? 'none' : '';
        modal.classList.add('active');
        document.addEventListener('keydown', onKey, true);
        setTimeout(function () { okBtn.focus(); }, 30);
        return new Promise(function (resolve) { resolver = resolve; });
    }

    okBtn.addEventListener('click', function () { close(true); });
    cancelBtn.addEventListener('click', function () { close(false); });
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) close(false); });

    window.eqConfirm = function (opts) { return open(opts, false); };
    window.eqAlert = function (opts) { return open(opts, true).then(function () {}); };
})();
</script>
