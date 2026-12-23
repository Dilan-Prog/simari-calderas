<?php

namespace App\Support\Brochures;

use App\Models\Brand;
use App\Support\Brochures\Canvas as C;

/** Catálogo McDonnell & Miller: nivel y flujo para calderas. */
class McdonnellBrochure extends ControlBrochure
{
    protected string $color = '#CC4700';

    public static function slug(): string
    {
        return 'mcdonnell-miller';
    }

    protected static function brandNamed(string $name): ?Brand
    {
        return parent::brandNamed('mcdonnell-&-miller') ?? parent::brandNamed('mcdonnell-miller');
    }

    public function label(): string
    {
        return 'McDonnell & Miller';
    }

    public function description(): string
    {
        return 'Controles de nivel, interruptores de flujo y refacciones para calderas de vapor y agua caliente.';
    }

    public function filename(): string
    {
        return 'Catalogo-McDonnell-Miller-' . $this->year() . '-Equiterm.pdf';
    }

    protected function sampleSheet(): int
    {
        return 3;
    }

    protected function code(object $p): string
    {
        return preg_match('/\b(150S-HD|150S|157S|SWA150S|SA\d+-\w+|FS\d+(?:-W)?|21-30|21|63B|64B|64|67)\b/', $p->name, $m) ? $m[1] : trim(preg_replace('/McDonn?ell & Miller\.?/i', '', $p->name));
    }

    /** Lo que es cada modelo, con lo que dice su ficha en la tienda. */
    private function about(object $p): string
    {
        return [
            '150S' => 'Control de bomba y corte por bajo nivel, para vapor de hasta 150 psi.', '150S-HD' => 'Mecanismo para control de nivel.', '157S' => 'Control de nivel con columna de agua.',
            '67' => 'Corte por bajo nivel, para vapor de hasta 20 psi.', '64' => 'Corte por bajo nivel, con flotador.', '64B' => 'Control de nivel.', '63B' => 'Control de nivel.', '21' => 'Alimentador de agua de reposición, con flotador.',
            'FS8-W' => 'Interruptor de flujo NEMA 4X, para tubería de 1" a 6" NPT.', 'FS1' => 'Interruptor de flujo de 1/2" NPT, para bajo caudal.',
            'SA150-11' => 'Flotador y varilla para series 150, 150S, 157 y 157S.', 'SA91-60' => 'Flotador y varilla para series 93, 94, 193 y 194.', '21-30' => 'Flotador para controles 21, 221 y 221-A.', 'SA150-106R' => 'Fuelle para series 150, 150S, 157 y 157S.', 'SWA150S' => 'Ensamble de switches para control de bomba y bajo nivel.',
        ][$this->code($p)] ?? (preg_match('/brida/i', $p->name) ? 'Montaje de 2" NPT para controles de nivel.' : $this->short($p, 90));
    }

    private function title2(object $p): string
    {
        $c = $this->code($p);

        return match (true) {
            (bool) preg_match('/brida/i', $p->name) => 'Bridas de 2"',
            (bool) preg_match('/^(\d|FS)/', $c) && $c !== '21-30' => "Serie $c",
            default => $c,
        };
    }

