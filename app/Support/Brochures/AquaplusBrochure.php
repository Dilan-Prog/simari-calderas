<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;
use Illuminate\Support\Str;

/**
 * Catálogo Aquaplus: tablas de modelos por tipo de equipo y válvula. La familia sale del nombre (LPF, TXF, CAF, SF, Twin,
 * UV); lo que no se reconozca va en «Más productos Aquaplus».
 */
class AquaplusBrochure extends ModelBrochure
{
    protected string $color = '#1E4F9D';

    /** Filtros y Twin: [título, encabezado, índice, foto, ¿quitar margen?, dato, texto del dato] */
    private const SECTIONS = [
        'LPF' => ['Lecho profundo LPF', 'Primera etapa de filtración: retiene los sólidos en suspensión del agua.', 'Sólidos de hasta 10 micras', 'images/folletos/aquaplus-equipos.jpg', true, '10 micras', 'Retiene sólidos en suspensión de hasta 10 micras.'],
        'TXF' => ['Zeolita TXF', 'Filtración más fina, para partículas no disueltas.', 'Sólidos de hasta 5 micras', 'images/folletos/aquaplus-txf.jpg', false, '5 micras', 'Retiene sólidos en suspensión de hasta 5 micras.'],
        'CAF' => ['Carbón activado CAF', 'Quita olor, color, sabor, cloro y materia orgánica del agua.', 'Olor, color, sabor y cloro', 'images/folletos/aquaplus-caf.jpg', false, 'Menos cloro', 'Retiene también olor, color, sabor y materia orgánica.'],
        'TW' => ['Suavizadores Twin', 'Dos columnas que se alternan para dar agua suave todo el día.', 'Servicio continuo', self::ART . 'tratamiento-de-agua/suavisadores/Suavizador 2 colum.png', true, '24 horas', 'Operación continua: una columna trabaja mientras la otra se regenera.'],
    ];

    /** [válvula, encabezado, foto] de las hojas de suavizadores de una columna */
    private const SOFTENERS = [
        'A' => ['Válvula Aquatrol', 'De una columna, con válvula automática Aquatrol.', self::ART . 'tratamiento-de-agua/suavisadores/Suavizador 1 colum.png'],
        'C' => ['Válvula Clack', 'De una columna, con válvula Clack de 1 a 3 pulgadas.', 'images/folletos/aquaplus-sf-clack.jpg'],
    ];

    /** Problema del agua => equipo: [problema, equipo, para qué, familias que lo resuelven] */
    private const PROBLEMS = [
        ['Trae tierra o sólidos', 'Filtro de lecho profundo LPF', 'Retiene sólidos en suspensión de hasta 10 micras.', ['LPF']],
        ['Trae partículas finas', 'Filtro de zeolita TXF', 'Retiene sólidos en suspensión de hasta 5 micras.', ['TXF']],
        ['Huele, sabe a cloro o tiene color', 'Filtro de carbón activado CAF', 'Retiene olor, color, sabor, cloro y materia orgánica.', ['CAF']],
        ['Deja sarro', 'Suavizador SF o Twin', 'Reduce la dureza del agua por intercambio iónico.', ['SF', 'TW']],
        ['Puede traer bacterias', 'Purificador UV', 'Desinfecta con luz ultravioleta, sin residuos químicos.', ['UV']],
    ];

    private const UV = [
        '~S/G 15\b~i' => 'Acero inoxidable, 15 litros por minuto.',
        '~S/G 60\b~i' => 'Acero inoxidable, para mayor caudal: 60 litros por minuto.',
        '~UV-M/V~i' => 'Modular vertical con cartuchos intercambiables.',
        '~UV-M/B~i' => 'Modular básico con cartuchos intercambiables.',
        '~UV-M$~i' => 'Modular con cartuchos intercambiables.',
    ];

    /** Renglones que caben en una columna con el relleno mínimo. */
    private const MAX_ROWS = 28;

    /** @var array<string, array<string, object[]>>|null familia => válvula (A Aquatrol, C Clack) => productos */
    private ?array $families = null;

    /** @var array<string, int> hoja donde empieza cada familia */
    private array $starts = [];

    public static function slug(): string
    {
        return 'aquaplus';
    }

    public function label(): string
    {
        return 'Aquaplus';
    }

    public function description(): string
    {
        return 'Filtros, suavizadores y purificadores para casa, comercio e industria.';
    }

    protected function sampleSheet(): int
    {
        return 4;
    }

    /** Productos de una familia (LPF, TXF, CAF, SF, TW, UV), del más barato al más caro, y su foto. */
    public function showcase(string $key): ?array
    {
        $items = array_merge(...array_values($this->families()[$key] ?? []));
        if (!$items) {
            return null;
        }
        usort($items, fn ($a, $b) => $a->price <=> $b->price);

        return ['items' => $items, 'photo' => match (true) {
            $key === 'UV' => $this->pick($items),
            $key === 'SF' => $this->pick([], self::SOFTENERS['A'][2]),
            default => C::photo(public_path(self::SECTIONS[$key][3]), 620, null, self::SECTIONS[$key][4], true),
        }];
    }

