<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;
use Illuminate\Support\Str;

/**
 * Catálogos de controles y refacciones (muchos modelos, pocas fotos). Cada sección es una lista de grupos; los renglones
 * se acomodan solos y pasan a otra hoja cuando ya no caben, así que un producto nuevo siempre sale.
 */
abstract class ControlBrochure extends ModelBrochure
{
    private const TOP = 158;

    private const BOTTOM = 748;

    /** @var string[] fotos ya usadas, para que cada grupo lleve la suya si tiene */
    private array $used = [];

    /** Encabezado claro con filo del color de la marca. */
    protected function banner(string $title, string $sub, float $h = 134, ?string $bg = null, float $w = 540): string
    {
        return C::box(0, 0, 612, 134, 'background:#F3F3F3') . C::box(0, 0, 612, 7, "background:{$this->color}") . C::text(36, 38, $w, 29, $title, 'font-weight:bold;letter-spacing:-.7pt;line-height:1') . C::text(36, 80, 440, 10, $sub, 'color:#444;line-height:1.45');
    }

    /** Saca de $pool los productos cuyo nombre cumple $regex, en orden natural. */
    protected function pull(array &$pool, string $regex): array
    {
        $out = array_values(array_filter($pool, fn ($p) => preg_match($regex, $p->name)));
        $pool = array_values(array_filter($pool, fn ($p) => !preg_match($regex, $p->name)));
        usort($out, fn ($a, $b) => strnatcasecmp($this->code($a), $this->code($b)));

        return $out;
    }

    /** Clave del modelo tal como viene en el nombre. */
    abstract protected function code(object $p): string;

    /**
     * Sección con índice. $groups: [[título, texto, productos, nota(producto)], …]
     */
    protected function section(string $title, string $sub, string $note, array $groups): void
    {
        $groups = array_values(array_filter($groups, fn ($g) => $g[2]));
        if (!$groups) {
            return;
        }
        $first = $this->next();
        $blocks = array_map(fn ($g) => $this->block($g), $groups);
        // El renglón más holgado que no agregue hojas.
        $min = count($this->flow($blocks, 16));
        for ($step = 21; $step > 16 && count($this->flow($blocks, $step)) > $min; $step--);
        foreach ($this->flow($blocks, $step) as $sheet) {
            $this->add($this->banner($title, $sub) . $sheet . $this->foot($this->next()));
        }
        $this->toc[] = [$title, $note, $first];
    }

    /** @return array{title:string,text:string,img:?string,rows:array,cols:int} */
    private function block(array $g): array
    {
        [$title, $text, $ps, $note] = [$g[0], $g[1], $g[2], $g[3] ?? null];
        $rows = array_map(fn ($p) => [$this->code($p), $note ? (string) $note($p) : '', $p], $ps);
        $bare = !array_filter($rows, fn ($r) => $r[1] !== '' || mb_strlen($r[0]) > 23);

        $img = $this->pick(array_filter($ps, fn ($p) => !in_array($p->photo, $this->used, true))) ?? $this->pick($ps);
        array_push($this->used, ...array_filter(array_map(fn ($p) => $p->photo, $ps)));

        return ['title' => $title, 'text' => $text, 'img' => $img, 'rows' => $rows, 'cols' => $bare && count($rows) > 3 ? 2 : 1];
    }

    /** @return string[] el contenido de cada hoja */
    private function flow(array $blocks, float $step): array
    {
        $sheets = [];
        $h = '';
        $y = self::TOP;
        foreach ($blocks as $b) {
            $lines = array_chunk($b['rows'], $b['cols']);
            if ($b['cols'] === 2) {
                // Se lee hacia abajo, no en zigzag.
                $half = (int) ceil(count($b['rows']) / 2);
                $lines = array_map(fn ($i) => array_values(array_filter([$b['rows'][$i], $b['rows'][$i + $half] ?? null])), range(0, $half - 1));
            }
            $more = false;
            while ($lines) {
                $head = $more ? 30 : 44;
                $room = (int) floor((self::BOTTOM - $y - $head) / $step);
                $need = count($lines);
                if ($y > self::TOP && ($room < min(4, $need) || (!$more && self::BOTTOM - $y < 104))) {
                    $sheets[] = $h;
                    [$h, $y] = ['', self::TOP];
                    continue;
                }
                $part = array_splice($lines, 0, max(1, $room));
                $h .= C::box(36, $y, 540, 1, "border-top:1.4pt solid {$this->color}") . ($more ? '' : $this->panel(36, $y + 12, 112, 96, $b['img'], 8))
                    . C::text(168, $y + 11, 408, $more ? 10 : 15, $b['title'] . ($more ? ', continuación' : ''), self::BOLD . 'letter-spacing:-.2pt') . ($more ? '' : C::text(168, $y + 30, 408, 8.8, $b['text'], 'color:#555'));
                foreach ($part as $i => $line) {
                    $h .= $this->row($line, $y + $head + $i * $step, $step, $b['cols']);
                }
                $y += max($head + count($part) * $step, $more ? 0 : 112) + 18;
                $more = true;
            }
        }
        $sheets[] = $h;

        return $sheets;
    }

