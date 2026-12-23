<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;

/** Catálogo MassterCal: rojo y grafito. Cada producto cae en su sección por el nombre; lo que no se reconozca sale en «Más productos». */
class MasstercalBrochure extends ModelBrochure
{
    private const DARK = '#23272B';

    private const SERIES = self::ART . 'Calentamiento/Masstercal-serie/';

    /** Foto del proyecto por familia, para cuando la tienda no tiene una que sirva: [archivo, recorte] */
    private const PROJECT = [
        'mini' => [self::SERIES . 'Mini  Masster Pro/Mini Masster Pro.png', null],
        'lc4' => [self::SERIES . 'Masstercal/MassterCal.png', null],
        'solar' => [self::SERIES . 'E-Solar/51457166-07ab-4d4a-ab22-a357665abf06.jpg', [.03, .16, .97, .97]],
    ];

    protected string $color = '#CD1316';

    /** @var array<string, object[]>|null */
    private ?array $families = null;

    public static function slug(): string
    {
        return 'masstercal';
    }

    public function label(): string
    {
        return 'MassterCal';
    }

    public function description(): string
    {
        return 'Calentadores para servicios generales, alberca e industria, bombas de calor y equipos solares.';
    }

    protected function sampleSheet(): int
    {
        return 3;
    }

    /** Productos y foto de una familia para el catálogo general: mini, lc2, afj, bcp50 o solar. */
    public function showcase(string $key): ?array
    {
        $ps = $this->get($key === 'bcp50' ? 'pump' : $key);
        if ($key === 'bcp50') {
            $ps = array_values(array_filter($ps, fn ($p) => $this->pumpModel($p) === '50'));
        }

        return $ps ? ['items' => $ps, 'photo' => $this->photo($key === 'bcp50' ? 'pump' : $key, $ps)] : null;
    }

    private function family(object $p): string
    {
        $n = $p->name;

        return match (true) {
            (bool) preg_match('/\bMMS-?\s?II\s+\d+/i', $n) => 'mini',
            (bool) preg_match('/\bLC\s?II\b.*SMART/i', $n) => 'smart',
            (bool) preg_match('/\bLC\s?II\b/i', $n) => 'lc2',
            (bool) preg_match('/\bLC\s?IV\b/i', $n) => 'lc4',
            (bool) preg_match('/\bAFJ\b/i', $n) => 'afj',
            (bool) preg_match('/\bBCP\b|bomba de calor/i', $n) => 'pump',
            (bool) preg_match('/\bE[- ]?Solar\b/i', $n) => 'solar',
            default => 'other',
        };
    }

    /** @return object[] de menor a mayor precio */
    private function get(string $key): array
    {
        if ($this->families === null) {
            $this->families = [];
            foreach ($this->items as $p) {
                $this->families[$this->family($p)][] = $p;
            }
            foreach ($this->families as &$ps) {
                usort($ps, fn ($a, $b) => $a->price <=> $b->price ?: strnatcasecmp($a->name, $b->name));
            }
            unset($ps);
        }

        return $this->families[$key] ?? [];
    }

    private function photo(string $key, array $ps, bool $gray = true): ?string
    {
        [$art, $crop] = self::PROJECT[$key] ?? [null, null];

        return $this->pick($ps, $art, $crop, $gray);
    }

    /** Potencia en BTU: la de la descripción o, si no la trae, la del modelo en miles. */
    private function btu(object $p): ?string
    {
        if (preg_match('~([\d,]{5,})\s*BTU~i', $p->name . ' ' . $p->desc, $m)) {
            return $m[1];
        }

        return preg_match('/\b(?:II|IV|BCP)[- ]?\s?(\d{2,4})\b/i', $p->name, $m) ? number_format($m[1] * 1000) : null;
    }

    private function pumpModel(object $p): ?string
    {
        return preg_match('/BCP(?:\s+Pro)?[- ]?\s?(\d+)/i', $p->name, $m) ? $m[1] : null;
    }

    /** Nombre corto del modelo, sin el tipo de equipo, el gas ni la altitud. */
    private function model(object $p): string
    {
        return trim(preg_replace(['/^Calentador(\s+Masstercal)?\s+/iu', '/\s+GAS\s+.*$/iu'], '', $p->name)) ?: $p->name;
    }

    /** Renglones de table() con el nombre corto; los que no quepan van a «Más versiones». */
    private function rows(array $ps, int $max): array
    {
        return array_map(fn ($r) => $this->line($r[1], $r[0]), $this->take(array_map(fn ($p) => [$this->model($p), $p], $ps), $max));
    }

