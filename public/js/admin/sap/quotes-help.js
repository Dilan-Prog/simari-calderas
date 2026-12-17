/*
 * Cotizaciones v2 · Ayuda al pasar el mouse: si el puntero se queda ~1.5 s sobre la etiqueta de un campo
 * (.qd-f con data-field), aparece una tarjeta que explica qué es el campo y cómo se usa. Se quita al salir
 * del campo, al hacer clic o con Esc. No bloquea: es una tarjeta flotante, no un diálogo.
 */
(function () {
    'use strict';
    var DELAY = 1500;
    var HELP = {
        customer_id: ['Cliente', 'Quién recibe la cotización. F4 busca por nombre, RFC, contacto o teléfono; con cliente se llenan sus datos fiscales, direcciones y contactos.'],
        contact_id: ['Contacto', 'Persona del cliente que recibe el PDF por correo y con quien se da seguimiento.'],
        valid_until: ['Vigencia', 'Hasta qué fecha respetas los precios. Después la cotización puede pasar a «Validez vencida».'],
        deal_id: ['Negocio', 'Negocio del embudo al que pertenece esta cotización; su monto se actualiza con el total.'],
        warehouse_id: ['Almacén', 'Almacén del que saldría el material; se usa para ver la disponibilidad de cada partida.'],
        currency: ['Moneda', 'Moneda en la que se cotiza (MXN o USD). Los precios de las partidas se muestran en esta moneda.'],
        exchange_rate: ['Tipo de cambio', 'Pesos por dólar. Solo aplica si la moneda es USD: convierte precios del catálogo y muestra el total equivalente en MXN.'],
        tax_rate: ['IVA %', 'Tasa de IVA que se suma al subtotal (normalmente 16 %; 8 % en zona fronteriza). Solo números.'],
        discount_percent: ['Descuento global %', 'Descuento sobre el subtotal de todas las partidas, además del descuento de cada partida. Solo números.'],
        isr_retention_rate: ['Retención de ISR', 'Solo para clientes persona moral que retienen ISR; se resta del total.'],
        delivery_date: ['Entrega general', 'Fecha de entrega de toda la cotización. Las partidas sin fecha propia toman esta.'],
        warranty: ['Garantía', 'Garantía que verá el cliente en el PDF. La lupa permite crear, editar, desactivar y eliminar garantías.'],
        payment_terms: ['Forma de pago', 'Condición de pago que verá el cliente. Al elegirla de la lupa se llena el % de anticipo.'],
        advance_percent: ['Anticipo %', 'Porcentaje que el cliente paga antes de la entrega; arma el plan de cobro de la cuenta por cobrar.'],
        credit_days: ['Días de crédito', 'Días que tiene el cliente para pagar el saldo después de facturar.'],
        notes: ['Notas para el cliente', 'Texto que sale impreso en el PDF. Solo letras, números y puntuación común; máximo 2000 caracteres.'],
        internal_notes: ['Notas internas', 'Solo para el equipo: no sale en el PDF ni la ve el cliente. Máximo 5000 caracteres.'],
        terms: ['Términos y condiciones', 'Términos del catálogo (Configuración ERP › Términos de cotización) que se imprimen al final del PDF.'],
        terms_custom: ['Texto adicional', 'Condición especial solo para esta cotización; se imprime después de los términos del catálogo.'],
        guest_rfc: ['RFC', 'RFC del receptor de la factura. Sin factura usa el genérico de público en general (XAXX010101000).'],
        tax_regime: ['Régimen fiscal', 'Régimen fiscal del cliente ante el SAT (catálogo del CFDI 4.0).'],
        cfdi_use: ['Uso del CFDI', 'Para qué usará el cliente la factura (p. ej. G03 Gastos en general).'],
        fiscal_zip: ['C.P. fiscal', 'Código postal del domicilio fiscal del cliente; 5 dígitos, obligatorio en CFDI 4.0.'],
        sat_payment_method: ['Método de pago (SAT)', 'PUE: se paga en una sola exhibición. PPD: en parcialidades o a crédito.'],
        sat_payment_form: ['Forma de pago (SAT)', 'Cómo se paga ante el SAT: transferencia, efectivo, tarjeta… «99 Por definir» si es PPD.'],
        shipping_method: ['Método de envío', 'Cómo llega el material: flete propio, paquetería o el cliente recoge.'],
        shipping_carrier: ['Paquetería', 'Empresa de paquetería cuando el envío es por paquetería.'],
        shipping_address_id: ['Dirección de envío', 'Dirección del cliente a la que se entrega el material.'],
        shipping_cost: ['Costo de envío', 'Flete que se cobra al cliente; aparece como partida de cargo.'],
        service_type_id: ['Tipo de servicio', 'Servicio técnico que se programa al aceptar la cotización (arranque, mantenimiento…).'],
        service_date: ['Fecha del servicio', 'Día propuesto para el servicio técnico.'],
        service_time: ['Hora del servicio', 'Hora propuesta para el servicio técnico.'],
        service_address_id: ['Dirección del servicio', 'Dónde se hará el servicio técnico.'],
        service_technician_ids: ['Técnicos', 'Técnicos asignados al servicio; el primero es el responsable.'],
        service_page_id: ['Servicio ID', 'Servicio del catálogo de la tienda ligado a esta cotización.'],
        project_id: ['Proyecto', 'Proyecto al que se liga la cotización; aparece en el flujo de documentos del proyecto.']
    };

    var card = null, timer = null, current = null;
    function hide() { clearTimeout(timer); timer = null; current = null; if (card) card.hidden = true; }
    function show(fld, anchor) {
        var h = HELP[fld.getAttribute('data-field')];
        if (!h) return;
        if (!card) {
            card = document.createElement('div');
            card.className = 'qd-help';
            card.setAttribute('role', 'tooltip');
            document.body.appendChild(card);
        }
        card.innerHTML = '<b class="qd-help__t"></b><span class="qd-help__d"></span>';
        card.firstChild.textContent = h[0];
        card.lastChild.textContent = h[1];
        card.hidden = false;
        var r = anchor.getBoundingClientRect();
        var w = card.offsetWidth, top = r.bottom + 6, left = Math.min(Math.max(8, r.left), window.innerWidth - w - 8);
        if (top + card.offsetHeight > window.innerHeight - 8) top = r.top - card.offsetHeight - 6;
        card.style.top = top + 'px';
        card.style.left = left + 'px';
    }
    function labelOf(t) {
        var lab = t.closest && t.closest('.qd-f > label, .qd-f__l, .qd-f > .sap-label, .qd-f .sap-label');
        if (!lab) return null;
        var fld = lab.closest('[data-field]');
        return fld && HELP[fld.getAttribute('data-field')] ? [fld, lab] : null;
    }
    document.addEventListener('mouseover', function (e) {
        var hit = labelOf(e.target);
        if (!hit) { if (current && !(card && card.contains(e.target))) hide(); return; }
        if (current === hit[0]) return;
        hide();
        current = hit[0];
        timer = setTimeout(function () { show(hit[0], hit[1]); }, DELAY);
    });
    document.addEventListener('mousedown', hide, true);
    document.addEventListener('scroll', hide, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
})();
