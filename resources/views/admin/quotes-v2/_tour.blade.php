{{-- Pasos del recorrido de Cotizaciones. Sin $mode = la hoja; $mode en el documento (ver | editar | crear).
     Los pasos de las pestañas del documento abren cada una (sap-tour.js) y al cerrar regresan a la que estaba. --}}
@php
    $mode = $mode ?? null;
    $tab = fn (string $key) => '[data-qd-panel="' . $key . '"]';
    $next = null;

    if (! $mode) {
        if (auth()->user()?->hasPermission('quotes', 'create')) {
            $next = ['label' => 'Seguir en Crear', 'url' => route('admin.quotes-v2.create', ['recorrido' => 1])];
        }
        $steps = [
            ['title' => 'Cotizaciones', 'text' => 'Aquí están todas las cotizaciones. Desde esta hoja las buscas, las abres y les das seguimiento.'],
            ['sel' => '.ql-kpis', 'title' => 'Indicadores', 'text' => 'Cuántas hay enviadas, aceptadas, vencidas y sin seguimiento. Haz clic en uno para ver solo esas; otro clic quita el filtro.'],
            ['col' => 'Folio', 'title' => 'Folio', 'text' => 'Haz clic en el folio para abrir la cotización.'],
            ['col' => 'Estado', 'title' => 'Estado', 'text' => '«Abierta»: todavía no se envía. «Enviada»: espera respuesta del cliente. «Tratada completamente»: el cliente aceptó.'],
            ['col' => 'Válido hasta', 'title' => 'Válido hasta', 'text' => 'El último día de vigencia. Si una abierta o enviada ya pasó esa fecha, cuenta como vencida.'],
            ['col' => 'Seguimiento', 'title' => 'Seguimiento', 'text' => 'Dice si ya se le dio seguimiento al cliente.'],
            ['sel' => '[data-alv="filter"]', 'title' => 'Filtro', 'text' => 'Filtra por estado, fecha, quién la elaboró y otros datos.'],
            ['sel' => '[data-flow]', 'title' => 'Flujo de documentos', 'text' => 'Elige una fila y aquí ves lo que generó: requisición, orden de compra, entrega y factura.'],
            ['sel' => '[data-sap-action="copy"]', 'title' => 'Copiar', 'text' => 'Hace una cotización nueva a partir de otra, con folio nuevo y la vigencia vacía.'],
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'No se borra: queda como rechazada o vencida, y se conservan el folio, el PDF y el historial.'],
            ['sel' => '[data-sap-action="create"]', 'title' => 'Crear', 'text' => 'Empieza una cotización nueva.'],
        ];
    } else {
        $steps = [
            $mode === 'crear'
                ? ['title' => 'Nueva cotización', 'text' => 'Se llena en este orden: cliente, partidas y condiciones. Este recorrido solo explica: no guarda ni envía nada.']
                : ['title' => 'La cotización', 'text' => 'Aquí está todo el documento: el cliente arriba, las pestañas con el detalle y abajo las partidas.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La cotización abre en modo ver. Presiona Editar para cambiar datos.'],
            ['sel' => '#qdProgress', 'title' => 'Avance', 'text' => 'Las cinco secciones obligatorias. Haz clic en una para ir a lo que falta.'],
            ['sel' => '#fld-customer_id', 'title' => 'Cliente', 'text' => $mode === 'ver' ? 'A quién se le cotiza, con su RFC.' : 'Búscalo por nombre o RFC con la lupa. Sus datos se llenan solos en las pestañas.'],
            ['sel' => '#fld-valid_until', 'title' => 'Vigencia', 'text' => 'Hasta qué día respetas el precio. Es obligatoria.'],
            ['sel' => '[data-qi-zone="grid"]', 'title' => 'Partidas', 'text' => $mode === 'ver' ? 'Los productos y servicios cotizados, con cantidad y precio.' : 'Los productos y servicios que cotizas, con cantidad y precio. En SKU, la lupa busca en el catálogo.'],
            ['sel' => '[data-qi-act="add"]', 'title' => 'Agregar', 'text' => 'Abre el catálogo para elegir varios productos a la vez.'],
            ['sel' => $tab('condiciones'), 'title' => 'Condiciones comerciales', 'text' => 'Moneda, descuento, vigencia, garantía, fecha de entrega y forma de pago. Las notas para el cliente salen en el PDF; las internas no.'],
            ['sel' => $tab('facturacion'), 'title' => 'Facturación (CFDI)', 'text' => 'Los datos para facturarle: RFC, régimen, uso de CFDI, código postal fiscal, método y forma de pago del SAT. Si falta algo te avisa, pero sí deja guardar.'],
            ['sel' => $tab('cxc'), 'title' => 'Cuentas por cobrar', 'text' => 'Arriba, cuánto debe hoy el cliente. Aquí pones el anticipo y los días de crédito, y ves cuándo vencería cada cobro.'],
            ['sel' => $tab('envio'), 'title' => 'Envío / Dirección', 'text' => 'Cómo llega el material, a qué dirección y cuánto cuesta el envío. Puedes agregar el flete como una partida.'],
            ['sel' => $tab('interlocutor'), 'title' => 'Interlocutor / Contacto', 'text' => 'La persona que recibe el PDF. Si no eliges a nadie, va al correo del cliente. También dice a qué negocio del embudo está ligada.'],
            ['sel' => $tab('pedido'), 'title' => 'Requisición y entrega', 'text' => 'De qué almacén se surte y si hay existencias de cada partida. La requisición se genera cuando el cliente acepta.'],
            ['sel' => $tab('servicio'), 'title' => 'Servicio técnico', 'text' => 'Si cotizas una instalación o mantenimiento, deja listos el tipo, la fecha, la dirección y los técnicos, que se asignan en la lista de abajo.'],
            ['sel' => $tab('proyecto'), 'title' => 'Proyecto', 'text' => 'Liga la cotización a un proyecto que ya exista. Si no es parte de uno, déjala en «Sin proyecto».'],
            ['sel' => $tab('seguimiento'), 'title' => 'Seguimiento', 'text' => 'De dónde llegó el cliente, en qué etapa del embudo va y sus tareas pendientes.'],
            ['sel' => $tab('aprobacion'), 'title' => 'Aprobación', 'text' => 'Todavía no está disponible: dice «Próximamente».'],
            ['sel' => $tab('status'), 'title' => 'Status', 'text' => 'Un resumen: el estado de la cotización, qué secciones obligatorias faltan y qué documentos ha generado.'],
            ['sel' => $tab('documentos'), 'show' => '#qdDocSide', 'title' => 'Documentos', 'text' => 'Descarga el PDF o míralo a la derecha de las partidas. Aparece cuando la cotización ya está guardada.'],
            ['sel' => $tab('historial'), 'title' => 'Historial', 'text' => 'Lo que ha pasado con la cotización y los documentos que salieron de ella.'],
            ['sel' => '[data-sap-action="pdf"]', 'title' => 'Vista previa PDF', 'text' => 'Revisa cómo la va a ver el cliente antes de mandarla.'],
            ['sel' => '[data-sap-action="save-draft"]', 'title' => 'Guardar borrador', 'text' => 'La guarda sin mandarla al cliente. Puedes terminarla después.'],
            ['sel' => '[data-sap-action="save-send"]', 'title' => 'Guardar y enviar', 'text' => 'La guarda y abre «Enviar por correo»: ahí eliges la plantilla, ajustas los datos y ves el correo antes de mandarlo.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Se activa cuando cambias algo. Si falta un dato, te lleva al campo que hay que corregir.'],
            ['sel' => '[data-sap-action="send"]', 'title' => 'Enviar al cliente', 'text' => 'Abre «Enviar por correo» para elegir la plantilla y mandar el PDF. Solo se puede con cotizaciones abiertas o enviadas.'],
            ['sel' => '[data-sap-action="status"]', 'title' => 'Cambiar estado', 'text' => 'Cuando el cliente acepta, elige «Tratada completamente»: ahí se genera la requisición.'],
            ['sel' => '#qdFlow', 'title' => 'Flujo', 'text' => 'Lo que sigue después de aceptar: requisición, entrega y factura. Haz clic en un paso para ver su pestaña.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
