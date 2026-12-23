<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;
use Illuminate\Support\Str;

/**
 * Catálogo general: una selección de cada marca. Los modelos destacados son fijos, pero su precio, foto y logo salen
 * de la tienda; si uno se da de baja, su lugar desaparece o lo toma otro producto de la misma marca.
 */
class GeneralBrochure extends ModelBrochure
{
    protected string $color = '#D9500B';

    private const NAVY = '#1B2536';

    /** Destacados de controles: [patrón en el nombre, nombre corto, uso] */
    private const HONEYWELL = [['/RM7890A1015/i', 'RM7890A1015', 'Control de flama'], ['/L404F1102/i', 'L404F1102', 'Pressuretrol'], ['/M7284A1004/i', 'M7284A1004', 'Modutrol'], ['/C7027A1098/i', 'C7027A1098', 'Detector de flama UV']];

    private const MCDONNELL = [['/^157S\b/i', '157S', 'Control de nivel'], ['/Nivel 64\b/i', '64', 'Control de bajo nivel'], ['/^FS8-W/i', 'FS8-W', 'Interruptor de flujo'], ['~FS1/U~i', 'FS1/U', 'Switch de flujo, 1/2” NPT']];

    private const MASS = ['/^SF-28\b/i', '/^SF-60\b/i', '/^SF-90\b/i', '/^LPF-12\b/i', '/^SF-450\b/i'];

    private RinnaiBrochure $rinnai;
    private MasstercalBrochure $masstercal;
    private AquaplusBrochure $aquaplus;
    /** @var array<string, \App\Models\Brand|null> */
    private array $brands = [];
    /** @var array<string, bool> SKU que ya salieron, para la cuenta de la tarjeta */
    private array $shown = [];

    public static function slug(): string
    {
        return 'general';
    }

    public function __construct()
    {
        $this->rinnai = new RinnaiBrochure();
        $this->masstercal = new MasstercalBrochure();
        $this->aquaplus = new AquaplusBrochure();
        $this->items = $this->rinnai->items->concat($this->masstercal->items)->concat($this->aquaplus->items);
        foreach (['honeywell' => 'honeywell', 'mcdonnell' => 'mcdonnell-&-miller', 'mass' => 'industrias-mass'] as $k => $name) {
            $this->brands[$k] = static::brandNamed($name) ?? static::brandNamed(Str::slug(str_replace('-', ' ', $name)));
            $ps = $this->brands[$k] ? static::publicItems($this->brands[$k]) : collect();
            $ps->each(fn ($p) => $p->group = $k);
            $this->items = $this->items->concat($ps);
        }
        $this->items = $this->items->values();
    }

    public function available(): bool
    {
        return $this->items->isNotEmpty();
    }

    public function label(): string
    {
        return 'Equiterm Industries';
    }

    public function title(): string
    {
        return 'Catálogo general ' . $this->year();
    }

    public function description(): string
    {
        return 'Una selección de todas las marcas: calentadores, tratamiento de agua, controles y servicio industrial.';
    }

    /** Los logos de las marcas también salen en este folleto. */
    public function signature(): string
    {
        return substr(md5(parent::signature() . json_encode(array_map(fn ($b) => $b?->logo_url, [$this->rinnai->brand, $this->masstercal->brand, $this->aquaplus->brand, ...array_values($this->brands)]))), 0, 16);
    }

    protected function sampleSheet(): int
    {
        return 3;
    }

    protected function count(): int
    {
        return count($this->shown);
    }

    protected function logoUrl(): ?string
    {
        return asset('images/logo/Negro-color/Recurso 5equiterm-logo-negro-color-3x.png');
    }

    private function logoOf(?\App\Models\Brand $b): ?string
    {
        return C::photo(C::path($b?->logo_url), 600);
    }

    /** @return object[] */
    private function group(string $k): array
    {
        return $this->items->filter(fn ($p) => ($p->group ?? null) === $k)->values()->all();
    }

    // ── Hojas ────────────────────────────────────────────────────────────────

