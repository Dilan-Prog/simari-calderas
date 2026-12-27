<?php

namespace App\Support\EmailTemplates;

/**
 * Plantillas de correo — bloques del editor y su HTML de correo (tablas y estilos en línea, 600 px). Mismos nombres y
 * propiedades que el armador de Email Marketing (blockTypes.js), más los bloques «Datos del sistema» (d_*), que salen
 * como {{block.…}} y se llenan al enviar.
 * Lo que va entre <!--if:clave--> y <!--/if--> se quita al enviar cuando ese dato está vacío (Renderer::fill).
 */
class Blocks
{
    public const MAX = 60;

    private const T = ['texto' => '', 'tamano' => 14, 'color' => '#4b5563', 'align' => 'left', 'bg' => '#ffffff', 'padding' => 22, 'bold' => false];

    /** tipo => [nombre, clase, propiedades de fábrica]. */
    public static function types(): array
    {
        $data = fn (string $n, string $t) => [$n, 'data', ['texto' => $t, 'bg' => '#ffffff', 'padding' => 18]];

        return [
            'd_cot' => $data('Resumen', 'Tu cotización'),
            'd_part' => $data('Productos', 'Productos'),
            'd_pago' => $data('Datos de pago', 'Datos para tu pago'),
            'd_guia' => $data('Rastreo', 'Tu envío'),
            'd_dir' => $data('Dirección', 'Se entrega en'),
            'cols1' => ['1 columna', 'cols', ['n' => 1, 'c1' => 'Escribe aquí', 'bg' => '#ffffff', 'padding' => 18]],
            'cols2' => ['2 columnas', 'cols', ['n' => 2, 'c1' => 'Columna 1', 'c2' => 'Columna 2', 'bg' => '#ffffff', 'padding' => 18]],
            'cols3' => ['3 columnas', 'cols', ['n' => 3, 'c1' => 'Columna 1', 'c2' => 'Columna 2', 'c3' => 'Columna 3', 'bg' => '#ffffff', 'padding' => 18]],
            'espaciador' => ['Espaciador', 'space', ['alto' => 28, 'bg' => '#ffffff']],
            'divisor' => ['Divisor', 'rule', ['color' => '#e8eaed', 'grosor' => 1, 'bg' => '#ffffff', 'padding' => 16]],
            'texto' => ['Texto', 'text', ['texto' => 'Hola {{contact.name}}, escribe aquí tu mensaje.'] + self::T],
            'titulo' => ['Título', 'text', ['texto' => 'Título del correo', 'tamano' => 24, 'color' => '#17191c', 'bold' => true] + self::T],
            'imagen' => ['Imagen', 'img', ['url' => '', 'texto' => 'Imagen', 'ancho' => 100, 'align' => 'center', 'bg' => '#ffffff', 'padding' => 20]],
            'boton' => ['Botón', 'btn', ['texto' => 'Ver catálogo', 'url' => 'https://equitermindustries.com.mx/catalogo', 'btnBg' => '#ff6213', 'color' => '#ffffff', 'radio' => 6, 'align' => 'left', 'bg' => '#ffffff', 'padding' => 20]],
            'imgtexto' => ['Foto y texto', 'imgtexto', ['url' => '', 'texto' => 'Describe aquí el equipo y su beneficio principal.', 'bg' => '#ffffff', 'padding' => 20]],
            'video' => ['Video', 'video', ['texto' => 'Ver video', 'url' => '', 'img' => '', 'bg' => '#ffffff', 'padding' => 20]],
            'social' => ['Redes', 'social', ['facebook' => '', 'instagram' => '', 'linkedin' => '', 'align' => 'center', 'bg' => '#ffffff', 'padding' => 18]],
            'logo' => ['Logo', 'img', ['url' => '', 'texto' => 'Equiterm Industries', 'ancho' => 34, 'align' => 'left', 'bg' => '#ffffff', 'padding' => 22]],
            'menu' => ['Menú', 'text', ['texto' => 'Productos · Servicios · Contacto', 'tamano' => 13, 'color' => '#6b7280', 'align' => 'center', 'padding' => 14, 'bold' => true] + self::T],
            'footer' => ['Pie legal', 'text', ['texto' => 'Equiterm Industries · equitermindustries.com.mx', 'tamano' => 12, 'color' => '#6b7280', 'align' => 'center', 'bg' => '#f7f8fa'] + self::T],
        ];
    }