    protected function draw(): void
    {
        $all = $this->items->all();
        $flow = $this->pull($all, '/\bFS\d|flujo/i');
        $parts = $this->pull($all, '/flotador|fuelle|brida|SWA150S/i');
        $level = $this->pull($all, '/nivel|pressure control|low water/i');
        // La tienda usa la foto del modelo 64 en otros controles; solo la lleva el 64.
        $of64 = collect($level)->first(fn ($p) => $this->code($p) === '64')?->photo;
        $photo = fn ($p) => $of64 && $p->photo === $of64 && $this->code($p) !== '64' ? null : $this->own($p);
        [$name, $about] = [fn ($p) => $this->title2($p), fn ($p) => $this->about($p)];

        $hero = $this->hero([...$flow, ...$level]);
        $this->add($this->front($this->brandLogo(), $this->items->count() . ' productos en catálogo', C::fit($hero, 150, 118, 312, 276), 'Nivel y flujo<br>bajo control', 'Controles y refacciones para calderas de vapor y agua caliente.', $this->color));
        $this->add('');
        $this->cards('Controles de nivel', 'Cortan el quemador o mandan la bomba cuando baja el agua de la caldera.', 'Bajo nivel y bomba', $level, $name, $about, $photo);
        $this->cards('Flujo y refacciones', 'Interruptores de flujo y piezas de repuesto para tus controles de nivel.', 'Interruptores, flotadores y fuelles', [...$flow, ...$parts], $name, $about, $photo);
        $this->cards('Más productos', 'Otros equipos McDonnell &amp; Miller disponibles en la tienda.', 'Otros equipos', $all, $name, $about, $photo);
        $n = $this->next();
        $this->add($this->match($parts, $n));
        $this->toc[] = ['Qué refacción lleva', 'Por serie de control', $n];
        $this->servicePage('Servicio para tu caldera', 'Equiterm Industries revisa y cambia tus controles de nivel y flujo.', 'images/about/area-2.jpg', ['calderas', 'agua', 'quemadores', 'hidraulica'], 'Agenda tu<br>servicio', 'Dinos qué caldera tienes y en qué ciudad está.');
        $this->company();
        $this->add($this->closing('¿Qué control<br>tienes?', 'Mándanos el número de serie o una foto de la placa. Te decimos qué refacción lleva y te mandamos la cotización.', $this->color, $this->brandLogo(), 'McDonnell &amp; Miller es marca de su respectivo dueño.'));
        $this->sheets[1] = $this->index($level, $flow, $parts, $photo);
    }

    private function hero(array $ps): ?string
    {
        foreach ($ps as $p) {
            if (($img = C::photo(C::path($p->photo), 1100, null, true, false, true)) && max(getimagesize(C::dir('img') . '/' . $img) ?: [0]) > 600) {
                return $img;
            }
        }

        return $this->pick($ps, null, null, false);
    }

    private function index(array $level, array $flow, array $parts, callable $photo): string
    {
        $h = $this->contents($this->color);
        $y = $this->contentsEnd() + 34;
        $imgs = array_slice(array_values(array_filter(array_map(fn ($ps) => collect($ps)->map($photo)->filter()->first(), [$level, $flow, $parts]))), 0, 3);
        if (!$imgs || $y > 540) {
            return $h;
        }
        $w = (540 - 12 * (count($imgs) - 1)) / count($imgs);
        foreach ($imgs as $i => $img) {
            $h .= $this->panel(36 + $i * ($w + 12), $y, $w, min(230, 720 - $y), $img, 20);
        }

        return $h;
    }

    /** Qué refacción lleva cada serie, con los productos que sí están en la tienda. */
    private function match(array $parts, int $n): string
    {
        $by = [];
        foreach ($parts as $p) {
            $by[$this->code($p)] = $p;
        }
        $rows = [];
        foreach ([['150, 150S, 157 y 157S', 'Flotador y varilla', 'SA150-11'], ['150, 150S, 157 y 157S', 'Fuelle de Monel', 'SA150-106R'], ['150S', 'Ensamble de switches', 'SWA150S'], ['93, 94, 193 y 194', 'Flotador y varilla', 'SA91-60'], ['21, 221 y 221-A', 'Flotador', '21-30']] as [$serie, $what, $c]) {
            if ($p = $by[$c] ?? null) {
                $rows[] = [$serie, $what, "<a href=\"{$this->link($p)}\">$c</a>", e($p->sku), C::money($p->price)];
            }
        }

        return $this->banner('Qué refacción lleva', 'Busca la serie de tu control y pide la pieza por su número.') . ($rows ? $this->grid(36, 170, 540, ['Serie de tu control', 'Pieza', 'Número', 'SKU', 'Precio'], $rows, 15, 10) : '')
            . C::box(36, 520, 540, 200, 'background:#F3F3F3') . C::text(60, 548, 480, 20, 'La serie viene en la placa', self::BOLD . 'letter-spacing:-.4pt')
            . C::text(60, 582, 440, 11, 'Si no se lee o ya no la tiene, mándanos una foto del control por WhatsApp y lo identificamos contigo.', 'color:#444;line-height:1.5') . C::text(60, 650, 440, 26, $this->phone(), "color:{$this->color};font-weight:bold;letter-spacing:-.6pt") . $this->foot($n);
    }
}
