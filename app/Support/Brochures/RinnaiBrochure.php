<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;

/**
 * Catálogo Rinnai: rojo y blanco. Cada producto cae en su sección por el nombre del modelo; lo que no se reconozca sale
 * en «Más productos Rinnai» (con foto) o en «Accesorios y refacciones», así que un alta nueva siempre aparece.
 */
class RinnaiBrochure extends Brochure
{
    protected string $color = '#D7001A';

    private const ART = 'images/masstercal-rinnai/productos-rinnai/Calentamiento/';

    /** Foto oficial de cada familia: se usa mientras la tienda no tenga una foto propia y limpia de ese modelo. [archivo, recorte] */
    private const OFFICIAL = [
        'REU-9' => ['Residencial/Comfort/Smart/SmartComfort_9-1024x683.jpg', [.03, .2, .42, .99]],
        'REU-13' => ['Residencial/Comfort/REU13/600x400_calentadores_REU13-1024x683.jpg', [.03, .13, .42, .99]],
        'REU-16 E32G' => ['Residencial/Comfort/REU16/600x400_calentadores_REU16-1024x683.jpg', [.03, .13, .42, .99]],
        'REU-24' => ['Residencial/Comfort/REU24/REU24.jpg', [.03, .13, .42, .99]],
        'REU-32' => ['Residencial/Comfort/REU32/RINNAI-1-1024x670.png', [.01, .13, .42, .99]],
        'REM' => ['Residencial/LUXURY/Producto/REREM-y-REPM-199.jpg', null],
        'REPM' => ['Residencial/LUXURY/Producto/REREM-y-REPM-199.jpg', null],
        'DUO' => ['Comercial/masster-duo/Masster_Duo-1024x683.jpg', [.08, .14, .36, .97]],
        'RACK' => ['Residencial/Calentador-de-agua-rinnai-residencial.webp', null],
        'EPI-15' => ['../calentamiento-electrico/Calentador-electrico-rinnai.webp', null],
        'SOLAR' => ['Masstercal-serie/E-Solar/51457166-07ab-4d4a-ab22-a357665abf06.jpg', [.03, .16, .97, .97]],
    ];

    private const ABOUT = [
        'REU-9' => 'Smart Comfort 9. Modulante, compatible con respaldo solar.',
        'REU-11' => 'Serie Comfort. Apto para ciudades altas, hasta 3,000 msnm.',
        'REU-13' => 'Serie Comfort con panel digital y respaldo solar.',
        'REU-16 E32G' => 'Serie Comfort con panel digital y respaldo solar.',
        'REU-16 E32FR' => 'Apto para ciudades altas, hasta 3,000 msnm.',
        'REU-24' => 'Serie Comfort para casas con tres baños o más.',
        'REU-32' => 'El de mayor caudal de la Serie Comfort. Hasta 85 °C.',
    ];

    /** Nombre corto y uso de los accesorios conocidos, por lo que trae el nombre en la tienda. */
    private const PARTS = [
        '/cascada 3 ?mts/i' => ['Cable para cascada, 3 m', 'Une dos equipos en cascada'],
        '/cascada 8 ?mts/i' => ['Cable para cascada, 8 m', 'Une dos equipos en cascada'],
        '/REU-MSB-C2/i' => ['Cable de conexión +2, REU-MSB-C2', 'Series SE y HE+'],
        '/REU-MSB-C1/i' => ['Cable de conexión REU-MSB-C1', 'Equipos de condensación, excepto V53 y R63'],
        '/REU-EZC-2/i' => ['EZConnect REU-EZC-2', 'Conecta dos equipos RL'],
        '/^Control multi/i' => ['Control multiunidades', 'Series SE y HE+'],
        '/804000074/' => ['Neutralizador residencial 804000074', 'Para calentadores de condensación'],
        '/103000067/' => ['Neutralizador comercial 103000067', 'Hasta 25 equipos CX'],
        '/^Neutralizador comercial para/i' => ['Neutralizador comercial', 'Para calentadores Rinnai'],
        '/MIVK-T-LW/i' => ['Válvula de aislamiento MIVK-T-LW', 'Kit para equipos RL'],
        '/REU-OVC/i' => ['Tapa de ventilación REU-OVC', 'Para salida de gases en exterior'],
    ];

    /** @var array<string, object[]> productos por familia */
    private array $families = [];
    /** @var object[] lo que no cupo en el recuadro de su familia; sale en «Más versiones» */
    private array $spill = [];

    public static function slug(): string
    {
        return 'rinnai';
    }

    public function description(): string
    {
        return 'Calentadores para casa, comercio e industria, con accesorios, instalación y mantenimiento.';
    }

    protected function sampleSheet(): int
    {
        return 4;
    }

    private function family(object $p): string
    {
        $n = $p->name;
        // El orden importa: un combo solar también menciona el calentador, y los cables llevan «REU-» en el nombre.
        foreach (self::PARTS as $re => $_) {
            if (preg_match($re, $n)) {
                return 'PART';
            }
        }

        return match (true) {
            (bool) preg_match('/E-?Solar/i', $n) => 'SOLAR',
            (bool) preg_match('/TYPE-RS0?(\d+)/i', $n) => 'RACK',
            (bool) preg_match('/TANQUE 119/i', $n) => 'DUO',
            (bool) preg_match('/\bREPM\b/i', $n) => 'REPM',
            (bool) preg_match('/\bREM\b/i', $n) => 'REM',
            (bool) preg_match('/\bCXP? ?199/i', $n) => 'CX',
            (bool) preg_match('/\bEPI-(\d+)/i', $n, $m) => 'EPI-' . $m[1],
            (bool) preg_match('/\bEPT-/i', $n) => 'EPT',
            (bool) preg_match('/\bRER-/i', $n) => 'RER',
            (bool) preg_match('/\bREU-? ?(\d+)(?:\s*-?\s*(E\d+(?:FR|G)))?/i', $n, $m) => 'REU-' . $m[1] . ($m[1] === '16' && !empty($m[2]) ? ' ' . strtoupper($m[2]) : ''),
            (bool) preg_match('/refacci|accesor|neutraliz/i', $p->category) => 'PART',
            default => 'OTHER',
        };
    }