    protected function draw(): void
    {
        $this->shown = [];
        $this->add($this->front(null, 'Catálogo general', C::stretch(C::cover(public_path('images/about/area-2.jpg'), 612, 288, .35), 0, 120, 612, 288), 'Agua, calor<br>y servicio', 'Calentadores, tratamiento de agua, controles y mantenimiento industrial.', self::NAVY)
            . C::box(36, 626, 60, 3, "background:{$this->color}"));
        $this->add('');
        $this->home();
        $this->business();
        $this->massterCal();
        $this->water();
        $this->controls();
        $this->industrial();
        $this->rinnaiService();
        $this->company();
        $this->add($this->closing('Cuéntanos<br>qué necesitas', 'Mándanos el modelo, una foto del equipo o el problema que tienes. Te respondemos con una cotización.', self::NAVY, null, 'Rinnai, MassterCal, Aquaplus, Honeywell, McDonnell &amp; Miller e Industrias Mass son marcas de sus respectivos dueños.')
            . C::box(36, 182, 60, 3, "background:{$this->color}"));

        $logos = array_values(array_filter(array_map(fn ($b) => $this->logoOf($b), [$this->rinnai->brand, $this->masstercal->brand, $this->aquaplus->brand, $this->brands['honeywell']])));
        $h = $this->contents(self::NAVY);
        if ($logos && $this->contentsEnd() <= 590) {
            $h .= C::box(36, 600, 540, 112, 'background:#fff');
            $w = 508 / count($logos);
            foreach ($logos as $i => $l) {
                $h .= C::fit($l, 52 + $i * $w + 8, 612, $w - 16, 88);
            }
        }
        $this->sheets[1] = $h;
    }

    private function bar(string $title, string $sub, ?string $logo): string
    {
        return $this->banner($title, $sub, 130, self::NAVY, $logo ? 370 : 500) . ($logo ? C::box(422, 28, 154, 74, 'background:#fff') . C::fit($logo, 434, 34, 130, 62) : '');
    }

    /** Tarjeta: foto, nombre, uso y precio (con «Desde» si la familia tiene varios). */
    private function tile(float $x, float $y, float $w, float $h, string $name, string $use, array $items, ?string $photo): string
    {
        $prices = array_map(fn ($p) => $p->price, $items);
        $p = $items[array_search(min($prices), $prices, true)];
        $this->shown[$p->sku] = true;

        return $this->panel($x, $y, $w, $h, $photo, 11) . C::text($x, $y + $h + 8, $w, 12.5, "<a href=\"{$this->link($p)}\">" . e($name) . '</a>', self::BOLD) . C::text($x, $y + $h + 25, $w, 8.4, e($use), 'color:#555;line-height:1.35')
            . C::text($x, $y + $h + 50, $w, 13, (count(array_unique($prices)) > 1 ? '<span style="font-size:8pt;color:#555;font-weight:normal">Desde </span>' : '') . C::money(min($prices)), "color:{$this->color};font-weight:bold");
    }

