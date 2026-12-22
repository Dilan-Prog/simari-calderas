<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;
use Illuminate\Support\Str;

/** Hojas comunes de los catálogos Masstercal, Aquaplus y general: portada, índice, tablas de modelos, servicios y contraportada. */
abstract class ModelBrochure extends Brochure
{
    protected const ART = 'images/masstercal-rinnai/productos-rinnai/';

    protected const BOLD = 'font-weight:bold;';

    /** Recorte para fotos de la tienda que traen texto o margen de sobra, por nombre de archivo. */
    protected const CROPS = ['6a78f320ccdf8.jpg' => [0, 0, 1, .92]];

    private const SERVICES = [
        'calderas' => ['Calderas industriales', 'Mantenimiento, reparación y desincrustación.', 'calderas-industriales'],
        'agua' => ['Tratamiento de agua', 'Para calderas y procesos industriales.', 'calderas-industriales/tratamiento-de-agua-para-calderas-industriales'],
        'quemadores' => ['Calibración de quemadores', 'Ajuste de quemadores y equipos térmicos.', 'servicio-de-calibracion-de-quemadores-y-equipos-termicos-industriales'],
        'chillers' => ['Chillers', 'Mantenimiento de equipos de enfriamiento.', 'servicios-para-chillers-industrial'],
        'automatizacion' => ['Automatización', 'Control de sistemas industriales.', 'servicios-de-automatizacion-de-sistemas-industriales'],
        'hidraulica' => ['Ingeniería hidráulica', 'Diseño y adecuación de redes.', 'servicio-de-ingenieria-hidraulica-industrial'],
    ];

    /** Foto de la tienda de un producto, lista para el panel gris. Null si no tiene o trae fondo negro. */
    protected function own(object $p, bool $gray = true): ?string
    {
        $path = C::path($p->photo);

        return $path ? C::photo($path, 620, static::CROPS[basename($path)] ?? null, true, $gray, true) : null;
    }

    /** La primera foto de la tienda que sirva entre varios productos; si ninguna, la del proyecto ($art, dentro de public/). */
    protected function pick(iterable $ps, ?string $art = null, ?array $crop = null, bool $gray = true): ?string
    {
        foreach ($ps as $p) {
            if ($img = $this->own($p, $gray)) {
                return $img;
            }
        }

        return $art ? C::photo(public_path($art), 620, $crop, true, $gray) : null;
    }

    /** Panel gris con foto; sin foto, el logo de la marca. */
    protected function panel(float $x, float $y, float $w, float $h, ?string $img, float $pad = 14): string
    {
        return C::box($x, $y, $w, $h, 'background:#F3F3F3') . ($img ? C::fit($img, $x + $pad, $y + $pad, $w - 2 * $pad, $h - 2 * $pad)
            : C::fit(C::photo(C::path($this->brand?->logo_url), 600, null, true, true), $x + $w * .2, $y + $pad, $w * .6, $h - 2 * $pad));
    }

    protected function title1(string $txt, string $sub, float $y = 40, string $color = '#1c1c1c'): string
    {
        return C::text(36, $y, 540, 29, $txt, "color:$color;font-weight:bold;letter-spacing:-.7pt") . C::text(36, $y + 40, 480, 10, $sub, 'color:' . ($color === '#fff' ? '#fff' : '#444') . ';line-height:1.45');
    }

    /** Encabezado de color a todo lo ancho. */
    protected function banner(string $title, string $sub, float $h = 150, ?string $bg = null, float $w = 500): string
    {
        return C::box(0, 0, 612, $h, 'background:' . ($bg ?? $this->color)) . C::text(36, 36, $w, 29, $title, 'color:#fff;font-weight:bold;letter-spacing:-.7pt;line-height:1')
            . C::text(36, 78 + 29 * substr_count($title, '<br>'), min($w, 400), 10, $sub, 'color:#fff;line-height:1.45');
    }