    private function gas(object $p): ?string
    {
        return match (true) {
            (bool) preg_match('/natural|\bGN\b|\bGAS NA\b|199[ie]N\b|CXiN\b/i', $p->name) => 'Gas natural',
            (bool) preg_match('/\bLP\b|\bL\.P\b|LPG|i?LP\b|199[ie]P\b/i', $p->name) => 'Gas LP',
            default => null,
        };
    }

    private function place(object $p): string
    {
        return preg_match('/INTERIOR|199i/i', $p->name) ? 'Interior' : 'Exterior';
    }

    /** @param object[] $ps @return array{0:string,1:object}[] «Gas LP», «Gas natural» */
    private function byGas(array $ps): array
    {
        // El único REU-32 que no dice el gas en el nombre lo dice en la descripción.
        $rows = array_map(fn ($p) => [$this->gas($p) ?? (preg_match('/Gas LP/i', $p->desc) ? 'Gas LP' : (preg_match('/Gas Natural/i', $p->desc) ? 'Gas natural' : 'Modelo')), $p], $ps);
        usort($rows, fn ($a, $b) => strcmp($a[0], $b[0]) ?: strcmp($a[1]->sku, $b[1]->sku));

        return $rows;
    }

    /** @param object[] $ps «Interior, gas LP»… */
    private function byPlace(array $ps): array
    {
        $rows = array_map(fn ($p) => [$this->place($p) . ($this->gas($p) ? ', ' . lcfirst($this->gas($p)) : ''), $p], $ps);
        usort($rows, fn ($a, $b) => strcmp($a[0][0] === 'I' ? '0' . $a[0] : '1' . $a[0], $b[0][0] === 'I' ? '0' . $b[0] : '1' . $b[0]));

        return $rows;
    }

    /** Dato numérico que traen las descripciones; si varía entre presentaciones, el rango. */
    private function spec(array $ps, string $re, string $suffix = ''): ?string
    {
        $v = [];
        foreach ($ps as $p) {
            if (preg_match($re, $p->desc, $m)) {
                $v[] = (float) $m[1];
            }
        }
        $v = array_values(array_unique($v));
        sort($v);

        return $v ? (count($v) > 1 ? $v[0] . '–' . end($v) : $v[0]) . $suffix : null;
    }

    /** Foto de una familia: la de la tienda si es propia de ese modelo y está limpia; si no, la oficial; si no, la que haya. */
    private function photo(string $family, array $ps, bool $gray = true): ?string
    {
        $own = $shared = null;
        foreach ($ps as $p) {
            $path = C::path($p->photo);
            $img = $path ? C::photo($path, 620, null, true, $gray, true) : null;
            if (!$img) {
                continue;
            }
            $others = $this->items->contains(fn ($o) => $o->photo === $p->photo && $this->family($o) !== $family);
            $others ? $shared ??= $img : $own ??= $img;
        }
        if ($own) {
            return $own;
        }
        $o = self::OFFICIAL[$family] ?? null;

        return ($o ? C::photo(public_path(self::ART . $o[0]), 900, $o[1], true, $gray) : null) ?? $shared;
    }

    private function banner(string $file, array $crop): ?string
    {
        return C::photo(public_path(self::ART . $file), 1000, $crop, false);
    }

    /** @return object[] */
    private function get(string $key): array
    {
        return $this->families[$key] ?? [];
    }

    // ── Hojas ────────────────────────────────────────────────────────────────

    protected function draw(): void
    {
        $this->families = $this->spill = [];
        foreach ($this->items as $p) {
            $this->families[$this->family($p)][] = $p;
        }
        foreach ($this->families as &$ps) {
            usort($ps, fn ($a, $b) => $a->price <=> $b->price ?: strnatcmp($a->name, $b->name));
        }
        unset($ps);

        $this->add($this->cover());
        $this->add(''); // el índice se llena al final, cuando ya se sabe en qué hoja quedó cada cosa
        $this->choose();
        $this->comfort();
        $this->luxury();
        $this->commercial();
        $this->racks();
        $this->electric();
        $this->solarAndKitchen();
        $this->others();
        $this->moreVersions();
        $this->parts();
        $this->service();
        $this->industrial();
        $this->add($this->back());
        $this->sheets[1] = $this->index();
    }

    private function cover(): string
    {
        $hero = null;
        foreach ($this->get('CX') as $p) {
            $hero ??= C::cutout(C::path($p->photo));
        }
        $hero ??= $this->photo('REM', $this->get('REM'), false);

        return C::box(0, 262, 612, 530, "background:{$this->color}") . C::fit($this->brandLogo(), 36, 40, 160, 90, 'l', 't')
            . C::text(336, 46, 240, 26, 'Catálogo ' . $this->year(), 'font-weight:bold;text-align:right;letter-spacing:-.7pt')
            . C::text(380, 80, 196, 9.4, $this->items->count() . ' productos en catálogo', 'text-align:right;color:#555')
            . C::fit($hero, 296, 176, 280, 330, 'r', 't')
            . C::text(36, 470, 300, 50, 'Agua<br>caliente<br>al instante', 'color:#fff;font-weight:bold;letter-spacing:-2pt;line-height:.94')
            . C::text(36, 640, 270, 11, 'Calentadores para casa, comercio e industria. Accesorios, instalación y mantenimiento.', 'color:#fff;line-height:1.4')
            . C::box(0, 712, 612, 80, 'background:#fff') . C::fit($this->houseLogo(), 36, 730, 170, 44, 'l')
            . C::text(306, 738, 270, 9, '<b>' . $this->phone() . '</b> &nbsp; WhatsApp', 'text-align:right')
            . C::text(306, 752, 270, 9, $this->site(), 'text-align:right;color:#555');
    }

