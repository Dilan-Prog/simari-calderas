{{--
    «Dar seguimiento»: pide confirmación con el modal del sistema (window.eqConfirm,
    admin.components._confirm_modal) antes de enviar los formularios
    .js-quote-followup-form (POST a admin.quotes.follow-up). Se incluye una vez por vista.
--}}
<script>
(function () {
    'use strict';
    var MSG = {
        title: 'Dar seguimiento',
        message: 'Se creará (o usará) el lead del cliente en la Bandeja de leads, un negocio con esta cotización y una tarea de seguimiento a 3 días.',
        confirmText: 'Dar seguimiento',
        tone: 'primary'
    };

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.classList || !form.classList.contains('js-quote-followup-form')) return;
        if (form.dataset.confirmed === '1') return;
        e.preventDefault();

        var ask = typeof window.eqConfirm === 'function'
            ? window.eqConfirm(MSG)
            : Promise.resolve(window.confirm(MSG.message));

        ask.then(function (ok) {
            if (!ok) return;
            form.dataset.confirmed = '1';
            var btn = form.querySelector('button[type="submit"]');
            if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
            form.submit();
        });
    });
})();
</script>