    protected function draw(): void
    {
        $this->families = null;
        $this->add($this->cover());
        $this->add(''); // el índice se arma al final
        $this->mini();
        $this->lc2();
        $this->large();
        $this->poolAndSolar();
        $this->photoList('Más productos', 'Otros equipos MassterCal disponibles en la tienda.', 'Otros equipos', $this->get('other'));
        $this->moreVersions();
        $this->service();
        $this->company();
        $this->add($this->closing('¿Qué necesitas<br>calentar?', 'Dinos el uso, el tipo de gas y la ciudad. Te recomendamos el equipo y te mandamos la cotización.', self::DARK, $this->brandLogo(), 'MassterCal es marca de su respectivo dueño.'));
        $this->sheets[1] = $this->index();
    }

    private function cover(): string
    {
        $img = C::photo(public_path(self::PROJECT['lc4'][0]), 1100);

        return $this->front($this->brandLogo(), $this->items->count() . ' productos en catálogo', C::fit($img, 150, 112, 320, 290), 'Calor para<br>alberca, hotel<br>e industria', 'Calentadores de agua, bombas de calor y equipos solares MassterCal.', self::DARK);
    }

    private function index(): string
    {
        $h = $this->contents($this->color);
        $y = max(470, $this->contentsEnd() + 22);
        if ($y > 540) {
            return $h;
        }
        $imgs = array_values(array_filter(array_map(fn ($k) => $this->get($k) ? $this->photo($k, $this->get($k), false) : null, ['afj', 'mini', 'pump'])));
        if (!$imgs) {
            return $h;
        }
        $w = 525 / count($imgs);
        $h .= C::box(36, $y, 540, 720 - $y, 'background:#fff');
        foreach ($imgs as $i => $img) {
            $h .= C::fit($img, 43.5 + $i * $w + 12.5, $y + 20, $w - 25, 680 - $y);
        }

        return $h;
    }

    private function mini(): void
    {
        $caps = [];
        foreach ($this->get('mini') as $p) {
            preg_match('/\bMMS-?\s?II\s+(\d+)/i', $p->name, $m);
            $caps[(int) $m[1]][] = $p;
        }
        if (!$caps) {
            return;
        }
        ksort($caps);
        $first = $this->next();
        $keys = array_keys($caps);
        foreach (array_chunk($caps, 4, true) as $chunk) {
            $n = count($chunk);
            $h = $this->banner('MiniMasster Pro', 'Calentador de agua para servicios generales, en gas LP o natural. Se elige según la altura de tu ciudad sobre el nivel del mar.')
                . $this->panel(36, 172, 200, 180, $this->photo('mini', $this->get('mini')), 12)
                . C::text(260, 176, 316, 16, [1 => 'Una capacidad', 'Dos capacidades', 'Tres capacidades', 'Cuatro capacidades'][$n], self::BOLD);
            $i = 0;
            foreach ($chunk as $cap => $ps) {
                $h .= C::text(260 + $i * 80, 206, 80, 28, (string) $cap, "color:{$this->color};font-weight:bold;letter-spacing:-.8pt") . C::text(260 + $i * 80, 238, 78, 7.8, 'mil BTU/h', 'color:#555');
                $rows = [];
                foreach ($ps as $p) {
                    $gas = preg_match('/natural/i', $p->name);
                    $high = preg_match('/\+\s*800/', $p->name);
                    $low = preg_match('/-\s*800/', $p->name);
                    $rows[] = [($gas ? 2 : 0) + ($high ? 1 : 0), ($gas ? 'Gas natural' : 'Gas LP') . ($high ? ', más de 800 msnm' : ($low ? ', hasta 800 msnm' : '')), $p];
                }
                usort($rows, fn ($a, $b) => $a[0] <=> $b[0]);
                $rows = array_map(fn ($r) => $this->line($r[1], $r[0]), $this->take(array_map(fn ($r) => [$r[1], $r[2]], $rows), 6));
                [$x, $y] = [36 + ($i % 2) * 280, 374 + intdiv($i, 2) * 192];
                $h .= C::box($x, $y, 260, 1, "border-top:1.6pt solid {$this->color}") . C::text($x, $y + 10, 260, 17, "MMS-II $cap", self::BOLD) . C::text($x, $y + 32, 260, 8.6, number_format($cap * 1000) . ' BTU/h', 'color:#555') . $this->table($x, $y + 52, 260, $rows, 5.4, 8.4);
                $i++;
            }
            $h .= C::text(260, 268, 310, 9.4, '<b>¿Hasta 800 o más de 800 msnm?</b><br>Pide la versión que corresponde a tu ciudad. Aguascalientes, León y Ciudad de México están por arriba de 800 msnm.', 'color:#444;line-height:1.5');
            $this->add($h . $this->foot($this->next()));
        }
        $this->toc[] = ['MiniMasster Pro', number_format($keys[0] * 1000) . (count($keys) > 1 ? ' a ' . number_format(end($keys) * 1000) : '') . ' BTU/h', $first];
    }