    /** Hoja de hasta seis tarjetas. $slots: [[showcase, nombre, uso], …]; las que no existan se recorren. */
    private function six(string $title, string $sub, ?string $logo, array $slots, string $note): void
    {
        $slots = array_values(array_filter($slots, fn ($s) => $s[0]));
        if (!$slots) {
            return;
        }
        $n = $this->next();
        $h = $this->bar($title, $sub, $logo);
        foreach (array_slice($slots, 0, 6) as $i => [$s, $name, $use]) {
            $h .= $this->tile(36 + ($i % 3) * 184, 154 + intdiv($i, 3) * 300, 172, 200, $name, $use, $s['items'], $s['photo']);
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = [$title, $note, $n];
    }

    private function home(): void
    {
        $r = fn ($k) => $this->rinnai->showcase($k);
        $this->six('Rinnai en casa', 'Calentadores de paso de 10 a 32 litros por minuto, en gas LP o natural.', $this->logoOf($this->rinnai->brand), [
            [$r('REU-9'), 'REU-9', '10 L/min'], [$r('REU-13'), 'REU-13', '13 L/min, hasta 3 servicios'], [$r('REU-16 E32G'), 'REU-16 E32G', '16 L/min, hasta 4 servicios'],
            [$r('REU-24'), 'REU-24', '24 L/min, tres baños o más'], [$r('REU-32'), 'REU-32', '32 L/min, hasta 8 servicios'], [$r('REM'), 'REM 199, serie Luxury', '24 L/min, interior o exterior'],
        ], 'Calentadores de paso');
    }

    private function business(): void
    {
        [$cx, $duo, $rack] = [$this->rinnai->showcase('CX'), $this->rinnai->showcase('DUO'), $this->rinnai->showcase('RACK')];
        if (!$cx && !$duo && !$rack) {
            return;
        }
        $n = $this->next();
        $h = $this->bar('Rinnai en tu negocio', 'Para hoteles, restaurantes y hospitales. Los equipos se suman en cascada.', $this->logoOf($this->rinnai->brand));
        $x = 36;
        foreach (array_filter([[$cx, 'SENSEI CX199i', 'Condensación, 199,000 BTU/h, hasta 24 unidades en cascada.'], [$duo, 'Masster Duo', 'Calentador más tanque, 199,000 o 398,000 BTU/h.']], fn ($s) => $s[0]) as [$s, $name, $use]) {
            $h .= $this->tile($x, 154, 264, 200, $name, $use, $s['items'], $s['photo']);
            $x += 276;
        }
        if ($rack) {
            $h .= $this->tile(36, $x > 36 ? 452 : 154, 540, 210, 'Masster System, varios calentadores en un rack', 'Para interior o exterior, en gas LP o natural.', $rack['items'], $rack['photo']);
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Rinnai en tu negocio', 'Condensación y racks', $n];
    }

    private function massterCal(): void
    {
        $m = fn ($k) => $this->masstercal->showcase($k);
        $epi = array_values(array_filter(array_map(fn ($k) => $this->rinnai->showcase($k), ['EPI-10', 'EPI-12', 'EPI-15'])));
        $this->six('MassterCal', 'Calentadores para servicios generales, alberca y energía solar.', $this->logoOf($this->masstercal->brand), [
            [$m('mini'), 'MiniMasster Pro', '100,000 a 400,000 BTU/h'], [$m('lc2'), 'LC II 650-CR', '650,000 BTU/h, gas LP'], [$m('afj'), 'AFJ II 650-CR', 'Para alberca, 650,000 BTU/h'],
            [$m('bcp50'), 'Bomba de calor BCP 50', '50,000 BTU, para alberca'], [$m('solar'), 'E Solar', 'Tamaños 150, 200 y 300'],
            [$epi ? ['items' => array_merge(...array_column($epi, 'items')), 'photo' => $epi[0]['photo']] : null, 'EPower EPI', 'Eléctrico instantáneo, 220 V'],
        ], 'Alberca, servicios y solar');
    }

    private function water(): void
    {
        $rows = [];
        foreach ([['LPF', 'Lecho profundo LPF', 'Sólidos de hasta 10 micras'], ['TXF', 'Zeolita TXF', 'Sólidos de hasta 5 micras'], ['CAF', 'Carbón activado CAF', 'Olor, color, sabor y cloro'], ['SF', 'Suavizadores SF', 'Reducen la dureza del agua'], ['TW', 'Suavizadores Twin', 'Servicio continuo'], ['UV', 'Purificadores UV', 'Desinfección sin químicos']] as [$k, $a, $b]) {
            if ($s = $this->aquaplus->showcase($k)) {
                $rows[] = [$a, $b, $s['items'][0]];
            }
        }
        $mass = $this->featured($this->group('mass'), array_map(fn ($re) => [$re, null, ''], self::MASS), 5);
        if (!$rows && !$mass) {
            return;
        }
        $n = $this->next();
        $h = $this->bar($rows ? 'Aquaplus' : 'Tratamiento de agua', 'Filtros, suavizadores y purificadores para tratar el agua por etapas.', $rows ? $this->logoOf($this->aquaplus->brand) : null)
            . $this->panel(36, 154, 250, 330, C::photo(public_path('images/folletos/aquaplus-equipos.jpg'), 620, null, true, true), 10);
        foreach ($rows as $i => [$a, $b, $p]) {
            $y = 154 + $i * 56;
            $this->shown[$p->sku] = true;
            $h .= C::box(310, $y, 266, 1, 'border-top:.8pt solid #bbb') . C::text(310, $y + 12, 170, 13, $a, self::BOLD) . C::text(310, $y + 30, 170, 8.8, $b, 'color:#555') . C::text(466, $y + 12, 110, 7.6, 'Desde', 'color:#555;text-align:right')
                . C::text(466, $y + 24, 110, 14, C::money($p->price), "color:{$this->color};font-weight:bold;text-align:right");
        }
        if ($mass) {
            $h .= C::box(36, 516, 540, 216, 'background:' . self::NAVY) . C::text(60, 540, 262, 17, 'También de Industrias Mass', 'color:#fff;font-weight:bold;letter-spacing:-.4pt') . C::text(60, 570, 250, 10, 'Suavizadores y filtros con válvulas Aquatrol y Clack.', 'color:#fff;line-height:1.45')
                . C::box(330, 532, 230, 184, 'background:#fff') . $this->table(346, 546, 198, array_map(fn ($s) => $this->line($s[0], preg_replace('/^SF-/', 'SF ', Str::limit($s[0]->name, 26))), $mass), 9.4, 9.6);
            foreach ($mass as [$p]) {
                $this->shown[$p->sku] = true;
            }
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = [$rows ? 'Aquaplus' : 'Tratamiento de agua', 'Filtros y suavizadores', $n];
    }

    /** Los destacados que existan y, si faltan, otros de la marca con foto. @return array{0:object,1:?string,2:string}[] */
    private function featured(array $ps, array $wanted, int $n): array
    {
        $out = [];
        foreach ($wanted as [$re, $name, $use]) {
            foreach ($ps as $p) {
                if (!isset($out[$p->sku]) && preg_match($re, $p->name)) {
                    $out[$p->sku] = [$p, $name, $use];
                    break;
                }
            }
        }
        foreach ($ps as $p) {
            if (count($out) >= $n) {
                break;
            }
            if (!isset($out[$p->sku]) && $this->own($p)) {
                $out[$p->sku] = [$p, null, $p->category];
            }
        }

        return array_slice(array_values($out), 0, $n);
    }

    private function controls(): void
    {
        $sets = array_values(array_filter([
            ['honeywell', $this->featured($this->group('honeywell'), self::HONEYWELL, 4), 'Honeywell'],
            ['mcdonnell', $this->featured($this->group('mcdonnell'), self::MCDONNELL, 4), 'McDonnell &amp; Miller'],
        ], fn ($s) => $s[1]));
        if (!$sets) {
            return;
        }
        $n = $this->next();
        $h = $this->banner('Controles para caldera y quemador', 'Control de flama, presión, temperatura y nivel de agua.', 130, self::NAVY, 540);
        foreach ($sets as $j => [$k, $cards, $brand]) {
            $y = 142 + $j * 280;
            $logo = $this->logoOf($this->brands[$k]);
            $h .= $logo ? C::fit($logo, 36, $y, 130, 44, 'l') : C::text(36, $y + 22, 400, 17, $brand, self::BOLD . 'letter-spacing:-.3pt');
            foreach ($cards as $i => [$p, $name, $use]) {
                $h .= $this->tile(36 + $i * 138, $y + 54, 126, 140, $name ?? Str::limit(trim(preg_replace('/\b(honeywell|mcdonn?ell ?& ?miller)\b/i', '', $p->name)), 34), $use, [$p], $this->own($p));
            }
        }
        $this->add($h . C::text(36, 722, 540, 9, '¿Buscas otro modelo? Mándanos el número de parte por WhatsApp.', 'color:#444') . $this->foot($n));
        $this->toc[] = ['Controles', implode(' y ', array_column($sets, 2)), $n];
    }

    private function industrial(): void
    {
        $n = $this->next();
        $this->add($this->title1('Servicios industriales', 'Mantenimiento, reparación e ingeniería para los equipos térmicos de tu planta.') . C::stretch(C::cover(public_path('images/about/hero-2.jpg'), 612, 256, .45), 0, 112, 612, 256)
            . $this->services(['calderas', 'agua', 'quemadores', 'chillers', 'automatizacion', 'hidraulica'], 396, 112) . $this->foot($n));
        $this->toc[] = ['Servicios industriales', 'Calderas, chillers y más', $n];
    }

    private function rinnaiService(): void
    {
        $n = $this->next();
        $h = C::box(0, 0, 612, 410, 'background:' . self::NAVY) . C::text(36, 40, 540, 44, 'Tu Rinnai pide servicio<br>cada 6 meses', 'color:#fff;font-weight:bold;letter-spacing:-1.6pt;line-height:1')
            . C::text(36, 146, 420, 11, 'Todo calentador Rinnai lleva un contador interno que mide el tiempo desde el último servicio. En Equiterm Industries somos centro de servicio autorizado.', 'color:#fff;line-height:1.5');
        foreach ([['Mantenimiento', 'Revisión y ajuste de parámetros.'], ['Instalación', 'Colocación, montaje y puesta en marcha.'], ['Reparación', 'Diagnóstico y cambio de piezas.']] as $i => [$a, $b]) {
            $h .= C::box(36 + $i * 184, 250, 172, 126, 'background:#fff') . C::text(50 + $i * 184, 268, 146, 15, $a, self::BOLD) . C::text(50 + $i * 184, 294, 146, 9.6, $b, 'color:#444;line-height:1.45');
        }
        $h .= C::text(36, 444, 400, 22, 'También hacemos', self::BOLD . 'letter-spacing:-.5pt');
        foreach ([['Diagnóstico', 'Revisión y ajuste de piezas para encontrar la falla.'], ['Conversión de gas', 'De LP a natural, con las adecuaciones que pide el equipo.'], ['Capacitación', 'Para el personal que opera los equipos en tu empresa.']] as $i => [$a, $b]) {
            $y = 488 + $i * 78;
            $h .= C::box(36, $y, 540, 1, 'border-top:.8pt solid #bbb') . C::text(36, $y + 20, 220, 18, $a, "color:{$this->color};font-weight:bold;letter-spacing:-.3pt") . C::text(270, $y + 22, 306, 10.4, $b, 'color:#444;line-height:1.4');
        }
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Servicio Rinnai', 'Mantenimiento cada 6 meses', $n];
    }
}
