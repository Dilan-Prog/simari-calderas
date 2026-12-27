<?php

namespace App\Support\EmailTemplates;

/**
 * Plantillas de correo — para qué sirve cada una y qué variables llena el sistema en ese uso (Plantillas-correo.dc.html,
 * aprobado el 27 dic 2026). «Portal» y «Avisos internos» del diseño entran cuando esos correos usen plantillas.
 */
class Catalog
{
    public const USES = [
        'cotizacion' => ['Cotización', 'info', 'Enviar cotización y su recordatorio'],
        'pedido' => ['Pedido de la tienda', 'warn', 'Pedido recibido, pago, envío, entrega y cancelación'],
        'carrito' => ['Carrito abandonado', 'brand', 'Recordatorio de compra pendiente'],
        'campana' => ['Campaña o secuencia', 'neu', 'Email Marketing'],
    ];

    /** Qué sale en lugar de un dato vacío. Lo que no está aquí se omite; un botón sin enlace no sale. */
    public const EMPTY = [
        'contact.name' => 'cliente', 'quote.valid_until' => 'sin fecha límite', 'quote.seller' => 'tu asesor',
        'order.payment_method' => 'No especificado', 'order.carrier' => 'la paquetería',
    ];

    private const CONTACT = [
        ['contact.name', 'Nombre del contacto', 'Juan Pérez', '«cliente»'],
        ['contact.company', 'Empresa del contacto', 'Empresa de Ejemplo S.A. de C.V.', 'Se omite'],
        ['contact.email', 'Correo del contacto', 'juan@ejemplo.com', 'Siempre existe'],
    ];

    private const VARS = [
        'cotizacion' => [
            ['quote.quote_number', 'Folio de la cotización', 'COT-EJEMPLO-0001', 'Siempre existe'],
            ['quote.total', 'Total (sin signo ni moneda)', '48,720.00', 'Siempre existe'],
            ['quote.currency', 'Moneda', 'MXN', 'Siempre existe'],
            ['quote.valid_until', 'Vigencia', '15/01/2027', '«sin fecha límite»'],
            ['quote.notes', 'Notas de la cotización', 'Precio incluye puesta en marcha.', 'Se omite'],
            ['quote.seller', 'Asesor que la envía', 'Jorge Luna', '«tu asesor»'],
            ['quote.url', 'Enlace para verla en el portal', 'https://equitermindustries.com.mx/customer', 'Sin acceso al portal, el botón no sale'],
        ],
        'pedido' => [
            ['order.number', 'Folio del pedido', 'PW-EJEMPLO-0001', 'Siempre existe'],
            ['order.total', 'Total del pedido', '$12,450.00 MXN', 'Siempre existe'],
            ['order.payment_method', 'Método de pago', 'Transferencia bancaria', '«No especificado»'],
            ['order.carrier', 'Paquetería', 'Paquetería de ejemplo', '«la paquetería»'],
            ['order.tracking', 'Número de guía', '1234567890', 'Se omite'],
            ['order.url', 'Enlace de rastreo', 'https://rastreo.ejemplo.com/', 'Sin rastreo, el botón no sale'],
        ],
        'carrito' => [
            ['cart.total', 'Total del carrito', '$8,990.00', 'Siempre existe'],
            ['cart.recovery_url', 'Enlace para retomar la compra', 'https://equitermindustries.com.mx/carrito', 'Siempre existe'],
        ],
        'campana' => [
            ['deal.name', 'Nombre del negocio', 'Suavizador para hotel', 'Solo si el envío sale de un negocio'],
            ['deal.amount', 'Monto del negocio', '120,000.00', 'Solo si el envío sale de un negocio'],
            ['unsubscribe_url', 'Enlace de baja', 'https://equitermindustries.com.mx/', 'Se agrega al enviar'],
        ],
    ];

    /** @return array<int,array{0:string,1:string,2:string,3:string}> [clave, nombre, ejemplo, si no hay dato] */
    public static function vars(string $use): array
    {
        return array_merge(self::CONTACT, self::VARS[$use] ?? []);
    }

    public static function use(?string $use): string
    {
        return isset(self::USES[$use]) ? $use : 'campana';
    }

    /** Uso de una plantilla anterior, por las variables que ya trae. */
    public static function guess(string $text): string
    {
        return str_contains($text, '{{quote.') ? 'cotizacion' : (str_contains($text, '{{cart.') ? 'carrito' : (str_contains($text, '{{order.') ? 'pedido' : 'campana'));
    }

    /** Variables escritas en el texto que ese uso no puede llenar. */
    public static function unknown(string $text, string $use): array
    {
        $ok = array_merge(array_column(self::vars($use), 0), array_keys(self::sampleData($use)));
        preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/', $text, $m);

        return array_values(array_unique(array_diff($m[1], $ok)));
    }

    /** clave => valor de ejemplo. */
    public static function sample(string $use): array
    {
        return array_column(self::vars($use), 2, 0);
    }

    /** Bloques del sistema con datos de ejemplo: clave => HTML. */
    public static function sampleData(string $use): array
    {
        $items = [['1 × Bomba 1.5 HP para alberca', '$9,850.00'], ['2 × Filtro de sedimentos 20"', '$2,600.00'], ['Total', '$12,450.00 MXN', true]];

        return match ($use) {
            'cotizacion' => ['block.quote_summary' => Blocks::rows([['Folio', 'COT-EJEMPLO-0001'], ['Válida hasta', '15/01/2027'], ['Total', '$48,720.00 MXN', true]]), 'block.quote_items' => Blocks::rows($items)],
            'pedido' => [
                'block.order_payment' => Blocks::rows([['Banco', 'Banco de ejemplo'], ['CLABE', '000000000000000000'], ['Referencia', 'PW-EJEMPLO-0001', true]]),
                'block.order_items' => Blocks::rows($items),
                'block.order_tracking' => Blocks::rows([['Paquetería', 'Paquetería de ejemplo'], ['Guía', '1234567890', true]]),
                'block.order_address' => Blocks::rows([['Juan Pérez', 'Calle Ejemplo 123, Aguascalientes']]),
            ],
            'carrito' => ['cart.items_table' => Blocks::rows($items)],
            default => [],
        };
    }
}