    private function index(): string
    {
        $h = C::box(0, 0, 612, 792, "background:{$this->color}") . C::text(36, 40, 400, 29, 'Contenido', 'color:#fff;font-weight:bold;letter-spacing:-.7pt');
        $step = min(62, 640 / max(1, count($this->toc)));
        foreach ($this->toc as $i => [$a, $b, $n]) {
            $y = 112 + $i * $step;
            $h .= C::box(36, $y, 540, 1, 'border-top:.8pt solid #fff')
                . C::text(36, $y + 14, 280, 19, "<a href=\"#p$n\" style=\"color:#fff\">$a</a>", 'color:#fff;font-weight:bold;letter-spacing:-.3pt')
                . C::text(300, $y + 19, 220, 9.4, $b, 'color:#fff') . C::text(516, $y + 14, 60, 19, (string) $n, 'color:#fff;font-weight:bold;text-align:right');
        }

        return $h . C::text(36, 768, 300, 7.2, '<b>2</b> &nbsp; Equiterm Industries · ' . $this->phone(), 'color:#fff');
    }

    /** @return array<string, object[]> familias REU, de menor a mayor caudal */
    private function reu(): array
    {
        $r = array_filter($this->families, fn ($k) => str_starts_with($k, 'REU-'), ARRAY_FILTER_USE_KEY);
        uksort($r, fn ($a, $b) => ((int) substr($a, 4) <=> (int) substr($b, 4)) ?: $r[$a][0]->price <=> $r[$b][0]->price);

        return $r;
    }