    /** «81243-71 FILTRO AQUAPLUS CAF 30 WS-2» → «CAF 30 WS-2» */
    private function clean(string $name): string
    {
        $n = preg_replace(
            ['/^\d{5}-\d\d /', '/\b(?:FILTRO|SUAVIZADOR|AQUAPLUS) /iu', '/"/', '/AQT ?-? ?(\d)/', '/ -\s?(\d)/', '/ -AQT/', '/\s+/', '/2 “ EEMT/', '/”EEMT/', '/ ”/'],
            ['', '', '”', 'AQT-$1', ' $1', ' AQT', ' ', '2” EEMT', '” EEMT', '”'],
            html_entity_decode($name, ENT_QUOTES)
        );

        return str_replace('SF-TWIN-', 'Twin ', preg_replace('/^(LPF|TXF|CAF|SF)[- ](?=\d)/', '$1 ', trim($n)));
    }

    private function families(): array
    {
        if ($this->families !== null) {
            return $this->families;
        }
        $f = [];
        foreach ($this->items as $item) {
            $p = clone $item;
            $p->label = $this->clean($p->name);
            $family = match (true) {
                (bool) preg_match('/TWIN/i', $p->label) => 'TW',
                (bool) preg_match('/\b(LPF|TXF|CAF|SF)\b/', $p->label, $m) => $m[1],
                (bool) preg_match('/UV/i', $p->label) => 'UV',
                default => 'OTHER',
            };
            $valve = str_contains($p->label, 'AQT') ? 'A' : 'C';
            // El mismo modelo dado de alta dos veces al mismo precio es un solo renglón con los dos SKU.
            $key = $p->label . '|' . $p->price;
            if (isset($f[$family][$valve][$key])) {
                $f[$family][$valve][$key]->sku .= ' y ' . preg_replace('/^ALMC-/', '', $p->sku);
            } else {
                $f[$family][$valve][$key] = $p;
            }
        }
        foreach ($f as &$valves) {
            foreach ($valves as &$ps) {
                $ps = array_values($ps);
                usort($ps, fn ($a, $b) => strnatcmp($a->label, $b->label) ?: $a->price <=> $b->price);
            }
        }

        return $this->families = $f;
    }

    /** Renglones de table() de una lista; los que no caben pasan a «Más versiones». */
    private function rows(array $ps, int $chars): array
    {
        return array_map(fn ($r) => $this->line($r[1], Str::limit($r[0], $chars)), $this->take(array_map(fn ($p) => [$p->label, $p], $ps), self::MAX_ROWS));
    }

    protected function draw(): void
    {
        $f = $this->families();
        $this->starts = [];
        $this->add($this->front($this->brandLogo(), $this->items->count() . ' productos en catálogo', C::fit(C::photo(public_path('images/folletos/aquaplus-equipos.jpg'), 1100), 90, 112, 432, 290), 'Agua limpia<br>en cada etapa', 'Filtros, suavizadores y purificadores para casa, comercio e industria.', $this->color));
        $this->add(''); // índice
        $this->add(''); // qué equipo necesitas: se llenan al final, con las hojas ya numeradas
        $this->toc[] = ['Qué equipo necesitas', 'Según el problema de tu agua', 3];
        foreach (['LPF', 'TXF', 'CAF'] as $k) {
            $this->section($k);
        }
        $this->softeners();
        $this->section('TW');
        if ($uv = array_merge(...array_values($f['UV'] ?? []))) {
            usort($uv, fn ($a, $b) => $a->price <=> $b->price);
            $this->starts['UV'] = $this->next();
            $this->photoList('Purificadores UV', 'Desinfección con luz ultravioleta, sin residuos químicos.', 'Desinfección sin químicos', $uv, function ($p) {
                foreach (self::UV as $re => $txt) {
                    if (preg_match($re, $p->label)) {
                        return $txt;
                    }
                }

                return $this->short($p);
            }, fn ($p) => $p->label);
        }
        $this->photoList('Más productos Aquaplus', 'Otros equipos disponibles en la tienda.', 'Otros equipos', array_merge(...array_values($f['OTHER'] ?? [])));
        $this->moreVersions();
        $this->service();
        $this->company();
        $this->add($this->closing('¿Cómo está<br>tu agua?', 'Dinos para qué la usas y cuántos litros necesitas. Te recomendamos el equipo y te mandamos la cotización.', $this->color, $this->brandLogo(), 'Aquaplus es marca de su respectivo dueño.'));
        $this->sheets[2] = $this->choose();
        $this->sheets[1] = $this->contents($this->color);
    }

