/**
 * Checkout de una sola página, tipo acordeón: Carrito / Dirección de envío /
 * Método de pago apilados en resources/views/frontend/shop/checkout/index.blade.php,
 * sin navegar entre URLs. Reemplaza el indicador de "pasos" horizontal que
 * usaba una página por paso.
 *
 * También absorbe la lógica que antes vivía inline en el ya eliminado
 * shipping.blade.php: selector de dirección guardada, modal real de
 * Agregar/Editar dirección, combos buscables (Estado/Uso CFDI/Régimen
 * Fiscal), toggle de factura, y la captura progresiva de contacto.
 */

// IMPORTANTE: este entry NO llama Alpine.start() -- en checkout/index.blade.php
// (donde vive este archivo) siempre se carga junto con mercadopago-checkout.js,
// que se declara antes en $shopVite y ya lo arranca ahí (también es el único
// script de pay-mercadopago.blade.php). Llamar Alpine.start() una segunda
// vez rompe Alpine (mismo criterio que pool-calculator.js).

function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

function initAccordion() {
    const root = document.getElementById('checkoutAccordion');
    if (!root) return;

    const sections = Array.prototype.slice.call(root.querySelectorAll('[data-accordion-section]'));
    const byName = {};
    sections.forEach((el) => { byName[el.dataset.accordionSection] = el; });

    // 3 piezas de estado independientes por sección -- separadas a propósito
    // (en vez de un solo string de estado) porque "abierta" y "completada"
    // no son excluyentes: reabrir Envío para editarlo mientras Pago sigue
    // sin confirmarse no debe hacer que Pago aparezca como "Completado".
    const unlocked = { cart: true, shipping: false, payment: false };
    const completed = { cart: false, shipping: false, payment: false };
    let openSection = 'cart';

    function render() {
        Object.keys(byName).forEach((key) => {
            const el = byName[key];
            const statusEl = el.querySelector('[data-accordion-status]');
            el.classList.remove('is-locked', 'is-open', 'is-complete');

            if (!unlocked[key]) {
                el.classList.add('is-locked');
                if (statusEl) statusEl.textContent = 'Pendiente';
            } else if (openSection === key) {
                el.classList.add('is-open');
                if (statusEl) statusEl.textContent = '';
            } else if (completed[key]) {
                el.classList.add('is-complete');
                if (statusEl) statusEl.textContent = 'Completado';
            } else if (statusEl) {
                statusEl.textContent = '';
            }
        });
    }

    // Mercado Pago es el método pre-seleccionado por defecto -- en vez de
    // pedir un clic extra en "Continuar con Mercado Pago" antes de mostrar
    // el formulario de tarjeta, el Brick se arma solo apenas la sección de
    // Pago queda abierta (ver window.CheckoutPaymentFlow en
    // checkout-payment.js, que ya trae su propio guard para no relanzarse
    // si ya está activo/en curso).
    function maybeAutoStartMercadoPago() {
        if (openSection === 'payment') {
            window.CheckoutPaymentFlow?.autoStartIfMercadoPago?.();
        }
    }

    function openOnly(name) {
        openSection = name;
        render();
        byName[name].scrollIntoView({ behavior: 'smooth', block: 'start' });
        maybeAutoStartMercadoPago();
    }

    // Estado inicial: si el cliente ya llenó envío antes en esta sesión
    // (recargó la página, volvió de un paso previo), saltar directo a Pago
    // en vez de forzarlo a recapturar todo.
    if (root.dataset.shippingCompleted === '1') {
        completed.cart = true;
        unlocked.shipping = true;
        completed.shipping = true;
        unlocked.payment = true;
        openSection = 'payment';
    } else if (root.dataset.directPurchase === '1') {
        // «Comprar ahora»: el producto ya se eligió en su ficha.
        completed.cart = true;
        unlocked.shipping = true;
        openSection = 'shipping';
    }
    render();
    maybeAutoStartMercadoPago();

    // Clic en el encabezado de una sección ya desbloqueada la abre (acordeón:
    // solo una sección abierta a la vez, las demás se colapsan).
    sections.forEach((section) => {
        const header = section.querySelector('[data-accordion-header]');
        if (!header) return;
        header.addEventListener('click', () => {
            const name = section.dataset.accordionSection;
            if (!unlocked[name] || openSection === name) return;
            openOnly(name);
        });
    });

    // Botón "Continuar a envío" del Carrito -- pura UI, ambas secciones ya
    // están renderizadas en la misma página, no hace falta pedir nada.
    root.querySelectorAll('[data-accordion-continue]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.accordionContinue;
            completed.cart = true;
            unlocked[target] = true;
            openOnly(target);
        });
    });

    // Envío del formulario de Dirección de envío por fetch() -- ver
    // CheckoutController::storeShipping(), que ahora responde JSON cuando se
    // le pide Accept: application/json, en vez de forzar una navegación.
    const shippingForm = document.getElementById('shippingForm');
    if (shippingForm) {
        const errorBox = document.getElementById('shippingInlineError');
        const submitBtn = document.getElementById('shippingSubmitBtn');

        // Limpia el error de un campo puntual en cuanto el visitante lo
        // vuelve a tocar, sin esperar al siguiente submit completo.
        shippingForm.addEventListener('input', (e) => {
            const wrapper = e.target.closest('.checkout-field');
            if (!wrapper || !wrapper.classList.contains('has-error')) return;
            wrapper.classList.remove('has-error');
            const errorEl = wrapper.querySelector('.checkout-field-error');
            if (errorEl) errorEl.textContent = '';
        });

        shippingForm.addEventListener('submit', (e) => {
            e.preventDefault();
            if (errorBox) errorBox.style.display = 'none';
            clearShippingFieldErrors(shippingForm);

            if (!validateShippingForm(shippingForm)) return;

            if (submitBtn) submitBtn.disabled = true;

            fetch(shippingForm.getAttribute('action') || root.dataset.shippingStoreUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: new FormData(shippingForm),
            })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));

                    if (!res.ok) {
                        if (data.errors) {
                            showShippingFieldErrors(shippingForm, data.errors);
                        } else if (errorBox) {
                            errorBox.textContent = data.message || 'No se pudo guardar. Revisa los datos e intenta de nuevo.';
                            errorBox.style.display = 'block';
                        }
                        if (submitBtn) submitBtn.disabled = false;
                        return;
                    }

                    completed.shipping = true;
                    unlocked.payment = true;
                    openOnly('payment');
                    if (submitBtn) submitBtn.disabled = false;
                })
                .catch(() => {
                    if (errorBox) {
                        errorBox.textContent = 'No se pudo conectar con el servidor. Intenta de nuevo.';
                        errorBox.style.display = 'block';
                    }
                    if (submitBtn) submitBtn.disabled = false;
                });
        });
    }
}

