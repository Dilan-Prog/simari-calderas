<?php

namespace App\Support\Brochures;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Setting;
use App\Support\UploadPath;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Folleto de una marca. Se arma con lo que hay en la tienda (productos públicos, precios, fotos y logo de la marca):
 * si algo de eso cambia, cambia la firma y se vuelve a generar solo. El PDF descargado se queda como estaba ese día.
 */
abstract class Brochure
{
    /** Subir cuando cambie el diseño, para no servir hojas viejas. */
    protected const VERSION = 1;

    protected const CSS = '.p{position:relative;width:612pt;height:792pt;overflow:hidden;background:#fff;font-family:Helvetica,Arial,sans-serif;color:#1c1c1c;text-align:left;line-height:1.2}.p a{color:inherit;text-decoration:none}';

    protected string $color = '#D7001A';
    protected ?Brand $brand = null;
    protected Collection $items;
    /** @var array<int, array{0:string,1:string,2:int}> */
    protected array $toc = [];
    /** @var string[] hojas, la primera es la portada */
    protected array $sheets = [];
    /** @var object[] lo que no cupo en el recuadro de su familia; sale en «Más versiones» */
    protected array $spill = [];
    private ?array $built = null;

    abstract public static function slug(): string;

    abstract protected function draw(): void;

    abstract public function description(): string;

    /** Hoja interior que asoma detrás de la portada en /folletos. */
    abstract protected function sampleSheet(): int;

    /** @return array<string, class-string<Brochure>> */
    public static function classes(): array
    {
        return collect(config('brochures.classes', []))->mapWithKeys(fn ($c) => [$c::slug() => $c])->all();
    }

    /** @return Collection<int, Brochure> solo los que tienen productos públicos */
    public static function ready(): Collection
    {
        return collect(static::classes())->map(fn ($c) => new $c())->filter(fn (Brochure $b) => $b->available())->values();
    }

    /** @return array[] tarjetas de los folletos anunciados que todavía no tienen productos */
    public static function upcoming(): array
    {
        return collect(static::classes())->map(fn ($c) => new $c())->filter(fn (Brochure $b) => $b->soon() && !$b->available())
            ->map(fn (Brochure $b) => ['slug' => $b::slug(), 'title' => $b->label(), 'description' => $b->description(), 'whatsapp' => $b->whatsapp() . '?text=' . rawurlencode("Hola, busco un equipo {$b->label()}."),
                'cover' => '<div class="p">' . str_replace(Canvas::TOKEN, rtrim(url('/folletos/img'), '/') . '/', $b->teaserSheet()) . '</div>'])->values()->all();
    }

    public static function find(string $slug): ?self
    {
        $class = static::classes()[$slug] ?? null;
        $b = $class ? new $class() : null;

        return $b && $b->available() ? $b : null;
    }

    public function __construct()
    {
        $this->brand = static::brandNamed(static::slug());
        $this->items = $this->brand ? static::publicItems($this->brand) : collect();
    }

    /** La marca activa con ese slug o ese nombre (sin importar mayúsculas). */
    protected static function brandNamed(string $name): ?Brand
    {
        return Brand::where('is_active', true)->where(fn ($q) => $q->where('slug', $name)->orWhere('name', str_replace('-', ' ', $name)))->orderBy('id')->first();
    }

    /** Productos públicos de una marca, con lo que necesita una hoja. */
    protected static function publicItems(Brand $brand): Collection
    {
        return Products::with(['images', 'brand', 'category'])
            ->where('brand_id', $brand->id)->where('is_active', true)->where('publish_on_website', true)
            ->notDiscontinued()
            ->orderBy('id')->get()
            ->map(fn (Products $p) => (object) [
                'sku' => (string) $p->sku,
                'name' => trim((string) $p->name),
                'slug' => $p->slug,
                'price' => (float) $p->base_price,
                'desc' => trim(strip_tags((string) $p->resolveVariables($p->seo_description ?: $p->short_description))),
                'category' => (string) $p->category?->name,
                'photo' => $p->cover_image_url ?: $p->images->pluck('url')->filter()->first(),
            ])->values();
    }

