<?php

namespace App\Support\EmailTemplates;

/** Diseños con los que arranca una plantilla nueva y los que deja la migración (Plantillas-correo.dc.html). */
class Starters
{
    /** «Diseño básico» de cada uso. */
    public static function basic(string $use): array
    {
        return match ($use) {
            'cotizacion' => self::cotizacion(),
            'pedido' => self::pedido('Novedades de tu pedido', 'Hola {{contact.name}}, estos son los datos de tu pedido {{order.number}}.', ['d_part', 'd_dir']),
            'carrito' => self::make([['logo'], ['titulo', 'Dejaste algo en tu carrito'], ['texto', 'Hola {{contact.name}}, guardamos los productos que elegiste.'], ['d_part'], ['boton', 'Terminar mi compra', '{{cart.recovery_url}}'], ['footer']]),
            default => self::make([['logo'], ['titulo'], ['texto'], ['boton'], ['footer']]),
        };
    }

    /** Plantillas que deja la migración, todas «Disponibles»: [nombre, uso, asunto, bloques]. */
    public static function seeds(): array
    {
        $see = ['boton', 'Ver cotización', '{{quote.url}}'];

        return [
            ['Cotización · Con productos', 'cotizacion', '{{contact.name}}, tu cotización {{quote.quote_number}} está lista', self::make([['logo'], ['titulo', '{{contact.name}}, este es el equipo que cotizamos'], ['texto', 'Gracias por tu interés. El PDF con el detalle va adjunto.'], ['d_part'], $see, ['texto', 'Precios válidos hasta: {{quote.valid_until}}. Te atiende {{quote.seller}}.'], ['footer']])],
            ['Cotización · Recordatorio', 'cotizacion', '¿Revisaste tu cotización {{quote.quote_number}}?', self::make([['logo'], ['titulo', 'Tu cotización sigue disponible'], ['texto', 'Hola {{contact.name}}, la cotización {{quote.quote_number}} sigue disponible. ¿Te ayudamos con alguna duda?'], ['d_cot'], ['boton', 'Retomar cotización', '{{quote.url}}'], ['footer']])],
            ['Pedido · Recibido, falta pago', 'pedido', 'Recibimos tu pedido {{order.number}}', self::pedido('¡Gracias por tu pedido!', 'Hola {{contact.name}}, recibimos tu pedido {{order.number}}. Para prepararlo, realiza tu pago con estos datos.', ['d_pago', 'd_part'])],
            ['Pedido · Pago confirmado', 'pedido', 'Pago confirmado de tu pedido {{order.number}}', self::pedido('Confirmamos tu pago', 'Hola {{contact.name}}, ya recibimos el pago de tu pedido {{order.number}}. Lo estamos preparando.', ['d_part', 'd_dir'])],
            ['Pedido · En camino', 'pedido', 'Tu pedido {{order.number}} va en camino', self::make([['logo'], ['titulo', 'Tu pedido va en camino'], ['texto', 'Hola {{contact.name}}, entregamos tu pedido {{order.number}} a {{order.carrier}}.'], ['d_guia'], ['boton', 'Rastrear mi pedido', '{{order.url}}'], ['texto', 'Si algo no llega bien, responde este correo.'], ['footer']])],
            ['Pedido · Entregado', 'pedido', 'Entregamos tu pedido {{order.number}}', self::pedido('Tu pedido fue entregado', 'Hola {{contact.name}}, entregamos tu pedido {{order.number}}. Si algo no llegó bien, responde este correo.', ['d_part'])],
            ['Pedido · Cancelado', 'pedido', 'Cancelamos tu pedido {{order.number}}', self::pedido('Cancelamos tu pedido {{order.number}}', 'Hola {{contact.name}}, tu pedido quedó cancelado. Si ya habías pagado, responde este correo y lo revisamos contigo.', [])],
            ['Pedido · Con productos', 'pedido', 'Novedades de tu pedido {{order.number}}', self::basic('pedido')],
        ];
    }

    private static function cotizacion(): array
    {
        return self::make([['logo'], ['titulo', 'Aquí está tu cotización {{quote.quote_number}}'], ['texto', 'Hola {{contact.name}}, gracias por tu interés. El PDF con el detalle va adjunto.'], ['d_cot'], ['boton', 'Ver cotización', '{{quote.url}}'], ['texto', '¿Dudas? Responde este correo y te atiende {{quote.seller}}.'], ['footer']]);
    }

    private static function pedido(string $title, string $text, array $data): array
    {
        return self::make(array_merge([['logo'], ['titulo', $title], ['texto', $text]], array_map(fn ($d) => [$d], $data), [['footer']]));
    }

    /** [tipo, texto?, url?] → bloques completos. */
    private static function make(array $list): array
    {
        return Blocks::clean(array_map(fn ($b) => ['tipo' => $b[0], 'props' => array_filter(['texto' => $b[1] ?? null, 'url' => $b[2] ?? null], fn ($v) => $v !== null)], $list));
    }
}
