{{-- Pasos del recorrido de Métodos de Pago. Sin $method = la hoja; $mode en la ficha (ver | editar | crear). --}}
@php
    $mode = $mode ?? null;
    $p = fn (string $tab) => '[data-sap-tab-panel="' . $tab . '"] ';
    $next = null;

    if (! $mode) {
        if (auth()->user()?->hasPermission('payment-methods', 'create')) {
            $next = ['label' => 'Seguir en Crear', 'url' => route('admin.payment-methods-v2.create', ['recorrido' => 1])];
        }
        $steps = [
            ['title' => 'Métodos de Pago', 'text' => 'Aquí decides con qué formas de pago pueden comprar tus clientes en la tienda.'],
            ['col' => 'En la tienda', 'title' => 'En la tienda', 'text' => 'Es la columna más importante. «Se muestra»: el cliente lo puede elegir. «Faltan claves»: falta guardar las de Mercado Pago en Integraciones. «Sin cobro en línea»: crea el pedido, pero no lo cobra.'],
            ['col' => 'Estado', 'title' => 'Estado', 'text' => 'Un método inactivo no aparece en la tienda. Puedes cambiarlo aquí mismo con doble clic y luego Guardar.'],
            ['col' => 'Orden', 'title' => 'Orden', 'text' => 'El número menor sale primero al pagar. También se cambia con doble clic y Guardar.'],
            ['col' => 'Canales', 'title' => 'Canales', 'text' => 'En línea solo aparecen los que dicen «Tienda en línea». «Sin definir» cuenta como disponible en todos.'],
            ['sel' => '[data-sap-action="delete"]', 'title' => 'Eliminar', 'text' => 'Un método con pedidos o cobros no se puede eliminar. En ese caso, desactívalo.'],
            ['sel' => '[data-sap-action="create"]', 'title' => 'Crear', 'text' => 'Da de alta un método nuevo. Antes revisa que no exista: para Mercado Pago basta uno, que sirve para Tarjeta y Checkout Pro.'],
        ];
    } else {
        $steps = [
            $mode === 'crear'
                ? ['title' => 'Nuevo método de pago', 'text' => 'Llena los campos con * y guarda. Este recorrido solo explica: no guarda nada.']
                : ['title' => 'Ficha del método', 'text' => 'Aquí está todo lo que define a este método de pago y si el cliente lo ve en la tienda.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La ficha abre en modo ver. Presiona Editar para cambiar datos.'],
            ['sel' => $p('general') . '[data-field="type"]', 'title' => 'Tipo de método', 'text' => 'Según el tipo cambian los datos que se piden. Para Mercado Pago elige «Pasarela de pago».'],
            ['sel' => $p('general') . '[data-field="name"]', 'title' => 'Nombre', 'text' => 'Escribe uno que tus clientes reconozcan. Mercado Pago aparece en la tienda con sus propios nombres: «Tarjeta» y «Mercado Pago».'],
            ['sel' => $p('general') . '[data-field="is_active"]', 'title' => 'Activo', 'text' => 'Si está inactivo, no aparece en la tienda.'],
            ['sel' => $p('general') . '.iv2-kv', 'title' => 'En la tienda', 'text' => 'Dice si el cliente lo ve hoy y, si no, por qué.'],
            ['sel' => '[data-sap-tab="detalle"]', 'title' => 'Detalle del método', 'text' => 'Los datos propios del tipo: la cuenta bancaria, el procesador, el convenio o el plazo de crédito.'],
            ['sel' => $p('detalle') . '[data-field="bank_name"]', 'title' => 'Cuenta bancaria', 'text' => 'Captura el banco y la CLABE, o al menos el número de cuenta. Es a donde te deposita el cliente.'],
            ['sel' => $p('detalle') . '[data-field="details.processor"]', 'title' => 'Procesador', 'text' => 'Elige Mercado Pago. Es el único con el que la tienda cobra en línea; con los demás solo se crea el pedido.'],
            ['sel' => $p('detalle') . '.iv2-kv', 'title' => 'Claves de cobro', 'text' => 'Las claves no se escriben aquí. Si dice «Faltan claves», guárdalas en Integraciones › Mercado Pago.'],
            ['sel' => $p('disponibilidad') . '[data-field="channels.online"]', 'title' => 'Tienda en línea', 'text' => 'Déjalo en «Sí» para que el cliente lo vea al pagar en la tienda.'],
            ['sel' => $p('disponibilidad') . '[data-field="min_amount"]', 'title' => 'Montos', 'text' => 'Si pones un mínimo o un máximo, solo aparece cuando el total del pedido, con IVA y envío, está dentro. Vacío es sin límite.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Si falta algo, te lleva al campo que hay que corregir.'],
            $mode === 'crear' ? null : ['sel' => '[data-sap-tab="historial"]', 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