    private function choose(): string
    {
        $h = $this->title1('¿Qué le pasa a tu agua?', 'Ubica el problema y ve a la página del equipo que lo resuelve.');
        $i = 0;
        foreach (self::PROBLEMS as [$problem, $equipment, $txt, $keys]) {
            $pages = array_intersect_key($this->starts, array_flip($keys));
            if (!$pages) {
                continue;
            }
            $n = min($pages);
            $y = 116 + $i++ * 72;
            $h .= C::box(36, $y, 540, 1, 'border-top:.8pt solid #bbb') . C::text(36, $y + 18, 200, 14, $problem, self::BOLD)
                . C::text(250, $y + 16, 280, 13, "<a href=\"#p$n\">$equipment</a>", "color:{$this->color};font-weight:bold") . C::text(250, $y + 35, 280, 9.2, $txt, 'color:#444')
                . C::text(536, $y + 16, 40, 16, (string) $n, "color:{$this->color};font-weight:bold;text-align:right");
        }
        $h .= C::box(36, 498, 540, 236, 'background:#F3F3F3') . C::text(58, 518, 300, 16, 'Cómo leer un modelo', self::BOLD);
        foreach ([['LPF, TXF, CAF', 'Tipo de filtro: lecho profundo, zeolita o carbón activado.'], ['SF y Twin', 'Suavizador de una columna o gemelo.'], ['AQT', 'Válvula de control Aquatrol.'], ['WS o pulgadas', 'Válvula Clack y su medida, por ejemplo 1.25”.']] as $j => [$a, $b]) {
            [$x, $y] = [58 + ($j % 2) * 252, 556 + intdiv($j, 2) * 84];
            $h .= C::text($x, $y, 230, 20, $a, "color:{$this->color};font-weight:bold;letter-spacing:-.4pt") . C::text($x, $y + 28, 220, 9.4, $b, 'color:#444;line-height:1.4');
        }

        return $h . $this->foot(3);
    }

    /** Hoja con una columna por válvula. */
    private function section(string $key): void
    {
        $valves = $this->families()[$key] ?? [];
        if (!$valves) {
            return;
        }
        [$title, $sub, $note, $photo, $trim, $fact, $factTxt] = self::SECTIONS[$key];
        $n = $this->starts[$key] = $this->next();
        $h = $this->banner($title, $sub, 150, null, 350) . C::box(402, 0, 210, 150, 'background:#fff') . C::fit(C::photo(public_path($photo), 700, null, $trim), 416, 8, 182, 134);
        $lists = [];
        foreach (['A' => 'Con válvula Aquatrol', 'C' => 'Con válvula Clack'] as $v => $name) {
            if (!empty($valves[$v])) {
                $lists[] = [$name, $this->rows($valves[$v], 24)];
            }
        }
        // El relleno sale de la lista más larga, para que ninguna se salga de la hoja.
        $pad = round(max(4, min(8.5, (530 / max(array_map(fn ($l) => count($l[1]), $lists)) - 10.6) / 2)), 2);
        foreach ($lists as $i => [$name, $rows]) {
            $x = 36 + $i * 280;
            $h .= C::text($x, 170, 260, 14, $name, self::BOLD) . $this->table($x, 194, 260, $rows, $pad, 8.8);
        }
        $y = 194 + count($lists[0][1]) * (11.2 + 2 * $pad) + 28;
        if ($y < 660) {
            $h .= C::box(36, $y, 260, 1, "border-top:1.6pt solid {$this->color}") . C::text(36, $y + 14, 260, 34, $fact, "color:{$this->color};font-weight:bold;letter-spacing:-1pt") . C::text(36, $y + 54, 250, 9.4, $factTxt, 'color:#444;line-height:1.45');
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = [$title, $note, $n];
    }

    private function softeners(): void
    {
        $valves = $this->families()['SF'] ?? [];
        if (!$valves) {
            return;
        }
        $this->starts['SF'] = $this->next();
        foreach (self::SOFTENERS as $v => [$name, $sub, $photo]) {
            if (empty($valves[$v])) {
                continue;
            }
            $rows = $this->rows($valves[$v], 30);
            $this->add($this->banner('Suavizadores SF', $sub) . $this->panel(36, 172, 200, 300, $this->pick([], $photo))
                . C::text(36, 492, 200, 16, $name, self::BOLD) . C::text(36, 516, 190, 9.4, 'Reduce la dureza del agua por intercambio iónico. Así evitas sarro en tuberías, calentadores y calderas.', 'color:#444;line-height:1.45')
                . $this->table(262, 170, 314, $rows, round(max(4.2, min(7.2, (565 / count($rows) - 11.1) / 2)), 2), 9.2) . $this->foot($this->next()));
        }
        $this->toc[] = ['Suavizadores SF', count($valves) > 1 ? 'Una columna, dos válvulas' : 'Una columna', $this->starts['SF']];
    }

    private function service(): void
    {
        $n = $this->next();
        $this->add($this->title1('Tratamiento de agua en tu planta', 'El agua dura y con sólidos daña calderas y calentadores. Te ayudamos a tratarla.')
            . C::stretch(C::cover(public_path('images/about/area-3.jpg'), 612, 230, .55), 0, 112, 612, 230)
            . $this->services(['agua', 'calderas', 'hidraulica', 'automatizacion'], 368, 88)
            . $this->callout(566, 'Cotiza<br>tu equipo', 'Dinos para qué usas el agua y cuántos litros necesitas.') . $this->foot($n));
        $this->toc[] = ['Servicio', 'Tratamiento de agua en tu planta', $n];
    }
}