    /** Bloques de «Datos del sistema» de cada uso: tipo => variable que los llena. */
    public static function data(string $use): array
    {
        return match ($use) {
            'cotizacion' => ['d_cot' => 'block.quote_summary', 'd_part' => 'block.quote_items'],
            'pedido' => ['d_part' => 'block.order_items', 'd_pago' => 'block.order_payment', 'd_guia' => 'block.order_tracking', 'd_dir' => 'block.order_address'],
            'carrito' => ['d_part' => 'cart.items_table'],
            default => [],
        };
    }

    /** Paleta del editor para un uso: [grupo => tipos]. */
    public static function palette(string $use): array
    {
        return array_filter([
            'Datos del sistema' => array_keys(self::data($use)),
            'Estructura' => ['cols1', 'cols2', 'cols3', 'espaciador', 'divisor'],
            'Contenido' => ['texto', 'titulo', 'imagen', 'boton', 'imgtexto'],
            'Multimedia' => ['video', 'social'],
            'Encabezado y pie' => ['logo', 'menu', 'footer'],
        ]);
    }

    /** Deja solo tipos y propiedades conocidos, con su tipo de dato y dentro de rango. */
    public static function clean(mixed $blocks): array
    {
        $types = self::types();
        $out = [];
        foreach (is_array($blocks) ? $blocks : [] as $b) {
            $tipo = is_array($b) ? ($b['tipo'] ?? null) : null;
            if (! is_string($tipo) || ! isset($types[$tipo])) {
                continue;
            }
            $props = [];
            foreach ($types[$tipo][2] as $k => $def) {
                $v = is_array($b['props'] ?? null) && array_key_exists($k, $b['props']) ? $b['props'][$k] : $def;
                $v = is_scalar($v) ? $v : $def;
                if (in_array($k, ['color', 'bg', 'btnBg'], true)) {
                    $v = preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', (string) $v) ? strtolower((string) $v) : $def;
                } elseif ($k === 'align') {
                    $v = in_array($v, ['left', 'center', 'right'], true) ? $v : $def;
                } elseif ($k === 'n') {
                    $v = $def;
                } elseif (is_bool($def)) {
                    $v = filter_var($v, FILTER_VALIDATE_BOOL);
                } elseif (is_int($def)) {
                    [$min, $max] = ['ancho' => [5, 100], 'tamano' => [9, 48], 'grosor' => [1, 12], 'alto' => [4, 160]][$k] ?? [0, 80];
                    $v = is_numeric($v) ? max($min, min($max, (int) round((float) $v))) : $def;
                } else {
                    $v = mb_substr(trim((string) $v), 0, 5000);
                }
                $props[$k] = $v;
            }
            $out[] = ['id' => 'b' . (count($out) + 1), 'tipo' => $tipo, 'props' => $props];
        }

        return array_slice($out, 0, self::MAX);
    }

    /** ¿El enlace se puede usar? http(s), correo, teléfono, ruta del sitio o una variable; nunca javascript:. */
    public static function safeUrl(string $url): bool
    {
        return (bool) preg_match('#^(https?://|mailto:|tel:|/(?!/)|\{\{[\w.]+\}\})#i', trim($url));
    }