    /** @param array $rows [[texto, sku, precio, enlace], …] */
    protected function table(float $x, float $y, float $w, array $rows, float $pad = 4.1, float $size = 8.6): string
    {
        $h = "<table style=\"width:{$w}pt;border-collapse:collapse;font-size:{$size}pt\">";
        $td = "padding:{$pad}pt 0;border-top:.6pt solid #ccc;";
        foreach ($rows as [$name, $sku, $price, $url]) {
            $h .= "<tr><td style=\"{$td}font-weight:bold\"><a href=\"$url\" style=\"color:#1c1c1c\">" . e($name) . "</a></td><td style=\"{$td}color:#666;font-size:" . ($size - 1.2) . 'pt">' . e($sku)
                . "</td><td style=\"{$td}text-align:right;font-weight:bold;color:{$this->color}\">" . C::money($price) . '</td></tr>';
        }

        return C::box($x, $y, $w, 0, '', $h . '</table>');
    }

    /** Renglón de table(). */
    protected function line(object $p, ?string $name = null): array
    {
        return [$name ?? $p->name, $p->sku, $p->price, $this->link($p)];
    }

    protected function front(?string $logo, string $note, string $photo, string $title, string $sub, string $bg): string
    {
        return C::box(0, 408, 612, 304, "background:$bg") . ($logo ? C::fit($logo, 36, 40, 170, 64, 'l') : C::fit($this->houseLogo(), 36, 40, 190, 60, 'l'))
            . C::text(336, 46, 240, 26, 'Catálogo ' . $this->year(), 'font-weight:bold;text-align:right;letter-spacing:-.6pt') . C::text(336, 78, 240, 8.6, $note, 'text-align:right;color:#555') . $photo
            . C::text(36, 438, 540, 50, $title, 'color:#fff;font-weight:bold;letter-spacing:-2pt;line-height:.96') . C::text(36, 640, 360, 11, $sub, 'color:#fff;line-height:1.45')
            . C::fit($this->houseLogo(), 36, 730, 170, 44, 'l') . C::text(306, 738, 270, 9, '<b>' . $this->phone() . '</b> &nbsp; WhatsApp', 'text-align:right') . C::text(306, 752, 270, 9, $this->site(), 'text-align:right;color:#555');
    }

    /** Índice (hoja 2) con lo que se haya apuntado en $this->toc. Llamar al final. */
    protected function contents(string $bg): string
    {
        $h = C::box(0, 0, 612, 792, "background:$bg") . C::text(36, 40, 400, 29, 'Contenido', 'color:#fff;font-weight:bold;letter-spacing:-.7pt');
        $step = min(66, 640 / max(1, count($this->toc)));
        foreach ($this->toc as $i => [$a, $b, $n]) {
            $y = 112 + $i * $step;
            $h .= C::box(36, $y, 540, 1, 'border-top:.8pt solid #fff') . C::text(36, $y + 15, 276, 19, "<a href=\"#p$n\" style=\"color:#fff\">$a</a>", 'color:#fff;font-weight:bold;letter-spacing:-.3pt')
                . C::text(316, $y + 20, 200, 9.4, $b, 'color:#fff') . C::text(516, $y + 15, 60, 19, (string) $n, 'color:#fff;font-weight:bold;text-align:right');
        }

        return $h . $this->foot(2, true);
    }

    /** Donde termina la lista del índice, para poner fotos debajo. */
    protected function contentsEnd(): float
    {
        return 112 + count($this->toc) * min(66, 640 / max(1, count($this->toc)));
    }

    protected function closing(string $title, string $txt, string $bg, ?string $logo, string $marks): string
    {
        return C::box(0, 0, 612, 560, "background:$bg") . C::text(36, 60, 520, 54, $title, 'color:#fff;font-weight:bold;letter-spacing:-2pt;line-height:.98') . C::text(36, 196, 380, 12.5, $txt, 'color:#fff;line-height:1.5')
            . C::text(36, 330, 540, 60, $this->phone(), 'color:#fff;font-weight:bold;letter-spacing:-2pt') . C::text(36, 400, 500, 12.5, "<a href=\"{$this->whatsapp()}\" style=\"color:#fff\">WhatsApp y teléfono</a>", 'color:#fff')
            . C::text(36, 470, 500, 11, e($this->email()) . '<br>' . $this->site(), 'color:#fff;line-height:1.6') . C::fit($this->houseLogo(), 36, 592, 220, 60, 'l') . ($logo ? C::fit($logo, 416, 596, 160, 54, 'r') : '')
            . C::text(36, 676, 540, 10.5, 'Los precios pueden cambiar sin previo aviso.', self::BOLD)
            . C::text(36, 696, 540, 7.8, 'Precios en pesos mexicanos, más IVA, vigentes en ' . $this->site() . ' el ' . now()->format('d/m/Y') . ". Las imágenes son ilustrativas. $marks", 'color:#666;line-height:1.5');
    }

