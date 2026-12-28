{{-- Pasos del recorrido de Cuentas por cobrar. Sin $mode = la hoja; $mode en la ficha (ver | editar | crear).
     Cada pestaña de la ficha tiene su paso: sap-tour.js la abre y al cerrar regresa a la que estaba. --}}
@php
    $mode = $mode ?? null;
    $tab = fn (string $key) => '[data-sap-tab-panel="' . $key . '"]';
    $fld = fn (string $name) => '#rfForm [data-f="' . $name . '"]';
    $next = null;

    if (! $mode) {
        if (auth()->user()?->hasPermission('receivables', 'create')) {
            $next = ['label' => 'Seguir en Crear', 'url' => route('admin.receivables-v2.create', ['recorrido' => 1])];
        }
        $steps = [
            ['title' => 'Cuentas por cobrar', 'text' => 'Aquí está lo que te deben tus clientes: cuánto, desde cuándo y qué ya se venció.'],
            ['sel' => '[data-kpis]', 'title' => 'Indicadores', 'text' => 'Cuánto hay por cobrar, cuánto está vencido, cuánto vence en los próximos 30 días y qué lleva más de 90 días. Haz clic en uno para ver solo esas cuentas; otro clic quita el filtro.'],
            ['col' => 'Folio', 'title' => 'Folio', 'text' => 'Haz clic en el folio para abrir la cuenta. Las filas en rojo claro están vencidas.'],
            ['col' => 'Vencimiento', 'title' => 'Vencimiento', 'text' => 'El día en que el cliente debe haber pagado.'],
            ['col' => 'Saldo', 'title' => 'Saldo', 'text' => 'Lo que falta por cobrar: el total menos lo que ya pagó.'],
            ['col' => 'Antigüedad', 'title' => 'Antigüedad', 'text' => 'Cuántos días lleva vencida: 1-30, 31-60, 61-90 o más de 90. «Vigente» es que todavía no vence.'],
            ['col' => 'Estatus', 'title' => 'Estatus', 'text' => '«Pendiente»: sin pagos. «Parcial»: ya pagó una parte. «Vencida»: pasó la fecha y aún debe. «Pagada»: ya no debe nada.'],
            ['sel' => '[data-alv="filter"]', 'title' => 'Filtro', 'text' => 'Filtra por cliente, estatus, moneda, vencimiento o antigüedad.'],
            ['sel' => '[data-sap-action="pay"]', 'title' => 'Registrar cobro', 'text' => 'Elige una fila con saldo y anota aquí el pago del cliente. El saldo baja solo.'],
            ['sel' => '[data-sap-action="aging"]', 'title' => 'Antigüedad de saldos', 'text' => 'El reporte de cuánto debe cada cliente, separado por días de vencido.'],
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'Solo se elimina si no tiene cobros. Antes de borrar te dice qué más se quita.'],
            ['sel' => '[data-sap-action="create"]', 'title' => 'Crear', 'text' => 'Da de alta una cuenta por cobrar. Puedes partir de una cotización aceptada.'],
        ];
    } else {
        $steps = [
            $mode === 'crear'
                ? ['title' => 'Nueva cuenta por cobrar', 'text' => 'Llena los campos con * y guarda. Este recorrido solo explica: no guarda nada.']
                : ['title' => 'La cuenta por cobrar', 'text' => 'Aquí está todo lo de esta deuda: cuánto es, qué ha pagado el cliente, cómo va la cobranza y su factura.'],
            ['sel' => '.rf-head__chips', 'title' => 'Total, pagado y saldo', 'text' => 'Lo que debía, lo que ya pagó, lo que falta y cuántos días lleva vencida.'],
            $mode === 'ver' ? ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La cuenta abre en modo ver. Presiona Editar para cambiar datos.'] : null,
            ['sel' => $fld('customer_id'), 'title' => 'Cliente', 'text' => $mode === 'ver' ? 'Quién te debe.' : 'Quién te debe. Búscalo con la lupa. Cuando la cuenta ya tiene cobros, el cliente no se puede cambiar.'],
            ['sel' => $fld('quote_id'), 'title' => 'Cotización de origen', 'text' => $mode === 'ver' ? 'La cotización de la que salió esta cuenta, si la hay.' : 'Es opcional. Solo salen las aceptadas; al elegir una se llenan el cliente, la moneda y los importes.'],
            ['sel' => $fld('credit_days'), 'title' => 'Días de crédito', 'text' => $mode === 'ver' ? 'Los días que tiene el cliente para pagar. 0 es de contado.' : 'Los días que tiene el cliente para pagar. 0 es de contado. El vencimiento se calcula solo.'],
            ['sel' => $fld('subtotal'), 'title' => 'Importes', 'text' => $mode === 'ver' ? 'El subtotal, el IVA y el total de la cuenta.' : 'Escribe el subtotal y usa «Calcular 16 %» para el IVA. Si dejas vacío el total, es la suma de los dos.'],
            $mode === 'crear' ? null : ['sel' => '[data-sap-action="pay"]', 'title' => 'Registrar cobro', 'text' => 'Cuando el cliente pague, anótalo aquí. El saldo baja solo. Si ya no debe nada, el botón queda en gris.'],
            ['sel' => $tab('cobros'), 'title' => 'Cobros aplicados', 'text' => 'Los pagos que ha hecho el cliente a esta cuenta, con su comprobante. Para quitar uno, ve a Finanzas › Pagos.'],
            ['sel' => $tab('comprobantes'), 'title' => 'Comprobantes', 'text' => 'Los archivos que respaldan los pagos: transferencias, fichas de depósito o fotos. Hasta 10 MB cada uno.'],
            ['sel' => $tab('cobranza'), 'title' => 'Cobranza', 'text' => 'Anota cada llamada o mensaje al cliente y qué día prometió pagar. También ves su última promesa de pago y si la cumplió. Los recordatorios automáticos todavía no están disponibles.'],
            ['sel' => $tab('factura'), 'title' => 'Factura (CFDI)', 'text' => 'Guarda aquí la factura que le diste al cliente. Si adjuntas el XML, los datos se llenan solos. Aquí no se timbra.'],
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'Solo se puede si no tiene cobros aplicados y estás en modo ver.'],
            $mode === 'ver' ? null : ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => $mode === 'crear' ? 'Si falta algo, te dice qué campo corregir. Al guardar aparecen las pestañas de cobros, comprobantes, cobranza y factura.' : 'Si falta algo, te dice qué campo corregir.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