    public function available(): bool
    {
        return $this->brand !== null && $this->items->isNotEmpty();
    }

    /** Se anuncia como «Próximamente» mientras no tenga productos. */
    public function soon(): bool
    {
        return false;
    }

    protected function teaserSheet(): string
    {
        return '';
    }

    public function title(): string
    {
        return "Catálogo {$this->label()} " . $this->year();
    }

    /** Nombre como se escribe en el folleto. */
    public function label(): string
    {
        return (string) $this->brand?->name;
    }

    /** Cuántos productos anuncia la tarjeta. */
    protected function count(): int
    {
        return $this->items->count();
    }

    public function year(): int
    {
        return (int) now()->year;
    }

    /** Cambia con cualquier dato que se vea en el folleto. Incluye el día porque la última hoja dice de cuándo son los precios. */
    public function signature(): string
    {
        return substr(md5(json_encode([
            static::VERSION, self::CSS, now()->toDateString(), $this->items->all(), $this->brand?->logo_url, $this->brand?->name,
            $this->phone(), $this->email(), url('/'), max(array_map('filemtime', glob(__DIR__ . '/*.php'))),
        ])), 0, 16);
    }

    /** @return array{pages: string[], text: string[], sample: int, count: int} con marcas brochure-img: sin resolver */
    private function build(): array
    {
        if ($this->built) {
            return $this->built;
        }
        $file = Canvas::dir() . '/' . static::slug() . '-' . $this->signature() . '.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!isset($data['pages'], $data['count']) || !$this->imagesPresent($data['pages'])) {
            @ini_set('memory_limit', '512M');
            $this->sheets = $this->toc = $this->spill = [];
            $this->draw();
            $pages = array_map(fn ($h) => $this->clean($h), $this->sheets);
            $data = [
                'pages' => $pages,
                'text' => array_map(fn ($h) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '</div>', '</td>'], ' ', $h)), ENT_QUOTES, 'UTF-8'))), $pages),
                'sample' => min($this->sampleSheet(), count($pages)),
                'count' => $this->count(),
            ];
            Canvas::save(fn ($f) => file_put_contents($f, json_encode($data, JSON_UNESCAPED_UNICODE)), $file);
            $this->prune();
        }

        return $this->built = $data;
    }

    private function clean(string $html): string
    {
        return mb_convert_encoding($html, 'UTF-8', 'UTF-8');
    }

    private function imagesPresent(array $pages): bool
    {
        preg_match_all('~' . Canvas::TOKEN . '([\w.]+)~', implode('', $pages), $m);
        foreach (array_unique($m[1]) as $f) {
            if (!is_file(Canvas::dir('img') . '/' . $f)) {
                return false;
            }
        }

        return true;
    }

    /** Borra las versiones anteriores de este folleto (los JSON y PDF que generó esta clase). */
    private function prune(): void
    {
        foreach (glob(Canvas::dir() . '/' . static::slug() . '-*.{json,pdf}', GLOB_BRACE) ?: [] as $f) {
            if (!str_contains($f, $this->signature()) && filemtime($f) < time() - 3600) {
                @unlink($f);
            }
        }
    }

    public function css(): string
    {
        return self::CSS;
    }

    /** @return string[] hojas para el visor */
    public function pages(): array
    {
        $base = rtrim(url('/folletos/img'), '/') . '/';

        return array_map(fn ($h) => '<div class="p">' . str_replace(Canvas::TOKEN, $base, $h) . '</div>', $this->build()['pages']);
    }

    /** @return string[] */
    public function texts(): array
    {
        return $this->build()['text'];
    }

    /** Datos de la tarjeta en /folletos. */
    public function card(): array
    {
        $pages = $this->pages();

        return [
            'slug' => static::slug(), 'title' => $this->title(), 'brand' => $this->label(), 'description' => $this->description(),
            'products' => $this->build()['count'], 'pages' => count($pages), 'updated' => now()->format('d/m/Y'),
            'logo_url' => $this->logoUrl(),
            'cover' => $pages[0], 'second' => $pages[$this->build()['sample'] - 1], 'color' => $this->color,
        ];
    }

    protected function logoUrl(): ?string
    {
        return Canvas::path($this->brand?->logo_url) ? UploadPath::url($this->brand->logo_url) : null;
    }

    /** Ruta del PDF, generado una vez por versión. */
    public function pdf(): string
    {
        $file = Canvas::dir() . '/' . static::slug() . '-' . $this->signature() . '.pdf';
        if (is_file($file)) {
            return $file;
        }
        $img = str_replace('\\', '/', Canvas::dir('img')) . '/';
        $pages = $this->build()['pages'];
        $html = '<html><head><meta charset="utf-8"><style>@page{margin:0;size:612pt 792pt}body{margin:0}' . self::CSS . '.p{page-break-after:always}.p.u{page-break-after:auto}</style></head><body>';
        foreach ($pages as $i => $p) {
            $html .= '<div class="p' . ($i === count($pages) - 1 ? ' u' : '') . '"><a name="p' . ($i + 1) . '"></a>' . str_replace(Canvas::TOKEN, $img, $p) . '</div>';
        }
        @ini_set('memory_limit', '512M');
        $o = new Options();
        $o->setChroot([Canvas::dir('img')]);
        $o->setIsRemoteEnabled(false);
        $o->setTempDir(sys_get_temp_dir());
        $o->setFontCache(Canvas::dir());
        $d = new Dompdf($o);
        $d->loadHtml($html . '</body></html>', 'UTF-8');
        $d->setPaper([0, 0, 612, 792]);
        $d->render();
        $d->addInfo('Title', $this->title() . ' · Equiterm Industries');
        Canvas::save(fn ($f) => file_put_contents($f, $d->output()), $file);

        return $file;
    }

    public function filename(): string
    {
        return 'Catalogo-' . ucfirst(static::slug()) . '-' . $this->year() . '-Equiterm.pdf';
    }

    // ── Piezas comunes ───────────────────────────────────────────────────────

    protected function add(string $html): int
    {
        $this->sheets[] = $html;

        return count($this->sheets);
    }

    protected function next(): int
    {
        return count($this->sheets) + 1;
    }

    protected function phone(): string
    {
        $d = substr(preg_replace('/\D/', '', (string) Setting::get('footer.phone', '449 457 7320')), -10);

        return preg_replace('/^(\d{3})(\d{3})(\d{4})$/', '$1 $2 $3', $d);
    }

    protected function email(): string
    {
        return (string) Setting::get('footer.email', 'administracion@equitermindustries.com.mx');
    }

    protected function site(): string
    {
        return preg_replace('~^www\.~', '', (string) parse_url(url('/'), PHP_URL_HOST));
    }

    protected function whatsapp(): string
    {
        return 'https://wa.me/52' . str_replace(' ', '', $this->phone());
    }

    protected function link(object $p): string
    {
        return e(url('/producto/' . $p->slug));
    }

    protected function brandLogo(): ?string
    {
        return Canvas::photo(Canvas::path($this->brand?->logo_url), 600);
    }

    protected function houseLogo(): ?string
    {
        return Canvas::logoPng(public_path('images/logo/Negro-color/Recurso 5equiterm-logo-negro-color-3x.png'), 760);
    }

    /** Logo de Equiterm en blanco, para fondos de color. */
    protected function houseLogoWhite(): ?string
    {
        return Canvas::logoPng(public_path('images/logo/Blanco/Recurso 1equiterm-logo-blanco-3x.png'), 760);
    }

    /** Pie de hoja: logo de Equiterm, aviso de precios y número. */
    protected function foot(int $n, bool $onColor = false): string
    {
        [$c, $k] = $onColor ? ['#fff', '#fff'] : ['#666', $this->color];
        $logo = $onColor ? $this->houseLogoWhite() : $this->houseLogo();
        $line = Canvas::box(36, 758, 540, 1, 'border-top:.6pt solid ' . ($onColor ? '#fff' : '#ccc'));
        $num = Canvas::text($n % 2 ? 546 : 36, 767.5, 30, 9, "<b>$n</b>", "color:$k;" . ($n % 2 ? 'text-align:right' : ''));

        return $line . $num . ($n % 2
            ? Canvas::fit($logo, 470, 763, 76, 20, 'r') . Canvas::text(36, 768.5, 420, 7.2, e($this->label()) . ' · Catálogo ' . $this->year() . '. Precios en MXN, más IVA. Pueden cambiar sin previo aviso.', "color:$c")
            : Canvas::fit($logo, 60, 763, 76, 20, 'l') . Canvas::text(156, 768.5, 420, 7.2, 'Venta, instalación y servicio &nbsp; <b>' . $this->phone() . '</b> &nbsp; ' . $this->site(), "color:$c;text-align:right"));
    }

    /** Franja blanca al pie de la portada. */
    protected function coverBand(): string
    {
        return Canvas::box(0, 700, 612, 92, 'background:#fff') . Canvas::fit($this->houseLogo(), 36, 715, 236, 62, 'l') . Canvas::text(306, 720, 270, 13, 'Venta, instalación y servicio', 'font-weight:bold;text-align:right;letter-spacing:-.2pt')
            . Canvas::text(306, 740, 270, 10.5, '<b>' . $this->phone() . '</b> &nbsp; WhatsApp', 'text-align:right') . Canvas::text(306, 757, 270, 9.4, $this->site(), 'text-align:right;color:#555');
    }

    /** Hoja «Equiterm Industries», con lo que dice la página Nosotros. Va antes de la contraportada. */
    protected function company(): void
    {
        $n = $this->next();
        $h = Canvas::stretch(Canvas::cover(public_path('images/about/hero.jpg'), 612, 316, .62), 0, 0, 612, 316) . Canvas::box(0, 316, 612, 116, 'background:#141516')
            . Canvas::fit(Canvas::logoPng(public_path('images/logo/equiterm-logo-blanco-color-3x.png'), 1000), 36, 338, 270, 72, 'l') . Canvas::text(336, 352, 240, 12.5, 'Empresa mexicana con sede en Aguascalientes.', 'color:#fff;font-weight:bold;line-height:1.35;text-align:right')
            . Canvas::text(36, 458, 540, 21, 'Especialistas en vapor, agua caliente<br>y tratamiento de agua', 'font-weight:bold;letter-spacing:-.5pt;line-height:1.15')
            . Canvas::text(36, 516, 500, 10.5, 'Atendemos a plantas industriales, empresas de alimentos, hoteles y hospitales, donde la operación depende del buen funcionamiento de sus equipos.', 'color:#444;line-height:1.5');
        foreach ([['Calderas y calentadores', 'Venta, instalación, mantenimiento y reparación.'], ['Quemadores', 'Calibración y conversión, con control de la combustión.'], ['Tratamiento de agua', 'Equipos y nuestra línea Caldesim.']] as $i => [$a, $t]) {
            $x = 36 + $i * 186;
            $h .= Canvas::box($x, 574, 168, 1, 'border-top:2pt solid #FF6213') . Canvas::text($x, 586, 168, 13, $a, 'font-weight:bold;letter-spacing:-.2pt') . Canvas::text($x, 606, 164, 9.6, $t, 'color:#444;line-height:1.4');
        }
        $h .= Canvas::box(36, 660, 540, 78, 'background:#F3F3F3') . Canvas::text(54, 678, 150, 13, 'En cada servicio', 'font-weight:bold') . Canvas::text(206, 676, 352, 10, 'Evaluamos las condiciones reales de operación, documentamos los hallazgos y te explicamos qué requiere atención y por qué.', 'color:#444;line-height:1.45');
        $this->add($h . $this->foot($n));
        $this->toc[] = ['Equiterm Industries', 'Quiénes somos y qué hacemos', $n];
    }

    /** Encabezado de color, con foto a la derecha si hay. */
    protected function head(string $title, string $txt, ?string $img = null, float $h = 176): string
    {
        $lines = substr_count($title, '<br>') + 1;

        return Canvas::box(0, 0, 612, $h, "background:{$this->color}") . ($img ? Canvas::stretch($img, 306, 0, 306, $h) : '')
            . Canvas::text(36, 40, $img ? 252 : 500, 29, $title, 'color:#fff;font-weight:bold;letter-spacing:-.7pt;line-height:1.0')
            . Canvas::text(36, 52 + 29 * $lines, $img ? 240 : 470, 9.4, $txt, 'color:#fff;line-height:1.4');
    }

    /** Lista «presentación · SKU» (y precio, si las presentaciones no cuestan lo mismo). $rows: [[etiqueta, producto], …] */
    protected function variants(float $x, float $y, float $w, array $rows): string
    {
        $mixed = count(array_unique(array_map(fn ($r) => $r[1]->price, $rows))) > 1;
        $h = "<table style=\"width:{$w}pt;border-collapse:collapse;font-size:8pt\">";
        foreach ($rows as [$label, $p]) {
            $td = 'padding:4.6pt 0;border-top:.6pt solid #ccc;';
            $h .= "<tr><td style=\"$td\"><a href=\"{$this->link($p)}\" style=\"color:#1c1c1c;font-weight:bold\">" . e($label) . "</a></td><td style=\"{$td}color:#666;font-size:7.4pt;text-align:right\">" . e($p->sku) . '</td>'
                . ($mixed ? "<td style=\"{$td}text-align:right;font-weight:bold;color:{$this->color}\">" . Canvas::money($p->price) . '</td>' : '') . '</tr>';
        }

        return Canvas::box($x, $y, $w, 0, '', $h . '</table>');
    }

    /** Precio de un grupo: el único, o «Desde» el menor. */
    protected function price(float $x, float $y, float $w, float $size, array $ps, string $css = '', string $noteColor = '#666'): string
    {
        $all = array_map(fn ($p) => $p->price, $ps);
        $from = count(array_unique($all)) > 1;

        return Canvas::text($x, $y, $w, $size, ($from ? '<span style="font-size:8pt;font-weight:normal">Desde </span>' : '') . Canvas::money(min($all)), "font-weight:bold;letter-spacing:-.4pt;$css")
            . Canvas::text($x, $y + $size * 1.2 + 1, $w, 7.4, 'MXN, más IVA', "color:$noteColor;" . (str_contains($css, 'text-align:right') ? 'text-align:right' : ''));
    }

    /** Tabla con encabezado; la primera columna en negritas y la última (precio) en el color de la marca. */
    protected function grid(float $x, float $y, float $w, array $cols, array $rows, float $pad, float $size): string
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

        return Canvas::box($x, $y, $w, 0, '', $h . '</table>');
    }

    /** Los primeros $n renglones; el resto se apunta para la hoja «Más versiones», para que ningún producto se pierda. */
    protected function take(array $rows, int $n): array
    {
        array_push($this->spill, ...array_map(fn ($r) => $r[1], array_slice($rows, $n)));

        return array_slice($rows, 0, $n);
    }

    protected function moreVersions(): void
    {
        if (!$this->spill) {
            return;
        }
        $first = $this->next();
        foreach (array_chunk($this->spill, 14) as $chunk) {
            $rows = array_map(fn ($p) => ["<a href=\"{$this->link($p)}\">" . e(Str::limit($p->name, 80)) . '</a>', '<span style="font-size:8pt">' . e($p->sku) . '</span>', Canvas::money($p->price)], $chunk);
            $this->add($this->head('Más versiones', 'Otras presentaciones de los equipos de este catálogo.', null, 150) . $this->grid(36, 176, 540, ['Modelo', 'SKU', 'Precio'], $rows, 11, 9.4) . $this->foot($this->next()));
        }
        $this->toc[] = ['Más versiones', 'Otras presentaciones', $first];
    }
}