    private function choose(): void
    {
        $n = $this->next();
        $h = C::text(36, 40, 470, 29, '¿Qué calentador necesitas?', 'font-weight:bold;letter-spacing:-.7pt')
            . C::text(36, 82, 440, 10, 'Cuenta las regaderas y llaves de agua caliente que se abren al mismo tiempo. Esa suma, en litros por minuto, es la capacidad que debe tener tu equipo.', 'color:#444;line-height:1.45');
        $bars = [];
        foreach ($this->reu() as $k => $ps) {
            $l = (float) $this->spec($ps, '~([\d.]+) L/min~');
            $model = explode(' ', $k)[0];
            if (!$l || isset($bars[$model])) {
                continue;
            }
            $sv = $this->spec($ps, '/hasta (\d+) servicios/');
            $bt = $this->spec($ps, '/(\d+)\+ baños/');
            $bars[$model] = [$l, $sv ? "Hasta $sv servicios" : ($bt ? ($bt === '3' ? 'Tres baños o más' : "$bt baños o más") : ($model === 'REU-9' ? 'Hasta 2 servicios' : (preg_match('/apto a ([\d,]+ msnm)/', $ps[0]->desc, $m) ? 'Apto a ' . $m[1] : '')))];
        }
        $bars = array_slice($bars, 0, 8, true);
        $max = max(array_column($bars, 0) ?: [1]);
        $step = count($bars) > 6 ? 27 : 36;
        $y = 140;
        foreach ($bars as $model => [$l, $sv]) {
            $h .= C::text(36, $y + 6, 80, 13, $model, 'font-weight:bold') . C::box(120, $y, round(310 * $l / $max, 1), $step - 10, "background:{$this->color}")
                . C::text(128, $y + ($step - 22) / 2, 100, 11, "$l L/min", 'color:#fff;font-weight:bold') . C::text(446, $y + 8, 130, 9, $sv, 'color:#444');
            $y += $step;
        }
        $y = 370;
        $h .= C::text(36, $y, 300, 16, 'Antes de comprar, revisa esto', 'font-weight:bold');
        foreach ([['Tipo de gas', 'LP (tanque o cilindro) o natural (red). El equipo se pide para el gas que ya tienes.'], ['Lugar de instalación', 'Los modelos Luxury tienen versión para interior y para exterior. Para los demás, pregúntanos antes de instalar en exterior.'], ['Altitud de tu ciudad', 'La capacidad se mide a nivel del mar. A mayor altitud, el equipo entrega menos litros.'], ['Tipo de regadera', 'Una regadera de cascada gasta entre 10 y 15 L/min; una normal, de 6 a 9.']] as $i => [$a, $b]) {
            [$x, $yy] = [36 + ($i % 2) * 280, $y + 30 + intdiv($i, 2) * 74];
            $h .= C::box($x, $yy, 260, 1, "border-top:1.4pt solid {$this->color}") . C::text($x, $yy + 8, 250, 10.5, $a, 'font-weight:bold') . C::text($x, $yy + 23, 245, 8.8, $b, 'color:#444;line-height:1.4');
        }
        $y += 190;
        $h .= C::box(36, $y, 540, 122, 'background:#F3F3F3') . C::text(52, $y + 14, 230, 13, 'Cómo leer un modelo Luxury', 'font-weight:bold') . C::text(52, $y + 34, 190, 8.8, 'Las dos letras al final dicen dónde se instala y con qué gas trabaja. El REPM incluye bomba de recirculación.', 'color:#444;line-height:1.4');
        foreach ([['iP', 'Interior', 'Gas LP'], ['iN', 'Interior', 'Gas natural'], ['eP', 'Exterior', 'Gas LP'], ['eN', 'Exterior', 'Gas natural']] as $i => [$a, $b, $d]) {
            $h .= C::text(270 + $i * 74, $y + 26, 70, 30, $a, "color:{$this->color};font-weight:bold") . C::text(270 + $i * 74, $y + 66, 72, 8.6, "$b<br>$d", 'color:#444;line-height:1.35');
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Cómo elegir', 'Litros por minuto, gas e instalación', $n];
    }

    /** Renglón grande: foto, modelo, tres datos, precio y presentaciones. $specs: [etiqueta => valor] */
    private function row(float $y, string $name, string $sub, array $ps, ?string $img, array $rows, float $h, ?array $specs = null): string
    {
        $specs = array_slice(array_filter($specs ?? [
            'L/min' => $this->spec($ps, '~([\d.]+) L/min~'), 'servicios' => $this->spec($ps, '/hasta (\d+) servicios/'),
            'baños' => $this->spec($ps, '/(\d+)\+ baños/', '+'), 'eficiencia' => $this->spec($ps, '/([\d.]+) ?% ?(?:de )?eficiencia/', '%'),
        ]), 0, 3, true);
        $o = C::box(36, $y, 150, $h - 14, 'background:#F3F3F3') . ($img ? C::fit($img, 46, $y + 8, 130, $h - 30) : C::fit(C::photo(C::path($this->brand->logo_url), 600, null, true, true), 66, $y + 8, 90, $h - 30))
            . C::text(204, $y + 4, 186, mb_strlen($name) > 17 ? 13 : 20, e($name), 'font-weight:bold;letter-spacing:-.4pt')
            . C::text(204, $y + (mb_strlen($name) > 30 ? 38 : 29), 176, 8.6, e($sub), 'color:#555;line-height:1.35');
        $x = 204;
        foreach ($specs as $l => $v) {
            $v = (string) $v;
            $o .= C::text($x, $y + $h - 62, 80, mb_strlen($v) > 5 ? 15 : 21, $v, "color:{$this->color};font-weight:bold;letter-spacing:-.6pt") . C::text($x, $y + $h - 36, 70, 7.4, $l, 'color:#555');
            $x += mb_strlen($v) > 5 ? 74 : 56;
        }

        return $o . $this->price(396, $y + 4, 180, 20, $ps, 'text-align:right') . $this->variants(396, $y + 50, 180, $this->take($rows, 5));
    }

    private function comfort(): void
    {
        $all = $this->reu();
        if (!$all) {
            return;
        }
        $first = $this->next();
        $l = array_filter(array_map(fn ($ps) => (float) $this->spec($ps, '~([\d.]+) L/min~'), $all));
        $h = $this->head('Serie Comfort', 'Calentadores de paso para casa' . ($l ? ', de ' . min($l) . ' a ' . max($l) . ' litros por minuto' : '') . '. Encienden solos al abrir la llave y ajustan la flama a lo que pides.', $this->banner('Residencial/Comfort/CALENTAMIENTO-rdxmcaszvjb28pxjbavynhl5rh63oqjupzfsohmnuo.jpg', [.38, 0, .913, 1]));
        [$i, $room] = [0, 3];
        foreach ($all as $k => $ps) {
            if ($i === $room) {
                $this->add($h . $this->foot($this->next()));
                [$h, $i, $room] = ['', 0, 4];
            }
            $h .= $this->row($room === 3 ? 200 + $i * 186 : 36 + $i * 181, $k, self::ABOUT[$k] ?? $this->short($ps[0]), $ps, $this->photo($k, $ps), $this->byGas($ps), $room === 3 ? 180 : 176);
            $i++;
        }
        $this->add($h . $this->foot($this->next()));
        $k = array_keys($all);
        $this->toc[] = ['Serie Comfort', explode(' ', $k[0])[0] . (count($k) > 1 ? ' a ' . explode(' ', end($k))[0] : '') . ', para casa', $first];
    }

    private function luxury(): void
    {
        $sets = array_filter([['REM', 'Rinnai REM 199', 'Calentador de 199,000 BTU/h en varias versiones, según el lugar y el gas.'], ['REPM', 'Rinnai REPM 199', 'El mismo equipo con bomba de recirculación: el agua caliente llega antes a la llave.']], fn ($s) => $this->get($s[0]));
        if (!$sets) {
            return;
        }
        $n = $this->next();
        $h = $this->head('Serie Luxury', 'Alta capacidad para residencias grandes y pequeños comercios, con válvulas de aislamiento incluidas.', $this->banner('Residencial/LUXURY/LUXURY_REM-rdxmcnyqj7t2r9ef6gkqme9m2vd8oi03fskled35fk.jpg', [.43, 0, .95, 1]));
        foreach (array_values($sets) as $i => [$k, $name, $txt]) {
            $ps = $this->get($k);
            $y = 204 + $i * 272;
            $h .= C::box(36, $y, 214, 252, 'background:#F3F3F3') . C::fit($this->photo($k, $ps), 52, $y + 14, 182, 224)
                . C::text(270, $y + 4, 200, 24, $name, 'font-weight:bold;letter-spacing:-.6pt') . C::text(270, $y + 34, 290, 9.4, $txt, 'color:#555;line-height:1.4');
            $x = 270;
            foreach (array_filter(['L/min' => $this->spec($ps, '~([\d.]+) L/min~'), 'eficiencia' => $this->spec($ps, '/([\d.]+) ?% ?(?:de )?eficiencia/', '%'), 'mil BTU/h' => $this->spec($ps, '~([\d]+),000 BTU/h~')]) as $l => $v) {
                $h .= C::text($x, $y + 72, 70, 23, $v, "color:{$this->color};font-weight:bold;letter-spacing:-.6pt") . C::text($x, $y + 100, 70, 7.6, $l, 'color:#555');
                $x += 70;
            }
            $h .= $this->price(446, $y + 78, 130, 17, $ps, 'text-align:right') . $this->variants(270, $y + 126, 306, $this->take($this->byPlace($ps), 6));
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Serie Luxury', 'REM y REPM 199, interior y exterior', $n];
    }

    private function commercial(): void
    {
        $cx = $this->get('CX');
        $duo = $this->get('DUO');
        if (!$cx && !$duo) {
            return;
        }
        $n = $this->next();
        $h = $this->head('Comercio<br>e industria', 'Para hoteles, restaurantes, hospitales y centros deportivos. Se conectan en cascada para sumar capacidad.', $this->banner('Residencial/Sensei/SENSEI_CX-rdxmdi1klwy92s6qatksu6od378zitbi7xg4r7ujwg.jpg', [.46, 0, .98, 1]));
        $main = collect($cx)->first(fn ($p) => !str_contains($p->name, 'CXP')) ?? ($cx[0] ?? null);
        if ($main) {
            $h .= $this->row(200, 'SENSEI CX199i', 'Calentador comercial de condensación. Certificado AHRI y ENERGY STAR.', [$main], $this->photo('CX', [$main]), [['Modelo CX199i', $main]], 180, ['L/min máx.' => '42', 'mil BTU/h' => '199', 'en cascada' => '24']);
        }
        $y = 386;
        foreach ($this->take(array_map(fn ($p) => [$p->name, $p], array_values(array_filter($cx, fn ($p) => $p !== $main))), 1) as [$label, $p]) {
            $h .= C::box(36, $y, 540, 56, 'border:.8pt solid #ccc') . C::text(52, $y + 12, 330, 14, str_contains($p->name, 'CXP') ? "<a href=\"{$this->link($p)}\">Rinnai CXP 199</a>" : e($p->name), 'font-weight:bold') . C::text(52, $y + 31, 330, 8.8, 'Calentador instantáneo modulante turbo asistido.', 'color:#555')
                . C::text(396, $y + 12, 164, 16, C::money($p->price), 'font-weight:bold;text-align:right') . C::text(396, $y + 33, 164, 7.6, e($p->sku) . ', más IVA', 'color:#666;text-align:right');
        }
        if ($duo) {
            $h .= C::box(36, 460, 190, 284, 'background:#F3F3F3') . C::fit($this->photo('DUO', $duo), 50, 474, 162, 256) . C::text(246, 462, 330, 22, 'Masster Duo', 'font-weight:bold;letter-spacing:-.5pt')
                . C::text(246, 490, 320, 9.4, 'Sistema híbrido: calentador instantáneo más tanque de 119 galones. Mantiene el suministro de agua caliente en las horas pico.', 'color:#555;line-height:1.4');
            $y = 540;
            foreach (collect($duo)->groupBy(fn ($p) => preg_match('/398/', $p->name) ? '398,000 BTU/h' : '199,000 BTU/h') as $bt => $ps) {
                $h .= C::text(246, $y, 180, 13, $bt, "color:{$this->color};font-weight:bold") . C::text(396, $y - 2, 180, 16, C::money($ps->min('price')), 'font-weight:bold;text-align:right') . $this->variants(246, $y + 20, 330, $this->take($this->byGas($ps->all()), 3));
                $y += 94;
            }
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Comercio e industria', 'SENSEI CX y Masster Duo', $n];
    }

    private function racks(): void
    {
        $g = collect($this->get('RACK'))->groupBy(fn ($p) => preg_match('/RS0?(\d+)/i', $p->name, $m) ? (int) $m[1] : 0)->sortKeys();
        if ($g->isEmpty()) {
            return;
        }
        $first = $this->next();
        $range = $g->count() > 1 ? $g->keys()->first() . ' a ' . $g->keys()->last() : (string) $g->keys()->first();
        foreach ($g->chunk(4) as $chunk) {
            $n = $this->next();
            $h = C::text(36, 40, 300, 29, 'Masster System', 'font-weight:bold;letter-spacing:-.7pt') . C::text(36, 82, 200, 10, 'Varios calentadores Rinnai montados en un solo rack, listos para conectarse. Si la demanda crece, se agregan equipos.', 'color:#444;line-height:1.45')
                . C::text(36, 166, 200, 52, $range, "color:{$this->color};font-weight:bold;letter-spacing:-2pt") . C::text(36, 222, 200, 10, 'calentadores por rack', 'color:#444')
                . C::fit($this->photo('RACK', $this->get('RACK'), false), 246, 40, 330, 232) . C::box(0, 290, 612, 502, "background:{$this->color}");
            $i = 0;
            foreach ($chunk as $k => $ps) {
                [$x, $y] = [36 + ($i % 2) * 278, 322 + intdiv($i, 2) * 208];
                $h .= C::box($x, $y, 262, 192, 'background:#fff') . C::text($x + 16, $y + 14, 110, 24, sprintf('RS%02d', $k), 'font-weight:bold;letter-spacing:-.6pt')
                    . C::text($x + 16, $y + 42, 130, 8.8, "$k equipos, montaje en " . (preg_match('/MURO/i', $ps[0]->name) ? 'muro' : 'piso'), 'color:#555')
                    . $this->price($x + 126, $y + 18, 120, 17, $ps->all(), 'text-align:right') . $this->variants($x + 16, $y + 72, 230, $this->take($this->byPlace($ps->all()), 5));
                $i++;
            }
            $this->add($h . $this->foot($n, true));
        }
        $this->toc[] = ['Masster System', 'Racks de ' . $range . ' calentadores', $first];
    }

    private function electric(): void
    {
        $epi = $ept = [];
        foreach ($this->families as $k => $ps) {
            str_starts_with($k, 'EPI-') ? array_push($epi, ...$ps) : ($k === 'EPT' ? $ept = $ps : null);
        }
        if (!$epi && !$ept) {
            return;
        }
        usort($epi, fn ($a, $b) => $a->price <=> $b->price);
        usort($ept, fn ($a, $b) => strnatcmp($a->name, $b->name));
        $first = $this->next();
        $pages = max((int) ceil(count($epi) / 3), (int) ceil(count($ept) / 5));
        for ($pg = 0; $pg < $pages; $pg++) {
            $h = $this->head('Calentadores<br>eléctricos', 'MassterCal EPower: agua caliente donde no hay gas. Instantáneos o con depósito.', null, 150);
            $a = array_slice($epi, $pg * 3, 3);
            $h .= $a ? C::text(36, 172, 300, 17, 'Instantáneos', 'font-weight:bold') : '';
            foreach ($a as $i => $p) {
                $x = 36 + $i * 184;
                preg_match('~([\d.]+) L/min, ([\d.]+) kW(?: a (\d+) V)?~', $p->desc, $m);
                $h .= C::box($x, 198, 172, 150, 'background:#F3F3F3') . C::fit($this->photo($this->family($p), [$p]) ?? $this->photo('EPI-15', []), $x + 20, 208, 132, 130)
                    . C::text($x, 358, 172, 13, "<a href=\"{$this->link($p)}\">" . e(preg_replace('/^.*?(EPI.*)$/', '$1', $p->name)) . '</a>', 'font-weight:bold') . C::text($x, 376, 172, 8.8, $m ? "$m[1] L/min, $m[2] kW" . (isset($m[3]) ? " a $m[3] V" : '') : '', 'color:#555')
                    . C::text($x, 394, 100, 15, C::money($p->price), "font-weight:bold;color:{$this->color}") . C::text($x + 100, 398, 72, 7.4, e($p->sku), 'color:#666;text-align:right');
            }
            if ($b = array_slice($ept, $pg * 5, 5)) {
                $h .= C::text(36, 440, 300, 17, 'Con depósito', 'font-weight:bold') . C::box(36, 466, 172, 278, 'background:#F3F3F3') . C::fit($this->photo('EPT', $ept), 50, 480, 144, 250);
                $rows = [];
                foreach ($b as $p) {
                    preg_match('/: (\d+) L, ([\d.]+) kW a (\d+)/', $p->desc, $m);
                    $rows[] = ["<a href=\"{$this->link($p)}\">" . e(preg_replace('/^.*?(EPT.*)$/', '$1', $p->name)) . '</a><br><span style="font-weight:normal;color:#666;font-size:7.4pt">' . e($p->sku) . '</span>', $m ? "$m[1] litros" : '', $m ? "$m[2] kW a $m[3] V" : '', C::money($p->price)];
                }
                $h .= $this->grid(228, 470, 348, ['Modelo', 'Capacidad', 'Potencia', 'Precio'], $rows, count($b) > 4 ? 10 : 15, 9)
                    . C::text(228, 738, 348, 8.4, 'Con termostato automático y tanque porcelanizado.', 'color:#555');
            }
            $this->add($h . $this->foot($this->next()));
        }
        $this->toc[] = ['Calentadores eléctricos', 'MassterCal EPower', $first];
    }

    /** Tabla con encabezado; la primera columna en negritas y la última (precio) en el color de la marca. */
    private function grid(float $x, float $y, float $w, array $cols, array $rows, float $pad, float $size): string
    {
        $last = count($cols) - 1;
        $h = "<table style=\"width:{$w}pt;border-collapse:collapse;font-size:{$size}pt\"><tr>";
        foreach ($cols as $i => $c) {
            $h .= '<td style="padding:0 0 6pt;color:#666;font-size:7.6pt;' . ($i === $last ? 'text-align:right' : '') . "\">$c</td>";
        }
        $h .= '</tr>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($r as $i => $v) {
                $h .= "<td style=\"padding:{$pad}pt " . ($i === $last ? 0 : 6) . "pt {$pad}pt 0;border-top:.6pt solid #ccc;" . ($i === 0 ? 'font-weight:bold' : ($i === $last ? "text-align:right;font-weight:bold;font-size:11pt;color:{$this->color}" : 'color:#555')) . "\">$v</td>";
            }
            $h .= '</tr>';
        }

        return C::box($x, $y, $w, 0, '', $h . '</table>');
    }

    private function solarAndKitchen(): void
    {
        $sun = $this->get('SOLAR');
        $rice = $this->get('RER');
        if (!$sun && !$rice) {
            return;
        }
        $n = $this->next();
        $h = '';
        if ($sun) {
            $reu9 = $this->get('REU-9');
            $h .= C::text(36, 40, 400, 29, 'Solar con respaldo', 'font-weight:bold;letter-spacing:-.7pt') . C::text(36, 80, 420, 10, 'El sol calienta el agua y el Smart Comfort 9 entra solo cuando hace falta.', 'color:#444;line-height:1.45')
                . C::box(36, 118, 540, 200, 'background:#F3F3F3') . C::fit($this->photo('SOLAR', $sun), 56, 130, 290, 176) . C::text(352, 190, 30, 34, '+', "color:{$this->color};font-weight:bold;text-align:center") . C::fit($this->photo('REU-9', $reu9), 398, 134, 150, 168)
                . C::text(36, 335, 350, 17, count($sun) > 2 ? 'Combos E-Solar y Smart Comfort 9' : 'Combo E-Solar 150 y Smart Comfort 9', 'font-weight:bold;letter-spacing:-.4pt') . $this->price(396, 334, 180, 20, $sun, 'text-align:right')
                . $this->variants(36, 382, 540, $this->take(count($sun) > 2 ? array_map(fn ($p) => [$p->name, $p], $sun) : $this->byGas($sun), 4));
        }
        if ($rice) {
            $h .= C::box(0, 462, 612, 330, "background:{$this->color}") . C::text(36, 492, 280, 29, 'Cocina profesional', 'color:#fff;font-weight:bold;letter-spacing:-.7pt') . C::text(36, 532, 250, 10, 'Arrocera industrial Rinnai RER-55AS a gas, para restaurantes, comedores y banquetes.', 'color:#fff;line-height:1.45')
                . $this->price(36, 600, 250, 34, $rice, 'color:#fff', '#fff') . C::box(316, 496, 260, 196, 'background:#fff') . C::text(334, 514, 220, 17, 'RER-55AS (42-7838)', 'font-weight:bold')
                . $this->variants(334, 548, 224, $this->take($this->byGas($rice), 3)) . C::text(334, 640, 224, 8.4, 'Pregunta por el tiempo de entrega antes de comprar.', 'color:#555;line-height:1.4');
        }
        $this->add($h . $this->foot($n, (bool) $rice));
        $this->toc[] = $sun && $rice ? ['Solar y cocina', 'Combos E-Solar y arrocera industrial', $n] : ($sun ? ['Solar con respaldo', 'Combos E-Solar', $n] : ['Cocina profesional', 'Arrocera industrial', $n]);
    }

    /** Lo que se dé de alta y todavía no tenga sección: con su foto, descripción y precio. */
    private function others(): void
    {
        $ps = $this->get('OTHER');
        if (!$ps) {
            return;
        }
        $first = $this->next();
        foreach (array_chunk($ps, 3) as $chunk) {
            $h = $this->head('Más productos Rinnai', 'Otros equipos disponibles en la tienda.', null, 150);
            foreach ($chunk as $i => $p) {
                $h .= $this->row(180 + $i * 190, $p->name, $this->short($p), [$p], $this->photo('OTHER', [$p]), [[$this->gas($p) ?? 'Ver en la tienda', $p]], 180);
            }
            $this->add($h . $this->foot($this->next()));
        }
        $this->toc[] = ['Más productos Rinnai', 'Otros equipos', $first];
    }

    /** Los primeros $n renglones; el resto se apunta para la hoja «Más versiones», para que ningún producto se pierda. */
    private function take(array $rows, int $n): array
    {
        array_push($this->spill, ...array_map(fn ($r) => $r[1], array_slice($rows, $n)));

        return array_slice($rows, 0, $n);
    }

    private function moreVersions(): void
    {
        if (!$this->spill) {
            return;
        }
        $first = $this->next();
        foreach (array_chunk($this->spill, 14) as $chunk) {
            $rows = array_map(fn ($p) => ["<a href=\"{$this->link($p)}\">" . e(\Illuminate\Support\Str::limit($p->name, 80)) . '</a>', '<span style="font-size:8pt">' . e($p->sku) . '</span>', C::money($p->price)], $chunk);
            $this->add($this->head('Más versiones', 'Otras presentaciones de los equipos de este catálogo.', null, 150) . $this->grid(36, 176, 540, ['Modelo', 'SKU', 'Precio'], $rows, 11, 9.4) . $this->foot($this->next()));
        }
        $this->toc[] = ['Más versiones', 'Otras presentaciones', $first];
    }

    private function short(object $p): string
    {
        $d = preg_replace('/^[^:]{0,70}:\s*/u', '', $p->desc);

        return $d === '' || mb_strtolower($d) === mb_strtolower($p->name) ? '' : ucfirst(\Illuminate\Support\Str::limit($d, 90));
    }

    private function parts(): void
    {
        // Dos SKU con el mismo nombre y precio son la misma pieza: un solo renglón.
        $ps = collect($this->get('PART'))->groupBy(fn ($p) => mb_strtolower($p->name) . '|' . $p->price)->map(function ($same) {
            $p = clone $same->first();
            $p->sku = $same->pluck('sku')->implode(', ');

            return $p;
        })->values();
        if ($ps->isEmpty()) {
            return;
        }
        $first = $this->next();
        foreach ($ps->chunk(13) as $chunk) {
            $rows = [];
            foreach ($chunk as $p) {
                [$name, $use] = [$p->name, ''];
                foreach (self::PARTS as $re => $v) {
                    if (preg_match($re, $p->name)) {
                        [$name, $use] = $v;
                        break;
                    }
                }
                $rows[] = ["<a href=\"{$this->link($p)}\">" . e(\Illuminate\Support\Str::limit($name, 60)) . '</a>', e($use), '<span style="font-size:8pt">' . e($p->sku) . '</span>', C::money($p->price)];
            }
            $this->add($this->head('Accesorios<br>y refacciones', 'Todo para conectar, ventilar y proteger tus calentadores Rinnai.', null, 150)
                . $this->grid(36, 176, 540, ['Accesorio', 'Para qué sirve', 'SKU', 'Precio'], $rows, 12, 9.4) . $this->foot($this->next()));
        }
        $this->toc[] = ['Accesorios y refacciones', 'Cables, neutralizadores y válvulas', $first];
    }

    private function service(): void
    {
        $n = $this->next();
        $h = C::box(0, 0, 612, 792, "background:{$this->color}") . C::text(36, 40, 520, 44, 'Tu Rinnai pide servicio<br>cada 6 meses', 'color:#fff;font-weight:bold;letter-spacing:-1.6pt;line-height:1')
            . C::text(36, 146, 400, 11, 'Todo calentador Rinnai lleva un contador interno que mide el tiempo desde el último servicio. En Equiterm Industries somos centro de servicio autorizado para el mantenimiento preventivo.', 'color:#fff;line-height:1.5') . C::box(36, 240, 540, 502, 'background:#fff');
        foreach ([['Mantenimiento preventivo', 'Revisión de funcionamiento y ajuste de parámetros, cada 6 meses.'], ['Diagnóstico', 'Revisión y ajuste de piezas para encontrar la falla.'], ['Reparación', 'Sensor de flujo, ventilador, intercambiador de calor, quemador o válvula de gas.'], ['Instalación', 'Colocación, montaje y puesta en marcha. También corte y cambio de conexiones.'], ['Conversión de gas', 'De LP a natural, con las adecuaciones que pide el equipo.'], ['Capacitación', 'Para el personal que opera los equipos en tu empresa.']] as $i => [$a, $b]) {
            [$x, $y] = [58 + ($i % 2) * 254, 264 + intdiv($i, 2) * 92];
            $h .= C::box($x, $y, 236, 1, "border-top:1.6pt solid {$this->color}") . C::text($x, $y + 10, 230, 13, $a, 'font-weight:bold') . C::text($x, $y + 29, 226, 9.2, $b, 'color:#444;line-height:1.4');
        }
        $h .= C::box(58, 560, 496, 150, 'background:#F3F3F3') . C::text(80, 584, 200, 24, 'Agenda tu<br>servicio', 'font-weight:bold;letter-spacing:-.6pt;line-height:1.05') . C::text(80, 646, 200, 9.6, 'Dinos el modelo de tu equipo y en qué ciudad estás.', 'color:#444;line-height:1.4')
            . C::text(290, 592, 250, 30, $this->phone(), "color:{$this->color};font-weight:bold;letter-spacing:-1pt") . C::text(290, 634, 250, 9.6, "<a href=\"{$this->whatsapp()}\" style=\"color:#444\">WhatsApp y teléfono</a><br>" . e($this->email()), 'color:#444;line-height:1.5')
            . C::text(36, 768, 300, 7.2, "<b>$n</b> &nbsp; Equiterm Industries · " . $this->phone(), 'color:#fff');
        $this->add($h);
        $this->toc[] = ['Servicio Rinnai', 'Mantenimiento, instalación y reparación', $n];
    }

    private function industrial(): void
    {
        $n = $this->next();
        $h = C::text(36, 40, 520, 29, 'También en tu planta', 'font-weight:bold;letter-spacing:-.7pt') . C::text(36, 80, 440, 10, 'Además de Rinnai, damos servicio a los equipos térmicos de tu empresa.', 'color:#444')
            . C::stretch(C::photo(public_path('images/about/area-2.jpg'), 1100, [0, .08, 1, .7], false), 0, 116, 612, 266);
        foreach ([['Calderas industriales', 'Mantenimiento, reparación y desincrustación.', 'calderas-industriales'], ['Tratamiento de agua', 'Para calderas y procesos industriales.', 'calderas-industriales/tratamiento-de-agua-para-calderas-industriales'], ['Calibración de quemadores', 'Ajuste de quemadores y equipos térmicos.', 'servicio-de-calibracion-de-quemadores-y-equipos-termicos-industriales'], ['Chillers', 'Mantenimiento de equipos de enfriamiento.', 'servicios-para-chillers-industrial'], ['Automatización', 'Control de sistemas industriales.', 'servicios-de-automatizacion-de-sistemas-industriales'], ['Ingeniería hidráulica', 'Diseño y adecuación de redes.', 'servicio-de-ingenieria-hidraulica-industrial']] as $i => [$a, $b, $u]) {
            [$x, $y] = [36 + ($i % 2) * 280, 408 + intdiv($i, 2) * 106];
            $h .= C::box($x, $y, 260, 1, "border-top:1.6pt solid {$this->color}") . C::text($x, $y + 11, 250, 15, '<a href="' . e(url("/servicios/$u")) . "\">$a</a>", 'font-weight:bold') . C::text($x, $y + 33, 245, 9.6, $b, 'color:#444;line-height:1.4');
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Servicios industriales', 'Calderas, chillers y automatización', $n];
    }

    private function back(): string
    {
        return C::box(0, 0, 612, 560, "background:{$this->color}") . C::text(36, 60, 520, 54, '¿Cuál es el<br>tuyo?', 'color:#fff;font-weight:bold;letter-spacing:-2pt;line-height:.98')
            . C::text(36, 196, 360, 12.5, 'Dinos cuántos baños tienes, qué gas usas y en qué ciudad estás. Te recomendamos el modelo y te mandamos la cotización.', 'color:#fff;line-height:1.5')
            . C::text(36, 330, 540, 60, $this->phone(), 'color:#fff;font-weight:bold;letter-spacing:-2pt') . C::text(36, 400, 500, 12.5, "<a href=\"{$this->whatsapp()}\" style=\"color:#fff\">WhatsApp y teléfono</a>", 'color:#fff')
            . C::text(36, 470, 500, 11, e($this->email()) . '<br>' . $this->site(), 'color:#fff;line-height:1.6') . C::fit($this->houseLogo(), 36, 592, 220, 60, 'l') . C::fit($this->brandLogo(), 436, 588, 140, 74, 'r')
            . C::text(36, 680, 540, 10.5, 'Los precios pueden cambiar sin previo aviso.', 'font-weight:bold')
            . C::text(36, 696, 540, 7.8, 'Precios en pesos mexicanos, más IVA, vigentes en ' . $this->site() . ' el ' . now()->format('d/m/Y') . '. Equipos sobre pedido. Las capacidades en litros por minuto son a nivel del mar. Las imágenes son ilustrativas. Rinnai y MassterCal son marcas de sus respectivos dueños.', 'color:#666;line-height:1.5');
    }
}