    private function row(array $line, float $y, float $step, int $cols): string
    {
        $h = '';
        $t = $y + ($step - 9.4) / 2;
        $w = $cols === 2 ? 195 : 408;
        foreach ($line as $i => [$code, $note, $p]) {
            $x = 168 + $i * 213;
            $right = $x + $w;
            $long = mb_strlen($code) > 27;
            $h .= C::box($x, $y, $w, 1, 'border-top:.5pt solid #d2d2d2') . C::text($x, $t, $long ? 270 : ($cols === 2 ? 104 : 140), $cols === 2 ? 7.8 : 8.4, "<a href=\"{$this->link($p)}\">" . e(Str::limit($code, 58)) . '</a>', self::BOLD . 'white-space:nowrap')
                . ($note !== '' && !$long ? C::text($x + 142, $t + .3, 150, 8, e($note), 'color:#555;white-space:nowrap') : '')
                . C::text($right - ($cols === 2 ? 91 : 112), $t + .8, 50, 7, e($p->sku), 'color:#777;white-space:nowrap') . C::text($right - 62, $t, 62, 8.4, C::money($p->price), "color:{$this->color};font-weight:bold;text-align:right;white-space:nowrap");
        }

        return $h;
    }

    /** Fichas con foto, ocho por hoja. $name y $text reciben el producto. */
    protected function cards(string $title, string $sub, string $note, array $ps, callable $name, callable $text, ?callable $photo = null): void
    {
        if (!$ps) {
            return;
        }
        $first = $this->next();
        foreach (array_chunk($ps, 8) as $chunk) {
            $h = $this->banner($title, $sub);
            foreach ($chunk as $i => $p) {
                [$x, $y] = [36 + ($i % 2) * 280, 158 + intdiv($i, 2) * 150];
                $h .= $this->panel($x, $y, 112, 132, $photo ? $photo($p) : $this->own($p), 9) . C::text($x + 124, $y + 2, 136, 14, "<a href=\"{$this->link($p)}\">" . e($name($p)) . '</a>', self::BOLD . 'letter-spacing:-.2pt')
                    . C::text($x + 124, $y + 37, 136, 8.6, e($text($p)), 'color:#444;line-height:1.4') . C::text($x + 124, $y + 101, 136, 16, C::money($p->price), "color:{$this->color};font-weight:bold") . C::text($x + 124, $y + 122, 136, 7.4, 'MXN, más IVA &nbsp; ' . e($p->sku), 'color:#666');
            }
            $this->add($h . $this->foot($this->next()));
        }
        $this->toc[] = [$title, $note, $first];
    }

    /** Hoja «qué necesitas»: [[pregunta, respuesta, texto, título de la sección], …]. Los números salen del índice, así que se llama al final. */
    protected function guide(string $title, string $sub, array $rows, int $n): string
    {
        $pages = array_column($this->toc, 2, 0);
        $rows = array_values(array_filter($rows, fn ($r) => isset($pages[$r[3]])));
        $h = $this->title1($title, $sub);
        $step = min(96, 620 / max(1, count($rows)));
        foreach ($rows as $i => [$q, $a, $txt, $sec]) {
            $y = 116 + $i * $step;
            $h .= C::box(36, $y, 540, 1, 'border-top:.8pt solid #ccc') . C::text(36, $y + 18, 200, 14, $q, self::BOLD) . C::text(250, $y + 18, 280, 14, "<a href=\"#p{$pages[$sec]}\">$a</a>", "color:{$this->color};font-weight:bold") . C::text(250, $y + 38, 280, 9.4, $txt, 'color:#444;line-height:1.4')
                . C::text(536, $y + 18, 40, 14, (string) $pages[$sec], "color:{$this->color};font-weight:bold;text-align:right");
        }

        return $h . $this->foot($n);
    }

    /** «10 a 150 psi», «1 a 20 in w.c.»… si la descripción lo dice. */
    protected function range(object $p): string
    {
        return preg_match('/(\d[\d.]*)\s+a\s+(\d[\d.]*)\s*(psi|in w\.c\.|mbar)/i', $p->desc, $m) ? "$m[1] a $m[2] " . strtolower($m[3]) : '';
    }

    protected function servicePage(string $title, string $sub, string $photo, array $keys, string $call, string $txt): void
    {
        $n = $this->next();
        $this->add($this->title1($title, $sub) . C::stretch(C::cover(public_path($photo), 612, 230, .45), 0, 112, 612, 230) . $this->services($keys, 368, 88) . $this->callout(566, $call, $txt) . $this->foot($n));
        $this->toc[] = ['Servicio', 'Mantenimiento e instalación', $n];
    }
}