    /** @param string[] $keys de SERVICES */
    protected function services(array $keys, float $y0, float $step = 92): string
    {
        $h = '';
        foreach ($keys as $i => $k) {
            [$a, $b, $u] = self::SERVICES[$k];
            [$x, $y] = [36 + ($i % 2) * 280, $y0 + intdiv($i, 2) * $step];
            $h .= C::box($x, $y, 260, 1, "border-top:1.6pt solid {$this->color}") . C::text($x, $y + 11, 250, 15, '<a href="' . e(url("/servicios/$u")) . "\">$a</a>", self::BOLD) . C::text($x, $y + 33, 245, 9.6, $b, 'color:#444;line-height:1.4');
        }

        return $h;
    }

    protected function callout(float $y, string $title, string $txt): string
    {
        return C::box(36, $y, 540, 150, "background:{$this->color}") . C::text(60, $y + 30, 270, 24, $title, 'color:#fff;font-weight:bold;letter-spacing:-.5pt') . C::text(60, $y + 92, 270, 10, $txt, 'color:#fff;line-height:1.45')
            . C::text(330, $y + 58, 222, 28, $this->phone(), 'color:#fff;font-weight:bold;text-align:right;letter-spacing:-.6pt');
    }

    protected function short(object $p, int $max = 110): string
    {
        // La vigencia de la garantía no va en los folletos.
        $d = trim(preg_replace(['/[^.,;]*garant[ií]a[^.,;]*[.,;]?/iu', '/\s+/u'], ['', ' '], $p->desc));

        $d = rtrim($d, ' ,;');

        return $d === '' || mb_strtolower(rtrim($d, '.')) === mb_strtolower($p->name) ? '' : ucfirst(Str::limit($d, $max));
    }

    /** Hojas de cinco productos con foto, uso, SKU y precio, apuntadas en el índice. $describe y $name reciben el producto. */
    protected function photoList(string $title, string $sub, string $note, array $ps, ?callable $describe = null, ?callable $name = null): void
    {
        if (!$ps) {
            return;
        }
        $first = $this->next();
        foreach (array_chunk($ps, 5) as $chunk) {
            $h = $this->banner($title, $sub);
            foreach ($chunk as $i => $p) {
                $y = 170 + $i * 116;
                $img = C::cover(C::path($p->photo), 130, 102, .62);
                $label = $name ? $name($p) : $p->name;
                $long = mb_strlen($label) > 26;
                $h .= ($img ? C::stretch($img, 36, $y, 130, 102) : $this->panel(36, $y, 130, 102, null))
                    . C::text(186, $y + 6, 220, $long ? 12.5 : 17, "<a href=\"{$this->link($p)}\">" . e(Str::limit($label, 80)) . '</a>', self::BOLD) . C::text(186, $y + ($long ? 40 : 32), 230, 9.6, e($describe ? $describe($p) : $this->short($p)), 'color:#444;line-height:1.45')
                    . C::text(186, $y + 82, 200, 8, e($p->sku), 'color:#666') . C::text(416, $y + 4, 160, 19, C::money($p->price), "color:{$this->color};font-weight:bold;text-align:right") . C::text(416, $y + 28, 160, 7.6, 'MXN, más IVA', 'color:#666;text-align:right');
            }
            $this->add($h . $this->foot($this->next()));
        }
        $this->toc[] = [$title, $note, $first];
    }
}