    private function lc2(): void
    {
        $smart = $this->get('smart');
        $std = $this->get('lc2');
        if (!$smart && !$std) {
            return;
        }
        $n = $this->next();
        $h = $this->banner('LC II', 'Calentadores para servicios generales con doble seguridad.');
        $y = 176;
        if ($smart) {
            usort($smart, fn ($a, $b) => strnatcasecmp($a->name, $b->name));
            $rows = $this->rows($smart, 12);
            preg_match('/II\s+(\d+)/i', $smart[0]->name, $a);
            preg_match('/II\s+(\d+)/i', end($smart)->name, $b);
            $count = count($smart);
            $h .= $this->panel(36, 176, 250, 300, $this->photo('lc2', [...$smart, ...$std]), 20) . C::text(310, 178, 266, 18, 'LC II EI/IO Smart', self::BOLD . 'letter-spacing:-.4pt')
                . C::text(310, 202, 266, 9.4, $count === 1 ? 'Un modelo.' : (([2 => 'Dos', 'Tres', 'Cuatro', 'Cinco', 'Seis', 'Siete', 'Ocho', 'Nueve', 'Diez'][$count] ?? $count) . ' modelos' . (isset($a[1], $b[1]) ? ", del $a[1] al $b[1]." : '.')), 'color:#555')
                . $this->table(310, 226, 266, $rows, max(4, min(8.6, (250 / count($rows) - 11.6) / 2)), 9.6);
            $y = 500;
        }
        if ($std) {
            $p = $this->take(array_map(fn ($p) => [$p->name, $p], $std), 1)[0][1];
            $btu = $this->btu($p);
            $h .= C::box(36, $y, 540, 220, 'background:' . self::DARK) . C::text(60, $y + 24, 310, 20, "<a href=\"{$this->link($p)}\" style=\"color:#fff\">" . e($this->model($p)) . '</a>', 'color:#fff;font-weight:bold;letter-spacing:-.4pt')
                . C::text(60, $y + 54, 300, 10, 'Calentador de alta capacidad' . $this->use($p) . '.', 'color:#fff;line-height:1.45')
                . ($btu ? C::text(60, $y + 106, 220, 40, $btu, 'color:#fff;font-weight:bold;letter-spacing:-1.2pt') . C::text(60, $y + 152, 200, 9.4, 'BTU/h', 'color:#fff') : '')
                . C::text(380, $y + 24, 172, 24, C::money($p->price), 'color:#fff;font-weight:bold;text-align:right') . C::text(380, $y + 54, 172, 8.4, 'MXN, más IVA', 'color:#fff;text-align:right') . C::text(380, $y + 152, 172, 8.4, e($p->sku), 'color:#fff;text-align:right');
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['LC II', $smart ? 'Doble seguridad, versión Smart' : 'Doble seguridad', $n];
    }

    /** « a gas LP, para ciudades de 0 a 800 msnm», según lo que diga el nombre. */
    private function use(object $p): string
    {
        $gas = preg_match('/natural/i', $p->name) ? ' a gas natural' : (preg_match('/\bLP\b/i', $p->name) ? ' a gas LP' : '');

        return $gas . (preg_match('/(\d+)\s*-\s*(\d+)\s*MSNM/i', $p->name, $m) ? ", para ciudades de $m[1] a $m[2] msnm" : '');
    }

    private function large(): void
    {
        $iv = $this->get('lc4');
        $afj = $this->get('afj');
        if (!$iv && !$afj) {
            return;
        }
        $n = $this->next();
        $h = $iv ? $this->banner('LC IV', 'Los equipos de mayor capacidad de la línea, con combustión forzada.') : $this->banner('AFJ II', 'Calentadores de alta demanda para albercas.');
        $y = 176;
        if ($iv) {
            $rows = $this->rows($iv, 7);
            $h .= $this->panel(36, 176, 250, 230, $this->photo('lc4', $iv)) . C::text(310, 178, 266, 18, 'LC IV CF/IO', self::BOLD) . $this->table(310, 216, 266, $rows, max(6, min(14, (195 / count($rows) - 13) / 2)), 11);
            $y = 436;
        }
        if ($afj) {
            $p = $this->take(array_map(fn ($p) => [$p->name, $p], $afj), 1)[0][1];
            $btu = $this->btu($p);
            $h .= ($iv ? C::box(36, $y, 540, 1, "border-top:1.6pt solid {$this->color}") : '') . C::text(36, $y + 16, 262, 29, 'AFJ II, para alberca', self::BOLD . 'letter-spacing:-.7pt') . C::text(36, $y + 86, 240, 10, 'Calentador de alta demanda para albercas' . (($u = $this->use($p)) ? ',' . $u : '') . '.', 'color:#444;line-height:1.45')
                . ($btu ? C::text(36, $y + 144, 240, 36, $btu, "color:{$this->color};font-weight:bold;letter-spacing:-1pt") . C::text(36, $y + 186, 200, 9, 'BTU/h', 'color:#555') : '')
                . C::text(36, $y + 224, 240, 20, C::money($p->price), self::BOLD) . C::text(36, $y + 250, 262, 8.4, "MXN, más IVA. Modelo <a href=\"{$this->link($p)}\">" . e($this->model($p)) . '</a>, ' . e($p->sku), 'color:#666')
                . $this->panel(310, $y + 24, 266, 276, $this->photo('afj', $afj), 18);
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = [$iv && $afj ? 'LC IV y AFJ II' : ($iv ? 'LC IV' : 'AFJ II'), $iv ? 'Equipos de mayor capacidad' : 'Para alberca', $n];
    }

    private function poolAndSolar(): void
    {
        $pumps = $this->get('pump');
        $sun = $this->get('solar');
        if (!$pumps && !$sun) {
            return;
        }
        $n = $this->next();
        $h = '';
        if ($pumps) {
            $h .= $this->title1('Bombas de calor para alberca', 'Con tecnología Inverter' . (collect($pumps)->contains(fn ($p) => $this->pumpModel($p) === '110') ? '. La BCP 110 calienta y enfría.' : '.'));
            foreach ($this->take(array_map(fn ($p) => [$p->name, $p], $pumps), 2) as $i => [, $p]) {
                $x = 36 + $i * 280;
                $btu = $this->btu($p);
                $model = $this->pumpModel($p);
                $note = preg_match('/calienta y enfr/iu', $p->desc) ? 'Calienta y enfría' : (preg_match('/intercambiador de titanio/iu', $p->desc) ? 'Intercambiador de titanio' : '');
                $h .= $this->panel($x, 112, 260, 170, $this->own($p), 12) . C::text($x, 296, 150, $model ? 19 : 12, "<a href=\"{$this->link($p)}\">" . e($model ? "BCP $model" : $p->name) . '</a>', self::BOLD)
                    . C::text($x + 110, 296, 150, 19, C::money($p->price), self::BOLD . 'text-align:right') . C::text($x + 110, 320, 150, 7.6, 'MXN, más IVA', 'color:#666;text-align:right') . C::text($x, 320, 130, 7.6, e($p->sku), 'color:#666')
                    . ($btu ? C::text($x, 342, 110, 20, $btu, "color:{$this->color};font-weight:bold;letter-spacing:-.5pt") . C::text($x, 366, 110, 7.8, 'BTU', 'color:#555') : '') . C::text($x + 110, 346, 150, 10, $note, 'text-align:right;color:#444');
            }
        }
        if ($sun) {
            $rows = $this->rows($sun, 6);
            $k = count($sun);
            $h .= C::box(0, 412, 612, 380, 'background:' . self::DARK) . C::text(36, 440, 300, 29, 'E Solar', 'color:#fff;font-weight:bold;letter-spacing:-.7pt') . C::text(36, 480, 300, 10, 'Calentador solar de agua' . ($k > 1 ? ' en ' . ([2 => 'dos', 'tres', 'cuatro', 'cinco'][$k] ?? $k) . ' tamaños.' : '.'), 'color:#fff;line-height:1.45')
                . C::box(36, 520, 250, 214, 'background:#fff') . C::fit($this->photo('solar', $sun, false), 46, 530, 230, 194) . C::box(306, 520, 270, 214, 'background:#fff') . C::text(326, 538, 230, 15, 'Precios E Solar', self::BOLD) . $this->table(326, 572, 230, $rows, max(4, min(13, (156 / count($rows) - 13) / 2)), 11);
        }
        $this->add($h . $this->foot($n, (bool) $sun));
        $this->toc[] = $pumps && $sun ? ['Alberca y solar', 'Bombas de calor y E Solar', $n] : ($pumps ? ['Alberca', 'Bombas de calor', $n] : ['Solar', 'E Solar', $n]);
    }

    private function service(): void
    {
        $n = $this->next();
        $this->add($this->title1('Servicio para tu equipo', 'Equiterm Industries también da servicio a los equipos térmicos de tu empresa.') . C::stretch(C::cover(public_path('images/about/area-2.jpg'), 612, 230, .45), 0, 112, 612, 230)
            . $this->services(['calderas', 'quemadores', 'agua', 'hidraulica'], 368, 88) . $this->callout(566, 'Agenda tu<br>servicio', 'Dinos qué equipo tienes y en qué ciudad está.') . $this->foot($n));
        $this->toc[] = ['Servicio', 'Mantenimiento y reparación', $n];
    }
}