    /** Correo completo a partir de los bloques. */
    public static function html(array $blocks, string $use): string
    {
        $body = implode("\n", array_map(fn ($b) => self::one($b, $use), $blocks));

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f2f3f5">' . "\n"
            . '<tr><td align="center" style="padding:24px 12px;">' . "\n"
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;">' . "\n"
            . $body . "\n</table>\n</td></tr>\n</table>";
    }

    /** Una fila <tr> del correo. */
    public static function one(array $b, string $use): string
    {
        $type = self::types()[$b['tipo']] ?? null;
        if (! $type) {
            return '';
        }
        $p = ($b['props'] ?? []) + $type[2];
        $font = 'font-family:Arial,Helvetica,sans-serif;';
        $row = fn (string $inner) => '<tr><td align="' . ($p['align'] ?? 'left') . '" bgcolor="' . $p['bg'] . '" style="padding:' . $p['padding'] . 'px;">' . $inner . '</td></tr>';

        switch ($type[1]) {
            case 'text':
                return $row('<div style="' . $font . 'font-size:' . $p['tamano'] . 'px;line-height:' . ($p['tamano'] > 18 ? '1.3' : '1.6') . ';color:' . $p['color'] . ';text-align:' . $p['align'] . ';font-weight:' . ($p['bold'] ? 'bold' : 'normal') . ';">' . self::text($p['texto']) . '</div>');
            case 'btn':
                $html = $row('<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="' . $p['align'] . '"><tr><td bgcolor="' . $p['btnBg'] . '" style="border-radius:' . $p['radio'] . 'px;"><a href="' . self::href($p['url']) . '" style="display:inline-block;padding:12px 22px;' . $font . 'font-size:14px;font-weight:bold;color:' . $p['color'] . ';text-decoration:none;">' . self::text($p['texto']) . '</a></td></tr></table>');

                return preg_match('/^\{\{([\w.]+)\}\}$/', trim($p['url']), $m) ? self::when($m[1], $html) : $html;
            case 'img':
                $src = $b['tipo'] === 'logo' && $p['url'] === '' ? self::logo() : $p['url'];

                return $src === '' ? '' : $row('<img src="' . self::href($src) . '" width="' . round(556 * $p['ancho'] / 100) . '" alt="' . e($p['texto']) . '" style="display:inline-block;border:0;max-width:100%;height:auto;">');
            case 'rule':
                return $row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td height="' . $p['grosor'] . '" bgcolor="' . $p['color'] . '" style="line-height:0;font-size:0;">&nbsp;</td></tr></table>');
            case 'space':
                return '<tr><td height="' . $p['alto'] . '" bgcolor="' . $p['bg'] . '" style="line-height:0;font-size:0;">&nbsp;</td></tr>';
            case 'cols':
                $tds = '';
                for ($i = 1; $i <= $p['n']; $i++) {
                    $tds .= '<td width="' . intdiv(100, $p['n']) . '%" valign="top" style="' . $font . 'font-size:14px;line-height:1.5;color:#4b5563;padding:0 6px;">' . self::text($p['c' . $i] ?? '') . '</td>';
                }

                return $row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $tds . '</tr></table>');
            case 'imgtexto':
                $img = $p['url'] === '' ? '' : '<td width="38%" valign="top"><img src="' . self::href($p['url']) . '" width="210" alt="" style="display:block;border:0;max-width:100%;height:auto;"></td>';

                return $row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $img . '<td valign="top" style="' . $font . 'font-size:14px;line-height:1.6;color:#4b5563;padding-left:' . ($img ? 14 : 0) . 'px;">' . self::text($p['texto']) . '</td></tr></table>');
            case 'video':
                $in = $p['img'] === '' ? '&#9654; ' . self::text($p['texto']) : '<img src="' . self::href($p['img']) . '" width="556" alt="' . e($p['texto']) . '" style="display:block;border:0;max-width:100%;height:auto;">';

