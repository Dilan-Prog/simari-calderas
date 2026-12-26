/**
 * resources/views/frontend/shop/checkout/index.blade.php -- intercepta el
 * submit del formulario de "Método de pago" cuando el método elegido es
 * Mercado Pago, que hoy se ofrece como 2 radios independientes que comparten
 * el mismo payment_method_id (ver index.blade.php, sección "Método de
 * pago"):
 *
 *  - data-mp-flow="card": Tarjeta de crédito/débito, vía Mercado Pago
 *    Checkout API/CardForm (mercadopago-checkout.js) -- se monta inline en
 *    esta misma página (fetch con Accept: application/json contra
 *    checkout.confirm, que ya rama a este shape para Mercado Pago).
 *  - data-mp-flow="checkout_pro": Wallet/Efectivo/Transferencia/Mercado
 *    Crédito, 100% redirect al entorno hospedado de Mercado Pago
 *    (checkoutPro(), ya probado en vivo). El submit del formulario, en este
 *    flujo, hace 2 llamadas encadenadas: (1) checkout.confirm crea el
 *    pedido + el/los cobro(s), (2) checkoutPro() crea la preferencia real de
 *    MP y regresa su URL hospedada -- se navega ahí con una redirección de
 *    página completa.
 *
 * Un hidden input (#mpPaymentFlow) sincroniza cuál de los 2 sub-flujos está
 * activo antes de cada submit -- CheckoutController::confirm() lo lee para
 * ramificar. Cualquier otro método de pago sigue el POST clásico de
 * siempre -- cero cambio de comportamiento para transferencia/referencia/
 * crédito/otro.
 */

function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

