{{-- Pasos del recorrido de Pagos. Sin $mode = la hoja; $mode en la ficha (ver | crear; un pago no se edita).
     Cada pestaña de la ficha tiene su paso: sap-tour.js la abre y al cerrar regresa a la que estaba. --}}
@php
    $mode = $mode ?? null;
    $tab = fn (string $key) => '[data-sap-tab-panel="' . $key . '"]';
    $fld = fn (string $name) => '#pmfForm [data-fid="' . $name . '"]';
    $next = null;

    if (! $mode) {
        if (auth()->user()?->hasPermission('payments', 'create')) {
            $next = ['label' => 'Seguir en Crear', 'url' => route('admin.payments-v2.create', ['recorrido' => 1])];
        }
        $steps = [
            ['title' => 'Pagos', 'text' => 'Aquí está el dinero que entró y el que salió: los cobros a clientes y los pagos a proveedores.'],
            ['sel' => '[data-kpis]', 'title' => 'Indicadores', 'text' => 'Lo cobrado y lo pagado este mes, y cuántos pagos faltan por conciliar o por aplicar. Haz clic en uno para ver solo esos.'],
            ['sel' => '.pv-variant', 'title' => 'Variante', 'text' => 'Vistas ya preparadas de la hoja. También salen aquí las que tú guardes.'],
            ['col' => 'Folio', 'title' => 'Folio', 'text' => 'Haz clic en el folio para abrir el pago.'],
            ['col' => 'Tipo', 'title' => 'Tipo', 'text' => '«Cobro» es dinero que te pagó un cliente. «Pago a proveedor» es dinero que tú pagaste.'],
            ['col' => 'Sin aplicar', 'title' => 'Sin aplicar', 'text' => 'La parte del pago que todavía no se descuenta de ninguna cuenta. Lo normal es que quede en cero.'],
            ['col' => 'Estatus', 'title' => 'Estatus', 'text' => '«Pendiente»: falta decir qué cuenta paga. «Aplicado»: ya se descontó. «Conciliado»: ya lo revisaste contra el banco.'],
            ['sel' => '[data-alv="filter"]', 'title' => 'Filtro', 'text' => 'Filtra por tipo, estatus, moneda, método o fecha.'],
            auth()->user()?->hasPermission('payments', 'edit')
                ? ['sel' => '[data-grid]', 'title' => 'Conciliar varios a la vez', 'text' => 'Selecciona dos o más filas y arriba aparece «Conciliar». Solo aplica a los pagos que ya están aplicados.'] : null,
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'Si el pago ya se aplicó, no se borra: se cancela y las cuentas recuperan su saldo. Una cancelación no se puede deshacer.'],
            ['sel' => '[data-sap-action="create"]', 'title' => 'Crear', 'text' => 'Registra un cobro de cliente o un pago a proveedor.'],
        ];
    } else {
        $steps = [
            $mode === 'crear'
                ? ['title' => 'Registrar pago', 'text' => 'Anota un pago que ya se hizo. Llena los campos con * y guarda. Este recorrido solo explica: no guarda nada ni mueve dinero.']
                : ['title' => 'El pago', 'text' => 'Aquí ves cuánto fue, a qué cuentas se descontó y si ya se revisó contra el banco. Un pago no se edita: se aplica, se concilia o se cancela.'],
            ['sel' => '#pmfHead .pyf-head__chips', 'title' => 'Resumen del pago', 'text' => 'Los datos importantes del pago de un vistazo.'],
            ['sel' => $fld('direction'), 'title' => 'Tipo', 'text' => $mode === 'ver' ? 'Si es un cobro de cliente o un pago a proveedor.' : 'Es lo primero que se elige: cobro si te pagaron, pago si tú pagaste. De eso depende si te pide cliente o proveedor.'],
            ['sel' => $fld('customer_id'), 'title' => 'Cliente', 'text' => 'Quién te pagó.'],
            ['sel' => $fld('supplier_id'), 'title' => 'Proveedor', 'text' => 'A quién le pagaste.'],
            ['sel' => $fld('amount'), 'title' => 'Monto', 'text' => 'Cuánto fue, en la moneda del pago. Si es en dólares, también va el tipo de cambio.'],
            ['sel' => $fld('reference'), 'title' => 'Referencia', 'text' => 'El número de la transferencia o del cheque. Con él lo encuentras en el estado de cuenta del banco.'],
            ['sel' => $fld('fifo'), 'title' => 'Distribuir automáticamente', 'text' => 'Encendido, el pago se descuenta solo de las cuentas abiertas, empezando por la que vence primero. Apágalo si quieres decir tú cuánto va a cada una.'],
            ['sel' => $tab('aplicacion'), 'title' => 'Aplicación', 'text' => $mode === 'crear'
                ? 'Aquí salen las cuentas abiertas del cliente o proveedor. Escribe cuánto va a cada una si apagaste «Distribuir automáticamente».'
                : 'A qué cuentas se descontó este pago. «Desaplicar» lo quita de una cuenta, y esa cuenta recupera su saldo.'],
            ['sel' => $tab('conciliacion'), 'title' => 'Conciliación', 'text' => 'Conciliar es confirmar que el pago sí aparece en el banco. Se marca a mano, cuando el pago ya está aplicado.'],
            ['sel' => $tab('complemento'), 'title' => 'Complemento de pago', 'text' => 'Todavía no está disponible: dice «Próximamente».'],
            ['sel' => $tab('comprobante'), 'title' => 'Comprobante', 'text' => 'Sube aquí la transferencia o la foto del depósito.'],
            ['sel' => $tab('historial'), 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo.'],
            ['sel' => '[data-sap-action="apply"]', 'title' => 'Aplicar a documentos', 'text' => 'Si sobró dinero sin aplicar, aquí lo descuentas de otras cuentas. En un pago conciliado, primero quita la conciliación.'],
            ['sel' => '[data-sap-action="cancel-pay"]', 'title' => 'Cancelar pago', 'text' => 'Úsalo si lo registraste mal. Las cuentas recuperan su saldo. No se puede deshacer.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Registra el pago. Si falta algo, te dice qué campo corregir.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
