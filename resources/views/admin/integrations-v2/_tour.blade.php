{{-- Pasos del recorrido de Integraciones. $slug vacío = la hoja; $editing solo en las fichas. --}}
@php
    $slug = $slug ?? null;
    $editing = $editing ?? false;
    $p = fn (string $tab) => '[data-sap-tab-panel="' . $tab . '"] ';
    $toMethods = auth()->user()?->hasPermission('payment-methods', 'view')
        ? ['label' => 'Seguir en Métodos de Pago', 'url' => route('admin.payment-methods-v2.index', ['recorrido' => 1])] : null;
    $next = null;

    if (! $slug) {
        $next = ['label' => 'Seguir en Mercado Pago', 'url' => route('admin.integrations-v2.show', ['slug' => 'mercadopago', 'recorrido' => 1])];
        $steps = [
            ['title' => 'Integraciones', 'text' => 'Aquí están los servicios externos que usa el sistema: cobros, correo, WhatsApp y más. Desde esta lista ves cuáles funcionan y cuáles necesitan algo.'],
            ['col' => 'Estado', 'title' => 'Estado', 'text' => '«Conectada»: lista para usarse. «Incompleta»: falta algún dato. «Con errores»: revisa sus datos. «Sin configurar»: todavía no se ha dado de alta.'],
            ['col' => 'Detalle', 'title' => 'Detalle', 'text' => 'Dice en pocas palabras qué está listo y qué falta en cada integración.'],
            ['sel' => '[data-grid] tbody a[href*="/mercadopago"]', 'title' => 'Abrir una integración', 'text' => 'Haz clic en el nombre para abrir su ficha. Mercado Pago es la que permite cobrar en la tienda.'],
        ];
    } elseif ($slug === 'mercadopago') {
        $next = $editing ? null : $toMethods;
        $steps = [
            ['title' => 'Mercado Pago', 'text' => 'Para cobrar en la tienda se necesitan dos cosas: guardar aquí las claves y tener un método activo en Métodos de Pago.'],
            ['sel' => $p('resumen') . '.is-main', 'title' => 'Dos formas de cobrar', 'text' => '«Tarjeta» cobra dentro de tu tienda. «Checkout Pro» abre la página de Mercado Pago. Cada una tiene sus propias claves y puedes usar solo una.'],
            ['sel' => $p('resumen') . '.is-side', 'title' => 'Pendientes', 'text' => 'Aquí aparece lo que falta para poder cobrar. Empieza por esta lista.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La ficha abre en modo ver. Presiona Editar para guardar o cambiar claves.'],
            ['sel' => $p('checkout-pro') . '[data-field="checkout_pro.mode"]', 'title' => 'Modo activo', 'text' => '«Pruebas» no cobra dinero. «Producción» hace cobros reales. La tienda usa las claves del modo que elijas aquí.'],
            ['sel' => $p('checkout-pro') . '.iv2-set', 'title' => 'Claves', 'text' => 'Se copian de tu cuenta de Mercado Pago Developers, en las credenciales de la aplicación. Checkout Pro cobra con el Access Token, que se guarda cifrado: después solo verás sus últimos 4 caracteres.'],
            ! ($canEdit ?? false) ? null : ['sel' => $p('checkout-pro') . '[data-iv2-test]', 'title' => 'Probar conexión', 'text' => 'Comprueba que Mercado Pago acepta las claves ya guardadas. No hace ningún cobro.'],
            ['sel' => $p('checkout-pro') . '.iv2-kv', 'title' => '¿Ya sale en la tienda?', 'text' => 'Si las claves están completas pero dice «No se muestra», falta el método: crea o activa en Métodos de Pago uno de tipo «Pasarela de pago» con Mercado Pago y el canal «Tienda en línea».'],
            ['sel' => $p('tarjeta') . '.iv2-set', 'title' => 'Claves de Tarjeta', 'text' => 'Son de otra aplicación de Mercado Pago. Aquí sí hacen falta las dos: Public Key y Access Token.'],
            ['sel' => $p('webhook') . '.is-side', 'title' => 'Webhook', 'text' => 'Pega esta dirección en Mercado Pago, en las dos aplicaciones. Por ahí avisa cuando un pago se aprueba o se rechaza.'],
            ['sel' => $p('webhook') . '.is-main', 'title' => 'Firma secreta', 'text' => 'Confirma que los avisos vienen de Mercado Pago. Si usas las dos aplicaciones, guarda las dos firmas: con una sola, los avisos de la otra se rechazan.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Guarda los cambios. Si dejas vacía una clave que ya estaba guardada, se conserva.'],
            ['sel' => '[data-sap-tab="historial"]', 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo. Nunca muestra el valor de las claves.'],
        ];
    } elseif ($slug === 'correo-smtp') {
        $steps = [
            ['title' => 'Correo SMTP', 'text' => 'Es la cuenta con la que el sistema envía correos, como cotizaciones y avisos de pedidos.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'La ficha abre en modo ver. Presiona Editar para cambiar los datos.'],
            ['sel' => $p('config') . '.pvf-sec:nth-child(1)', 'title' => 'Servidor de salida', 'text' => 'Servidor, puerto, cifrado, usuario y contraseña. Te los da tu proveedor de correo.'],
            ! ($canEdit ?? false) ? null : ['sel' => '[data-iv2-test]', 'title' => 'Probar conexión', 'text' => 'Comprueba los datos ya guardados. No envía ningún correo.'],
            ['sel' => $p('config') . '.pvf-sec:nth-child(2)', 'title' => 'Remitente', 'text' => 'El nombre, el correo y la firma que ve quien recibe el mensaje.'],
            ['sel' => $p('config') . '.pvf-sec:nth-child(3)', 'title' => 'Respuestas a clientes', 'text' => 'La cuenta que se usa al contestar desde la bandeja de leads.'],
            ['sel' => $p('config') . '.pvf-sec:nth-child(4)', 'title' => 'Enviar una prueba', 'text' => 'Escribe un correo y envía un mensaje real para confirmar que llega.'],
            ['sel' => '[data-sap-action="save"]', 'title' => 'Guardar', 'text' => 'Guarda los cambios. Si dejas vacía una contraseña que ya estaba guardada, se conserva.'],
            ['sel' => '[data-sap-tab="historial"]', 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo. Nunca muestra las contraseñas.'],
        ];
    } else {
        $steps = [
            ['title' => $item[1], 'text' => 'Esta ficha muestra el estado real de la integración.'],
            ['sel' => $p('config') . '.pvf-sec', 'title' => 'Qué hay configurado', 'text' => 'Los datos que el sistema tiene guardados en este momento.'],
            ['sel' => '[data-sap-action="edit"]', 'title' => 'Editar', 'text' => 'Abre la pantalla clásica, donde se administra esta integración.'],
            ['sel' => '[data-sap-tab="historial"]', 'title' => 'Historial', 'text' => 'Muestra quién cambió algo y cuándo.'],
        ];
    }
@endphp
<x-sap.tour :steps="$steps" :next="$next" />