function init() {
    const form = document.getElementById('paymentForm');
    if (!form) return;

    const mpMethodId = form.dataset.mpMethodId;
    const flowInput = document.getElementById('mpPaymentFlow');
    if (!mpMethodId || !flowInput) return; // No hay método Mercado Pago activo -- nada que interceptar.

    const actionsWrap = document.getElementById('paymentActionsWrap');
    const cardPanel = document.getElementById('mpCardPanel');
    const cardContainer = document.getElementById('mpCardContainer');
    const checkoutProPanel = document.getElementById('mpCheckoutProPanel'); // puede no existir (carrito con split de MSI)
    const submitBtn = document.getElementById('paymentSubmitBtn');
    const submitBtnLabel = document.getElementById('paymentSubmitBtnLabel');
    const errorBox = document.getElementById('mpInlineError');

    if (!actionsWrap) return;

    const originalLabel = submitBtnLabel ? submitBtnLabel.textContent : '';
    let cardFormStarted = false;

    // Los radios viven FUERA de <form id="paymentForm"> (asociados vía el
    // atributo form="paymentForm") -- ver el comentario en index.blade.php
    // sobre por qué (evitar anidar el <form> que mercadopago-checkout.js
    // inyecta dentro de #mpCardContainer). form.querySelector() solo busca
    // descendientes del DOM, así que aquí se consulta document en su lugar.
    function checkedMpRadio() {
        return document.querySelector('input[name="payment_method_id"][data-mp-radio]:checked');
    }

    // null cuando el método marcado NO es ninguno de los 2 sub-flujos de
    // Mercado Pago (ej. transferencia) -- el submit clásico sigue su curso.
    function currentFlow() {
        const radio = checkedMpRadio();
        return radio ? radio.dataset.mpFlow : null;
    }

    function syncFlowInput() {
        const flow = currentFlow();
        if (flow) flowInput.value = flow;
    }

    function syncSubmitLabel() {
        if (!submitBtnLabel) return;
        const flow = currentFlow();
        if (flow === 'checkout_pro') {
            submitBtnLabel.textContent = 'Continuar a Mercado Pago';
        } else if (flow === 'card') {
            submitBtnLabel.textContent = 'Continuar con Mercado Pago';
        } else {
            submitBtnLabel.textContent = originalLabel;
        }
    }

    let stopFollowing = () => {};

    function showError(message) {
        if (!errorBox) return;
        errorBox.textContent = message;
        errorBox.style.display = 'block';
    }

    function hideError() {
        if (!errorBox) return;
        errorBox.style.display = 'none';
    }

    function deactivateCardFlow() {
        if (cardPanel) cardPanel.classList.remove('is-open');
        if (cardContainer) {
            // unmount() real (API del SDK de MP) ANTES de limpiar el HTML --
            // sin esto, el registro interno del SDK sigue viendo el CardForm
            // como "instanciado" y un remontaje posterior (el cliente vuelve
            // a elegir Tarjeta) devuelve la instancia vieja en vez de crear
            // una real, dejando el campo de tarjeta sin su iframe seguro.
            window.MercadoPagoCardForm?.unmount?.(cardContainer);
            cardContainer.innerHTML = '';
        }
        cardFormStarted = false;
    }

    function deactivateCheckoutProFlow() {
        if (checkoutProPanel) checkoutProPanel.classList.remove('is-open');
    }

    // Solo cambia clases/visibilidad -- nunca dispara una petición de red,
    // así es seguro llamarla en cualquier momento (incluso con la sección
    // de Pago todavía colapsada).
    function syncPanels() {
        const flow = currentFlow();

        if (flow === 'card') {
            deactivateCheckoutProFlow();
            if (cardPanel) cardPanel.classList.add('is-open');
            actionsWrap.style.display = 'none'; // el propio CardForm trae su botón de envío por cobro
        } else if (flow === 'checkout_pro') {
            deactivateCardFlow();
            if (checkoutProPanel) checkoutProPanel.classList.add('is-open');
            actionsWrap.style.display = '';
            // deactivateCardFlow() no toca este flag -- sin esto, el botón
            // queda deshabilitado para siempre si antes se llegó a iniciar
            // el flujo de Tarjeta (startCardFlow() lo deshabilita mientras
            // hace su propio fetch) y luego el cliente cambia de opinión.
            if (submitBtn) submitBtn.disabled = false;
        } else {
            deactivateCardFlow();
            deactivateCheckoutProFlow();
            actionsWrap.style.display = '';
            if (submitBtn) submitBtn.disabled = false;
        }
    }

    function startCardFlow() {
        if (cardFormStarted) return; // ya montado/en curso -- evita relanzarlo
        cardFormStarted = true;
        hideError();

        if (submitBtn) submitBtn.disabled = true;
        if (cardContainer) cardContainer.innerHTML = '<p class="mp-inline-loading">Preparando el pago con Mercado Pago…</p>';

        fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: new FormData(form),
        })
            .then(async (res) => {
                const data = await res.json().catch(() => ({}));

                if (!res.ok) {
                    const message = data.message || 'No se pudo iniciar el pago. Intenta de nuevo.';
                    deactivateCardFlow();
                    showError(message);
                    if (submitBtn) submitBtn.disabled = false;
                    return;
                }

                window.MercadoPagoCardForm.render(cardContainer, data).catch(() => {
                    // El propio render() ya deja un mensaje de error dentro
                    // del contenedor -- aquí solo se re-habilita el botón
                    // por si el cliente reintenta (el panel se queda abierto).
                    if (submitBtn) submitBtn.disabled = false;
                });
            })
            .catch(() => {
                deactivateCardFlow();
                showError('No se pudo conectar con el servidor. Intenta de nuevo.');
                if (submitBtn) submitBtn.disabled = false;
            });
    }

    // 2º paso del flujo "checkout_pro": pide a Mercado Pago la página de pago y
    // lleva ahí esta misma pestaña (sin ventana emergente: el navegador puede
    // bloquearla y en el celular se pierde). Al terminar, Mercado Pago regresa
    // a thanks(), que confirma el pago o deja el pedido listo para reintentar.
    function goToCheckoutPro(checkoutProUrl) {
        fetch(checkoutProUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
        })
            .then(async (res) => {
                const data = await res.json().catch(() => ({}));

                if (!res.ok || !data.redirectUrl) {
                    throw new Error(data.message || 'No se pudo iniciar el pago.');
                }

                window.location.href = data.redirectUrl;
            })
            .catch((err) => {
                if (submitBtn) submitBtn.disabled = false;
                syncSubmitLabel();
                showError(err.message || 'No se pudo conectar con el servidor.');
            });
    }

    // «Atrás» desde Mercado Pago puede traer esta página congelada, con el
    // botón deshabilitado: se recarga y el servidor decide qué mostrar.
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) window.location.reload();
    });

    document.querySelectorAll('input[name="payment_method_id"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            hideError();

            // Ancla de scroll: colapsar el panel de Tarjeta (CardForm, bastante
            // alto) al elegir Mercado Pago -- o viceversa -- encoge/estira el
            // contenido ARRIBA del scroll actual. El navegador conserva el
            // mismo scrollTop en píxeles, pero como el contenido de arriba ya
            // no mide lo mismo, ese píxel pasa a corresponder a otra parte de
            // la página -- se ve como si "la pantalla saltara" sin que el
            // usuario haya scrolleado. Se fija el radio recién elegido en el
            // mismo punto visual del viewport antes/después del cambio.
            const anchor = radio.closest('.checkout-payment-method-group') || radio;
            const beforeTop = anchor.getBoundingClientRect().top;

            syncFlowInput();
            syncSubmitLabel();
            syncPanels();
            if (currentFlow() === 'card') startCardFlow();

            // El panel anima su altura .26s (ver checkout.css): se corrige en
            // cada cuadro para que no se note ningún brinco. Si el cliente
            // hace scroll mientras tanto, manda él.
            const stopAt = performance.now() + 320;
            let cancelled = false;
            const cancel = () => { cancelled = true; };
            stopFollowing(); // un cambio rápido no debe pelear con el anterior
            stopFollowing = cancel;
            const events = ['wheel', 'touchmove'];
            events.forEach((n) => window.addEventListener(n, cancel, { passive: true, once: true }));
            const correct = () => {
                const delta = anchor.getBoundingClientRect().top - beforeTop;
                if (!cancelled && Math.abs(delta) >= 1) window.scrollBy({ top: delta, behavior: 'instant' });
                if (!cancelled && performance.now() < stopAt) requestAnimationFrame(correct);
                else events.forEach((n) => window.removeEventListener(n, cancel));
            };
            requestAnimationFrame(correct);
        });
    });
    syncFlowInput();
    syncSubmitLabel();
    syncPanels();

    form.addEventListener('submit', (e) => {
        const flow = currentFlow();
        if (!flow) return; // Otro método de pago -- deja el submit clásico seguir su curso.

        e.preventDefault();

        if (flow === 'card') {
            startCardFlow(); // Normalmente ya está en curso (actionsWrap oculto) -- guard por si acaso.
            return;
        }

        // flow === 'checkout_pro': crea el pedido + el cobro (mismo endpoint
        // de siempre, checkout.confirm) y, si todo sale bien, encadena el
        // 2º paso ya probado en vivo (checkoutPro()).
        hideError();
        if (submitBtn) submitBtn.disabled = true;

        fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: new FormData(form),
        })
            .then(async (res) => {
                const data = await res.json().catch(() => ({}));

                if (!res.ok) {
                    showError(data.message || 'No se pudo iniciar el pago. Intenta de nuevo.');
                    if (submitBtn) submitBtn.disabled = false;
                    return;
                }

                if (data.flow === 'checkout_pro' && data.checkoutProUrl) {
                    if (submitBtnLabel) submitBtnLabel.textContent = 'Abriendo Mercado Pago…';
                    goToCheckoutPro(data.checkoutProUrl);
                    return;
                }

                if (submitBtn) submitBtn.disabled = false;
            })
            .catch(() => {
                showError('No se pudo conectar con el servidor. Intenta de nuevo.');
                if (submitBtn) submitBtn.disabled = false;
            });
    });

    // Tarjeta es el sub-flujo pre-seleccionado por defecto -- en vez de
    // pedir un clic extra antes de mostrar el CardForm, se arma solo apenas
    // la sección de Pago queda abierta (llamado desde checkout-accordion.js,
    // con guard propio vía cardFormStarted para no relanzarse).
    window.CheckoutPaymentFlow = {
        autoStartIfMercadoPago() {
            syncPanels();
            if (currentFlow() === 'card') startCardFlow();
        },
    };
}

document.addEventListener('DOMContentLoaded', init);