function setShippingFieldError(form, name, message) {
    const input = form.querySelector(`[name="${name}"]`);
    const errorEl = form.querySelector(`[data-error-for="${name}"]`);
    const wrapper = input ? input.closest('.checkout-field') : null;

    if (wrapper) wrapper.classList.add('has-error');
    if (errorEl) errorEl.textContent = message;

    return input;
}

/**
 * Mismo patrón que showFieldErrors() en admin/technical-services.js: cada
 * campo del 422 de Laravel se mapea a su <span class="checkout-field-error">
 * (data-error-for="<name>") en vez de amontonar todo en un solo cartel
 * arriba del formulario, así el visitante ve exactamente qué campo corregir.
 */
function showShippingFieldErrors(form, errors) {
    let firstInvalid = null;

    Object.entries(errors).forEach(([name, messages]) => {
        const message = Array.isArray(messages) ? messages[0] : messages;
        const input = setShippingFieldError(form, name, message);
        if (!firstInvalid && input) firstInvalid = input;
    });

    if (firstInvalid) firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function clearShippingFieldErrors(form) {
    form.querySelectorAll('.checkout-field.has-error').forEach((el) => el.classList.remove('has-error'));
    form.querySelectorAll('.checkout-field-error').forEach((el) => { el.textContent = ''; });
}

/**
 * Validación en vivo, del lado del cliente, ANTES de tocar el servidor --
 * mismo criterio de "dominio" que CheckoutController::storeShipping() (obligatorio
 * + patrón de caracteres válidos por campo), pero pintada con los mismos
 * <span class="checkout-field-error"> de marca en vez de las burbujas nativas
 * del navegador (#shippingForm tiene novalidate a propósito, ver blade).
 * Recorre todo campo que traiga su propio data-error-for -- incluidos los de
 * facturación (RFC, etc.), que solo se validan si "Necesito factura" está
 * marcado: initInvoiceToggle() solo los esconde con CSS, no los deshabilita,
 * así que ese checkeo va explícito aquí (mismo criterio que required_if en
 * el servidor).
 */
function validateShippingForm(form) {
    let firstInvalid = null;
    const invoiceFieldNames = ['rfc', 'uso_cfdi', 'razon_social', 'regimen_fiscal', 'cp_fiscal', 'tax_certificate'];
    const requiresInvoice = form.querySelector('#requiresInvoice');
    const invoiceChecked = !!(requiresInvoice && requiresInvoice.checked);

    form.querySelectorAll('[data-error-for]').forEach((span) => {
        const name = span.dataset.errorFor;
        const input = form.querySelector(`[name="${name}"]`);
        if (!input || input.disabled) return;
        if (invoiceFieldNames.includes(name) && !invoiceChecked) return;

        const isFile = input.type === 'file';
        const isRequired = input.hasAttribute('required') || invoiceFieldNames.includes(name);
        const value = isFile ? '' : input.value.trim();
        let message = '';

        if (isFile) {
            if (isRequired && input.files.length === 0) message = 'Este campo es obligatorio.';
        } else if (isRequired && !value) {
            message = 'Este campo es obligatorio.';
        } else if (value && input.type === 'email' && !/^[A-Za-z0-9._%+'-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/.test(value)) {
            message = 'Escribe un correo electrónico válido.';
        } else if (value && input.hasAttribute('pattern')) {
            // Un pattern mal escrito no debe tumbar la validación de TODO el
            // formulario (un throw aquí abortaría el resto del forEach) --
            // en ese caso se deja pasar el campo del lado del cliente y el
            // 422 real del servidor (que sí corre su propio regex en PHP)
            // sigue siendo la última palabra.
            try {
                const regex = new RegExp(`^(?:${input.getAttribute('pattern')})$`, 'u');
                if (!regex.test(value)) message = input.title || 'El formato no es válido.';
            } catch (err) {
                console.error(`Patrón inválido en el campo "${name}":`, err);
            }
        } else if (value && ['shipping_state', 'uso_cfdi', 'regimen_fiscal'].includes(name)) {
            const comboWrap = input.closest('.checkout-form__combo') || form;
            const validValues = Array.from(comboWrap.querySelectorAll('.checkout-form__combo-option')).map((opt) => opt.dataset.value);
            const labels = { shipping_state: 'un estado', uso_cfdi: 'un uso de CFDI', regimen_fiscal: 'un régimen fiscal' };
            if (!validValues.includes(value)) message = `Elige ${labels[name]} válido de la lista.`;
        }

        if (message) {
            const errored = setShippingFieldError(form, name, message);
            if (!firstInvalid) firstInvalid = errored;
        }
    });

    if (firstInvalid) {
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstInvalid.focus({ preventScroll: true });
    }

    return !firstInvalid;
}

/**
 * Campos que solo admiten ciertos caracteres (data-only en la vista): lo que
 * no va, no se escribe; si llega pegado o autocompletado, se quita. El aviso
 * sale en el mismo <span> de error del campo y se va al seguir escribiendo.
 * El servidor vuelve a validar (CheckoutController::storeShipping()).
 */
const ONLY = {
    digits: { strip: /[^0-9]/g, message: 'Solo se permiten números.' },
    phone: { strip: /[^0-9]/g, max: 15, message: 'Solo se permiten números.' },
    letters: { strip: /[^\p{L}\p{M}\s.]/gu, message: 'Solo se permiten letras.' },
    email: { strip: /[^A-Za-z0-9._%+'@-]/g, message: 'Ese carácter no va en un correo electrónico.' },
};

function cleanValue(kind, value) {
    const rule = ONLY[kind];
    let clean = value.replace(rule.strip, '');
    if (kind === 'email') {
        const at = clean.indexOf('@');
        if (at !== -1) clean = clean.slice(0, at + 1) + clean.slice(at + 1).replace(/@/g, '');
    }
    return rule.max ? clean.slice(0, rule.max) : clean;
}

function cleanField(input) {
    if (!input || !input.dataset.only) return false;
    const clean = cleanValue(input.dataset.only, input.value);
    if (clean === input.value) return false;
    input.value = clean;
    return true;
}

function initCharacterLimits() {
    const fieldOf = (e) => (e.target instanceof HTMLInputElement && ONLY[e.target.dataset.only] ? e.target : null);

    function notice(input, show) {
        const wrap = input.closest('.checkout-field');
        const errorEl = wrap?.querySelector('.checkout-field-error');
        if (!errorEl) return;
        if (show) {
            wrap.classList.add('has-error');
            errorEl.textContent = ONLY[input.dataset.only].message;
        } else if (errorEl.textContent === ONLY[input.dataset.only].message) {
            wrap.classList.remove('has-error');
            errorEl.textContent = '';
        }
    }

    // Una tecla que no va: no se escribe y el cursor no se mueve. Si llegan
    // varias letras juntas (teclado predictivo), las limpia el evento input.
    document.addEventListener('beforeinput', (e) => {
        const input = fieldOf(e);
        if (!input || e.inputType !== 'insertText' || !e.data || e.data.length > 1 || e.isComposing) return;
        const second = input.dataset.only === 'email' && e.data === '@' && input.value.includes('@');
        if (second || e.data.replace(ONLY[input.dataset.only].strip, '') !== e.data) {
            e.preventDefault();
            notice(input, true);
        }
    }, true);

    // Pegado, autocompletado y teclados de celular. En captura: el campo queda
    // limpio antes de que lo lean el buscador de estados y el código postal.
    // Mientras se compone un acento (´ + e) no se toca.
    ['input', 'compositionend', 'change'].forEach((type) => document.addEventListener(type, (e) => {
        const input = fieldOf(e);
        if (!input || e.isComposing) return;
        const cleaned = cleanField(input);
        if (cleaned || type === 'input') notice(input, cleaned);
    }, true));
    document.addEventListener('focusout', (e) => { const input = fieldOf(e); if (input) notice(input, false); });

    // Datos ya guardados con formato ("734 103 6410").
    document.querySelectorAll('[data-only]').forEach(cleanField);
}

function initAddressPicker() {
    const addressCards = Array.prototype.slice.call(document.querySelectorAll('[data-address-card]'));
    if (!addressCards.length) return;

    const form = document.getElementById('shippingForm');

    function setField(name, value) {
        const el = form.querySelector(`[name="${name}"]`);
        if (el) el.value = value || '';
    }

    function fillFromCard(card) {
        setField('contact_name', card.dataset.recipient);
        setField('contact_phone', card.dataset.phone);
        setField('shipping_postal_code', card.dataset.postal);
        setField('shipping_state', card.dataset.state);
        setField('shipping_city', card.dataset.city);
        setField('shipping_address_line2', card.dataset.line2);
        setField('shipping_address_line1', card.dataset.line1);
        setField('shipping_reference', card.dataset.reference);
        // El CP llega ya lleno vía dataset -- dispara 'input' para que
        // initPostalCodeGating() habilite el resto de los campos recién
        // rellenados (si el formulario había arrancado bloqueado).
        cleanField(form.querySelector('[name="contact_phone"]'));
        const cpInput = form.querySelector('[name="shipping_postal_code"]');
        if (cpInput) cpInput.dispatchEvent(new Event('input', { bubbles: true }));
    }

    addressCards.forEach((card) => {
        const radio = card.querySelector('[data-address-radio]');
        card.addEventListener('click', (e) => {
            if (e.target.closest('[data-address-edit], form, button')) return;
            radio.checked = true;
            fillFromCard(card);
        });
    });

    // Modal de Agregar/Editar dirección guardada.
    const addressModal = document.getElementById('addressModal');
    if (!addressModal) return;

    const modalForm = document.getElementById('addressModalForm');
    const modalTitle = document.getElementById('addressModalTitle');
    const modalMethod = document.getElementById('addressModalMethod');
    const addStoreUrl = modalForm.getAttribute('action');
    const fields = {
        label: document.getElementById('amLabel'),
        recipient_name: document.getElementById('amRecipient'),
        phone: document.getElementById('amPhone'),
        postal_code: document.getElementById('amPostal'),
        state: document.getElementById('amState'),
        city: document.getElementById('amCity'),
        address_line2: document.getElementById('amLine2'),
        address_line1: document.getElementById('amLine1'),
        reference: document.getElementById('amReference'),
    };

    function openModal(title, values, actionUrl, method) {
        modalTitle.textContent = title;
        modalForm.setAttribute('action', actionUrl);
        modalMethod.value = method;
        Object.keys(fields).forEach((key) => {
            fields[key].value = (values && values[key]) || '';
        });
        document.getElementById('amDefault').checked = !!(values && values.is_default);
        addressModal.style.display = 'flex';
    }

    function closeModal() {
        addressModal.style.display = 'none';
    }

    addressModal.querySelectorAll('[data-address-modal-close]').forEach((el) => {
        el.addEventListener('click', closeModal);
    });

    addressCards.forEach((card) => {
        const editBtn = card.querySelector('[data-address-edit]');
        if (!editBtn) return;
        editBtn.addEventListener('click', (e) => {
            e.preventDefault();
            openModal('Editar dirección', {
                label: card.dataset.label,
                recipient_name: card.dataset.recipient,
                phone: card.dataset.phone,
                postal_code: card.dataset.postal,
                state: card.dataset.state,
                city: card.dataset.city,
                address_line2: card.dataset.line2,
                address_line1: card.dataset.line1,
                reference: card.dataset.reference,
                is_default: card.dataset.isDefault === '1',
            }, card.dataset.updateUrl, 'PUT');
        });
    });

    const addNewBtn = document.getElementById('addNewAddressBtn');
    if (addNewBtn) {
        addNewBtn.addEventListener('click', () => {
            openModal('Agregar dirección', null, addStoreUrl, 'POST');
        });
    }

    // Modal de confirmación para "Eliminar" (reemplaza el confirm() nativo).
    const deleteModal = document.getElementById('addressDeleteModal');
    if (deleteModal) {
        const deleteForm = document.getElementById('addressDeleteModalForm');
        const deleteText = document.getElementById('addressDeleteModalText');

        function closeDeleteModal() {
            deleteModal.style.display = 'none';
        }

        deleteModal.querySelectorAll('[data-address-delete-modal-close]').forEach((el) => {
            el.addEventListener('click', closeDeleteModal);
        });

        addressCards.forEach((card) => {
            const deleteBtn = card.querySelector('[data-address-delete]');
            if (!deleteBtn) return;
            deleteBtn.addEventListener('click', (e) => {
                e.preventDefault();
                deleteForm.setAttribute('action', deleteBtn.dataset.deleteUrl);
                deleteText.textContent = `"${deleteBtn.dataset.deleteLabel}" se eliminará de tu cuenta. Esta acción no se puede deshacer.`;
                deleteModal.style.display = 'flex';
            });
        });
    }
}

/**
 * Los mensajes nativos de validación HTML5 ("Please fill out this field.",
 * "Please check this box...") los arma el navegador según SU propio idioma
 * de interfaz, no el `lang` de la página -- no hay forma de "traducirlos"
 * solo con HTML. setCustomValidity() es la única API que permite forzar un
 * texto propio; se limpia en cada input/change para que la validación
 * vuelva a evaluarse normalmente (si no, un campo ya corregido seguiría
 * marcado inválido para siempre).
 */
function initSpanishValidationMessages() {
    // #paymentMethodsWrap (no #paymentForm): los radios de método de pago
    // viven fuera del <form>, asociados vía el atributo form="paymentForm"
    // (ver el comentario en index.blade.php).
    document.querySelectorAll('#shippingForm [required], #addressModalForm [required], #paymentMethodsWrap [required]').forEach((field) => {
        function applyMessage() {
            if (field.validity.valueMissing) {
                field.setCustomValidity(
                    field.type === 'checkbox'
                        ? 'Debes aceptar los Términos y Condiciones para continuar.'
                        : 'Este campo es obligatorio.'
                );
            } else if (field.validity.typeMismatch) {
                field.setCustomValidity('El formato no es válido.');
            } else if (field.validity.patternMismatch) {
                field.setCustomValidity(field.title || 'El formato no es válido.');
            } else {
                field.setCustomValidity('');
            }
        }

        field.addEventListener('invalid', applyMessage);
        field.addEventListener('input', () => field.setCustomValidity(''));
        field.addEventListener('change', () => field.setCustomValidity(''));
    });
}

function initInvoiceToggle() {
    const invoiceCheckbox = document.getElementById('requiresInvoice');
    const invoiceFields = document.getElementById('invoiceFields');
    if (invoiceCheckbox && invoiceFields) {
        invoiceCheckbox.addEventListener('change', () => {
            invoiceFields.classList.toggle('is-hidden', !invoiceCheckbox.checked);

            // Al desmarcar "Necesito factura" esos campos dejan de ser
            // obligatorios (ver validateShippingForm()) -- cualquier error
            // que traían marcado ya no aplica.
            if (!invoiceCheckbox.checked) {
                invoiceFields.querySelectorAll('.checkout-field.has-error').forEach((el) => el.classList.remove('has-error'));
                invoiceFields.querySelectorAll('.checkout-field-error').forEach((el) => { el.textContent = ''; });
            }
        });
    }
}

// Cómo guardan el estado los navegadores en sus direcciones ("Mor.", "Q.R.",
// "México") cuando no basta con comparar el inicio del nombre. Sin acentos,
// puntos ni espacios.
const ESTADO_ALIASES = {
    bc: 'Baja California', bcn: 'Baja California', bcs: 'Baja California Sur',
    cdmx: 'Ciudad de México', df: 'Ciudad de México', distritofederal: 'Ciudad de México', mexicocity: 'Ciudad de México',
    mexico: 'Estado de México', mex: 'Estado de México', edomex: 'Estado de México', edodemexico: 'Estado de México', edodemex: 'Estado de México',
    ags: 'Aguascalientes', chis: 'Chiapas', dgo: 'Durango', gto: 'Guanajuato', gro: 'Guerrero', hgo: 'Hidalgo',
    nl: 'Nuevo León', qro: 'Querétaro', qr: 'Quintana Roo', qroo: 'Quintana Roo', slp: 'San Luis Potosí',
    tamps: 'Tamaulipas', tlax: 'Tlaxcala', coahuiladezaragoza: 'Coahuila', michoacandeocampo: 'Michoacán',
    veracruzdeignaciodelallave: 'Veracruz', queretarodearteaga: 'Querétaro',
};

function initSearchableCombos() {
    document.querySelectorAll('[data-combo]').forEach((wrap) => {
        const input = wrap.querySelector('[data-combo-input]');
        const hidden = wrap.querySelector('[data-combo-hidden]');
        const list = wrap.querySelector('[data-combo-list]');
        if (!input || !list) return;

        const options = Array.prototype.slice.call(list.querySelectorAll('.checkout-form__combo-option'));

        // Sin acentos ni mayúsculas: "queretaro" encuentra "Querétaro".
        const normalize = (text) => text.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        let active = null; // opción resaltada: la que eligen Enter y Tab

        function setActive(opt) {
            if (active) active.classList.remove('is-active');
            active = opt || null;
            if (active) {
                active.classList.add('is-active');
                active.scrollIntoView({ block: 'nearest' });
            }
        }

        // La opción a la que equivale el texto, solo si no hay duda: abreviatura
        // conocida, nombre exacto o el único que empieza así ("Mor." = Morelos).
        const compact = (text) => normalize(text).replace(/[.\s]/g, '');
        function resolve(text) {
            const q = compact(text);
            if (!q) return null;
            const alias = wrap.dataset.combo === 'estado' && Object.hasOwn(ESTADO_ALIASES, q) ? compact(ESTADO_ALIASES[q]) : q;
            const exact = options.find((opt) => compact(opt.textContent) === alias);
            if (exact) return exact;
            const starts = q.length >= 3 ? options.filter((opt) => compact(opt.textContent).startsWith(q)) : [];
            return starts.length === 1 ? starts[0] : null;
        }

        function choose(opt) {
            input.value = opt.dataset.label || opt.dataset.value;
            if (hidden) hidden.value = opt.dataset.value;

            // Asignar .value no dispara 'input': si el campo venía marcado en
            // rojo por validateShippingForm(), se limpia aquí.
            if (wrap.classList.contains('has-error')) {
                wrap.classList.remove('has-error');
                const errorEl = wrap.querySelector('.checkout-field-error');
                if (errorEl) errorEl.textContent = '';
            }
        }

        const visibleOptions = () => options.filter((opt) => opt.style.display !== 'none');

        function filter() {
            const q = normalize(input.value);
            const match = resolve(input.value);
            options.forEach((opt) => {
                opt.style.display = opt === match || normalize(opt.textContent).indexOf(q) !== -1 ? '' : 'none';
            });

            // Se resalta la mejor coincidencia: la segura, luego la que
            // empieza igual ("baja california" no es Baja California Sur) y si
            // no, la primera. Sin texto no se resalta nada.
            const visible = q ? visibleOptions() : [];
            setActive(
                match
                || visible.find((opt) => normalize(opt.textContent).startsWith(q))
                || visible[0]
            );
        }

        input.addEventListener('focus', () => { filter(); wrap.classList.add('is-open'); });
        input.addEventListener('keydown', (e) => {
            if (e.isComposing) return;
            const isOpen = wrap.classList.contains('is-open');

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                wrap.classList.add('is-open');
                const visible = visibleOptions();
                if (!visible.length) return;
                const step = e.key === 'ArrowDown' ? 1 : -1;
                const from = active ? visible.indexOf(active) : (step === 1 ? -1 : 0);
                setActive(visible[(from + step + visible.length) % visible.length]);
            } else if (e.key === 'Enter' && isOpen) {
                e.preventDefault(); // con la lista abierta, Enter elige; no envía el formulario
                if (active) active.click();
            } else if (e.key === 'Tab') {
                if (isOpen && active) active.click();
                wrap.classList.remove('is-open');
            } else if (e.key === 'Escape') {
                wrap.classList.remove('is-open');
            }
        });
        input.addEventListener('input', () => {
            filter();
            // El autocompletado del navegador llena el campo sin enfocarlo:
            // ahí no se abre la lista.
            if (document.activeElement === input) wrap.classList.add('is-open');
            if (hidden) hidden.value = ''; // el usuario está escribiendo, invalida la selección previa hasta que elija de nuevo
        });
        // Al autocompletar el navegador o al salir del campo. No cierra la
        // lista: el clic sobre otra opción todavía está por llegar.
        const settle = () => {
            const match = resolve(input.value);
            if (match) choose(match);
        };
        input.addEventListener('change', settle);
        input.addEventListener('blur', settle);
        settle(); // dirección guardada con abreviatura

        options.forEach((opt) => {
            opt.addEventListener('click', () => {
                choose(opt);
                wrap.classList.remove('is-open');
            });
        });

        document.addEventListener('click', (e) => {
            if (!wrap.contains(e.target)) wrap.classList.remove('is-open');
        });
    });
}

function initProgressiveContactCapture() {
    const nameInput = document.querySelector('input[name="contact_name"]');
    const emailInput = document.querySelector('input[name="contact_email"]');
    const phoneInput = document.querySelector('input[name="contact_phone"]');
    const tokenInput = document.querySelector('#shippingForm input[name="_token"]');
    const captureUrl = document.getElementById('checkoutAccordion')?.dataset.captureContactUrl;
    if (!emailInput || !phoneInput || !tokenInput || !captureUrl) return;

    let lastSent = null;

    function captureContact() {
        const payload = {
            contact_name: nameInput ? nameInput.value.trim() : '',
            contact_email: emailInput.value.trim(),
            contact_phone: phoneInput.value.trim(),
        };
        if (!payload.contact_email && !payload.contact_phone) return;

        const key = JSON.stringify(payload);
        if (key === lastSent) return;
        lastSent = key;

        fetch(captureUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': tokenInput.value },
            body: JSON.stringify(payload),
        }).catch(() => { /* silencioso a propósito */ });
    }

    emailInput.addEventListener('blur', captureContact);
    phoneInput.addEventListener('blur', captureContact);
}

/**
 * El "Resumen del pedido" (barra lateral sticky) necesita saber la altura
 * real del header del sitio (también sticky) desde la primera carga -- sin
 * esto, ambos quedan pegados en top:0 y el header tapa la parte de arriba
 * de la tarjeta al hacer scroll. Se recalcula en resize porque el header
 * puede cambiar de alto en breakpoints angostos (la barra de envío se
 * envuelve a 2 líneas).
 */
function initStickyHeaderOffset() {
    const header = document.querySelector('.eq-header');
    if (!header) return;

    function measure() {
        document.documentElement.style.setProperty('--eq-header-height', `${header.getBoundingClientRect().height}px`);
    }

    measure();
    window.addEventListener('resize', measure);
}

/**
 * Resumen del pedido colapsable en móvil (<900px, ver checkout.css) --
 * en escritorio el body siempre está expandido (la regla .is-collapsed
 * solo aplica dentro del media query), este toggle es puramente móvil.
 */
function initSummaryToggle() {
    const toggle = document.getElementById('checkoutSummaryToggle');
    const body = document.getElementById('checkoutSummaryBody');
    const label = document.getElementById('checkoutSummaryToggleLabel');
    if (!toggle || !body) return;

    toggle.addEventListener('click', () => {
        const collapsed = body.classList.toggle('is-collapsed');
        if (label) label.textContent = collapsed ? 'Ver detalle' : 'Ocultar';
    });
}

/**
 * Bloquea Estado/Ciudad/Colonia/Referencias/Dirección hasta que el cliente
 * escriba un código postal de 5 dígitos -- gate puramente visual, sin
 * autofill real (no hay tabla Sepomex en el proyecto). Convive con
 * initSearchableCombos() porque ese combo solo reacciona a foco/input, que
 * no llega mientras el campo está disabled.
 */
function initPostalCodeGating() {
    const cpInput = document.getElementById('shippingPostalCode');
    const gatedFields = document.querySelectorAll('[data-cp-gated]');
    const hint = document.getElementById('shippingCpHint');
    if (!cpInput || !gatedFields.length) return;

    function sync() {
        const ready = cpInput.value.trim().length === 5;
        gatedFields.forEach((field) => { field.disabled = !ready; });
        if (hint) hint.style.display = ready ? 'none' : '';
    }

    cpInput.addEventListener('input', sync);
    sync(); // Ya prellenado (prefill de dirección guardada, `old()` tras un error) -- no debe arrancar bloqueado.
}

/**
 * Botón "Copiar" de la CLABE interbancaria (Transferencia SPEI). El texto
 * a copiar viene del propio dataset (no del textContent, para no depender
 * de espacios de formato que Blade pudiera insertar).
 */
function initClabeCopy() {
    document.querySelectorAll('[data-copy-clabe]').forEach((btn) => {
        const valueEl = btn.closest('.checkout-clabe-box__row')?.querySelector('[data-clabe-value]');
        if (!valueEl) return;

        const originalLabel = btn.textContent;

        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const clabe = valueEl.dataset.clabeValue.replace(/\s+/g, '');

            (navigator.clipboard?.writeText(clabe) ?? Promise.reject()).catch(() => {
                // Respaldo para navegadores/contextos sin Clipboard API (ej. http sin TLS).
                const helper = document.createElement('textarea');
                helper.value = clabe;
                helper.style.position = 'fixed';
                helper.style.opacity = '0';
                document.body.appendChild(helper);
                helper.select();
                document.execCommand('copy');
                document.body.removeChild(helper);
            }).finally(() => {
                btn.textContent = 'Copiada';
                setTimeout(() => { btn.textContent = originalLabel; }, 1800);
            });
        });
    });
}

function initCartItemLoading() {
    document.querySelectorAll('.checkout-cart-item__qty, .checkout-cart-item__remove-form').forEach((form) => {
        form.addEventListener('submit', () => {
            form.classList.add('is-loading');
            // Deshabilitar los botones aquí mismo (síncrono) hace que el
            // navegador excluya el botón que disparó el submit (name="quantity")
            // del formulario ya enviado -- construye la lista de datos DESPUÉS
            // de este evento, así que llega sin "quantity" y el backend
            // responde "The quantity field is required.". Con setTimeout se
            // deshabilita en el siguiente tick, cuando el envío ya capturó el
            // valor del botón.
            setTimeout(() => {
                form.querySelectorAll('button').forEach((btn) => { btn.disabled = true; });
            }, 0);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initCharacterLimits();
    initAccordion();
    initAddressPicker();
    initInvoiceToggle();
    initSearchableCombos();
    initProgressiveContactCapture();
    initSpanishValidationMessages();
    initStickyHeaderOffset();
    initSummaryToggle();
    initPostalCodeGating();
    initClabeCopy();
    initCartItemLoading();
});
