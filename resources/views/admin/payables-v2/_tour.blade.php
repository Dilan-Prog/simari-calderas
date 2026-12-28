{{-- Pasos del recorrido de Cuentas por pagar. Sin $mode = la hoja; $mode en la ficha (ver | editar | crear).
     Cada pestaña de la ficha tiene su paso: sap-tour.js la abre y al cerrar regresa a la que estaba. --}}
@php
    $mode = $mode ?? null;
    $tab = fn (string $key) => '[data-sap-tab-panel="' . $key . '"]';
    $fld = fn (string $name) => '#pyfForm [data-fid="' . $name . '"]';
    $next = null;

    if (! $mode) {
        if (auth()->user()?->hasPermission('payables', 'create')) {
            $next = ['label' => 'Seguir en Crear', 'url' => route('admin.payables-v2.create', ['recorrido' => 1])];
        }
        $steps = [
            ['title' => 'Cuentas por pagar', 'text' => 'Aquí está lo que le debes a tus proveedores: cuánto, para cuándo y qué ya se venció.'],
            ['sel' => '[data-kpis]', 'title' => 'Indicadores', 'text' => 'Cuánto debes, cuánto está vencido, cuánto vence en los próximos 30 días y qué lleva más de 90 días. Haz clic en uno para ver solo esas cuentas.'],
            ['sel' => '.pv-variant', 'title' => 'Variante', 'text' => 'Vistas ya preparadas de la hoja. También salen aquí las que tú guardes.'],
            ['col' => 'Folio', 'title' => 'Folio', 'text' => 'Haz clic en el folio para abrir la cuenta. Las filas en rojo están vencidas.'],
            ['col' => 'Vencimiento', 'title' => 'Vencimiento', 'text' => 'El último día para pagarle al proveedor.'],
            ['col' => 'Saldo', 'title' => 'Saldo', 'text' => 'Lo que falta por pagar, en la moneda de cada documento. Abajo de la hoja está el total en pesos.'],
            ['col' => 'Estatus', 'title' => 'Estatus', 'text' => '«Pendiente»: sin pagos. «Parcial»: ya pagaste una parte. «Vencida»: pasó la fecha y aún debes. «Pagada»: ya no debes nada.'],
            ['sel' => '[data-alv="filter"]', 'title' => 'Filtro', 'text' => 'Filtra por proveedor, estatus, moneda, vencimiento o antigüedad.'],
            auth()->user()?->hasPermission('payments', 'create')
                ? ['sel' => '[data-grid]', 'title' => 'Pagar varias a la vez', 'text' => 'Selecciona dos o más filas y arriba aparece «Registrar pago»: un solo pago se reparte entre ellas, primero la más antigua.'] : null,
            ['sel' => '[data-sap-action="copy"]', 'title' => 'Copiar', 'text' => 'Hace una cuenta nueva con los mismos datos. Sirve para gastos que se repiten, como la renta.'],
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'Solo se elimina si no tiene pagos aplicados.'],
            ['sel' => '[data-sap-action="create"]', 'title' => 'Crear', 'text' => 'Da de alta una factura o un gasto por pagar.'],
        ];
    } else {
        $steps = [
            $mode === 'crear'
                ? ['title' => 'Nueva cuenta por pagar', 'text' => 'Llena los campos con * y guarda. Este recorrido solo explica: no guarda nada.']
                : ['title' => 'La cuenta por pagar', 'text' => 'Aquí está todo lo de esta deuda: el proveedor, cuánto es, qué has pagado y su factura.'],
            ['sel' => '#pyfProg', 'title' => 'Avance', 'text' => 'Las dos secciones obligatorias. Cuando dice «Listo para guardar», ya no falta nada.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La cuenta abre en modo ver. Presiona Editar para cambiar datos.'],
            ['sel' => $fld('supplier_id'), 'title' => 'Proveedor', 'text' => $mode === 'ver' ? 'A quién le debes.' : 'A quién le debes. Búscalo con la lupa.'],
            ['sel' => $fld('purchase_order_id'), 'title' => 'Orden de compra', 'text' => 'De qué compra salió esta cuenta. Es opcional: un gasto suelto no lleva.'],
            ['sel' => $fld('supplier_invoice'), 'title' => 'Folio de factura', 'text' => 'El número que trae la factura del proveedor. Te ayuda a encontrarla después.'],
            ['sel' => $fld('credit_days'), 'title' => 'Días de crédito', 'text' => $mode === 'ver' ? 'Los días que te da el proveedor para pagar.' : 'Los días que te da el proveedor para pagar. Si dejas vacío el vencimiento, se calcula con estos días.'],
            ['sel' => $fld('subtotal'), 'title' => 'Importes', 'text' => $mode === 'ver' ? 'El subtotal, el IVA y el total de la cuenta.' : 'Escribe el subtotal y el IVA. Si dejas vacío el total, es la suma de los dos.'],
            ['sel' => '[data-sap-action="pay"]', 'title' => 'Registrar pago', 'text' => 'Anota aquí lo que ya le pagaste al proveedor. Solo lo registra: no mueve dinero del banco.'],
            ['sel' => $tab('pagos'), 'title' => 'Pagos aplicados', 'text' => 'Los pagos que se han hecho a esta cuenta. Haz clic en uno para abrirlo.'],
            ['sel' => $tab('antiguedad'), 'title' => 'Antigüedad', 'text' => 'Todo lo que le debes a este proveedor y cuántos días lleva vencido cada documento.'],
            ['sel' => $tab('estado'), 'title' => 'Estado de cuenta', 'text' => 'Los cargos y pagos con este proveedor, en orden, con el saldo que va quedando.'],
            ['sel' => $tab('flujo'), 'title' => 'Flujo de documentos', 'text' => 'De dónde viene y qué sigue: la orden de compra, esta cuenta y sus pagos.'],
            ['sel' => $tab('programacion'), 'title' => 'Programación de pago', 'text' => 'Todavía no está disponible: dice «Próximamente».'],
            ['sel' => $tab('factura'), 'title' => 'Factura del proveedor', 'text' => 'Adjunta el XML que te mandó el proveedor y los datos se llenan solos. Te avisa si el total no coincide con el de la cuenta.'],
            ['sel' => $tab('archivos'), 'title' => 'Archivos', 'text' => 'Otros documentos: la orden de compra, la remisión o lo que necesites guardar. Hasta 10 MB cada uno.'],
            ['sel' => $tab('historial'), 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo.'],
            ['sel' => '[data-sap-action="cancel-doc"]', 'title' => 'Cancelar documento', 'text' => 'Deja la cuenta sin efecto, pero la conserva. Solo se puede si no tiene pagos aplicados.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Si falta algo, te dice qué campo corregir.'],
            ['sel' => '[data-sap-action="save-new"]', 'title' => 'Guardar y crear otra', 'text' => 'Guarda esta y deja el formulario limpio para capturar la siguiente.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