                return $row('<a href="' . self::href($p['url']) . '" style="' . $font . 'font-size:14px;font-weight:bold;color:#c2410c;">' . $in . '</a>');
            case 'social':
                $links = [];
                foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'] as $k => $n) {
                    if ($p[$k] !== '') {
                        $links[] = '<a href="' . self::href($p[$k]) . '" style="color:#c2410c;font-weight:bold;text-decoration:none;">' . $n . '</a>';
                    }
                }

                return $links ? $row('<div style="' . $font . 'font-size:13px;color:#6b7280;text-align:' . $p['align'] . ';">' . implode(' &nbsp;·&nbsp; ', $links) . '</div>') : '';
            case 'data':
                $key = self::data($use)[$b['tipo']] ?? null;
                if (! $key) {
                    return '';
                }

                return self::when($key, $row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e6e8eb;border-radius:6px;' . $font . 'font-size:14px;color:#374151;">'
                    . ($p['texto'] !== '' ? '<tr><td bgcolor="#f8f9fa" style="padding:9px 12px;font-weight:bold;color:#17191c;">' . self::text($p['texto']) . '</td></tr>' : '')
                    . '<tr><td>{{' . $key . '}}</td></tr></table>'));
        }

        return '';
    }

    /** Filas de un bloque de datos: [etiqueta, valor, ¿negritas?]. Sin filas devuelve '' (el bloque no sale). */
    public static function rows(array $rows): string
    {
        if (! $rows) {
            return '';
        }
        $html = '';
        foreach ($rows as $r) {
            $b = empty($r[2]) ? '' : 'font-weight:bold;color:#17191c;';
            $html .= '<tr><td style="padding:8px 12px;border-top:1px solid #eef0f2;' . $b . '">' . e($r[0]) . '</td><td align="right" style="padding:8px 12px;border-top:1px solid #eef0f2;' . $b . '">' . nl2br(e($r[1]), false) . '</td></tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#374151;">' . $html . '</table>';
    }

    /** Cambia el primer bloque de ese tipo por otro texto (ajuste de un solo envío o de un correo automático). */
    public static function withText(array $blocks, string $tipo, string $texto): array
    {
        foreach ($blocks as $i => $b) {
            if (($b['tipo'] ?? '') === $tipo) {
                $blocks[$i]['props']['texto'] = $texto;
                break;
            }
        }

        return $blocks;
    }

    public static function firstText(array $blocks, string $tipo): ?string
    {
        foreach ($blocks as $b) {
            if (($b['tipo'] ?? '') === $tipo) {
                return (string) ($b['props']['texto'] ?? '');
            }
        }

        return null;
    }

    public static function logo(): string
    {
        return '/images/logo/Negro-color/' . rawurlencode('Recurso 5equiterm-logo-negro-color-2x.png');
    }

    private static function when(string $key, string $html): string
    {
        return '<!--if:' . $key . '-->' . $html . '<!--/if-->';
    }

    private static function href(string $url): string
    {
        $url = trim($url);
        if (! self::safeUrl($url)) {
            return '#';
        }

        return e($url[0] === '/' ? url($url) : $url);
    }

    /** Texto del bloque: se escapa; de las plantillas anteriores se respetan negritas, cursivas, saltos y enlaces. */
    private static function text(string $t): string
    {
        if (! preg_match('#</?(b|strong|i|em|u|br|a)\b[^>]*>#i', $t)) {
            return nl2br(e($t, false), false);
        }
        $t = strip_tags($t, '<b><strong><i><em><u><br><a>');

        return nl2br(preg_replace_callback('#<(/?)(\w+)([^>]*)>#', function ($m) {
            $href = $m[1] === '' && strtolower($m[2]) === 'a' && preg_match('/href\s*=\s*(["\'])(.*?)\1/i', $m[3], $h) ? ' href="' . self::href(html_entity_decode($h[2])) . '" style="color:#c2410c;"' : '';

            return '<' . $m[1] . strtolower($m[2]) . $href . '>';
        }, $t), false);
    }
}
