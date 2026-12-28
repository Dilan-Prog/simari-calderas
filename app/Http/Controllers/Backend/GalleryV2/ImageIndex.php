<?php

namespace App\Http\Controllers\Backend\GalleryV2;

use App\Models\Customer;
use App\Models\ImageDuplicateGroup;
use App\Support\LogisticsV2\Grid;
use App\Support\UploadPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Galería v2 — índice de imágenes: una fila por archivo (no por registro), con todos los lugares que lo usan. Junta la
 * biblioteca (gallery_images) con las imágenes de productos, marcas, categorías, colecciones y banners, y cuenta además
 * los usos en servicios, blog, SEO, métodos de pago, reportes, reseñas y bloques de los editores en vivo.
 * Solo consultas a la base: nunca abre archivos ni la red (peso y dimensiones se piden aparte, por imagen).
 */
class ImageIndex
{
    public const ORIGINS = ['galeria' => 'Biblioteca', 'productos' => 'Productos', 'marcas' => 'Marcas', 'categorias' => 'Categorías', 'colecciones' => 'Colecciones', 'banners' => 'Banners'];

    /** Las imágenes que no están en la biblioteca toman su id del registro que las usa: tipo × 10⁹ + id. */
    private const TYPE_ID = 1000000000;

    /** @var array<string, array> ruta normalizada => fila */
    private array $rows = [];

    /** @var array<string, array<int, array>> ruta => usos en lugares que no son un origen de la hoja */
    private array $other = [];

    /** @return array<int, array> filas por id */
    public static function all(): array
    {
        $i = new self();
        $i->build();

        return $i->rows;
    }

    public static function find(int $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /** Ruta relativa del archivo: el mismo archivo se guarda como «uploads/x.jpg», «/media/uploads/x.jpg» o con el dominio. */
    public static function norm(?string $v): string
    {
        $v = trim((string) $v);
        $v = preg_replace('~^(?:https?://[^/]+)?/media/~i', '', $v);
        if (! preg_match('~^https?://~i', $v)) {
            $v = ltrim(preg_replace('~[?#].*$~', '', $v), '/');
        }

        return $v;
    }

    /** Rutas de imagen dentro de un JSON o HTML. */
    public static function extract(?string $text): array
    {
        preg_match_all('~[\w\-./:%]+\.(?:jpe?g|png|webp|svg|gif|bmp)~i', str_replace('\\/', '/', (string) $text), $m);

        return array_values(array_unique(array_map([self::class, 'norm'], $m[0])));
    }

    /**
     * Usos en textos largos (descripciones, blog, correos): se busca el nombre del archivo, solo para una imagen
     * (ficha y eliminar), porque revisar todos los textos en cada carga de la hoja sería lento.
     */
    public static function textUsages(string $path): array
    {
        $file = basename($path);
        if ($file === '') {
            return [];
        }
        $like = '%' . addcslashes($file, '%_\\') . '%';
        $out = [];
        $add = function (string $kind, $rows, string $field, ?callable $url = null) use (&$out) {
            foreach ($rows as $r) {
                $out[] = ['key' => $kind . ':' . $r->id, 'kind' => $kind, 'name' => $r->name ?: '—', 'field' => $field, 'pos' => '—', 'url' => $url ? $url($r->id) : null];
            }
        };
        $add('Producto', DB::table('products')->where(fn ($q) => $q->where('description', 'like', $like)->orWhere('short_description', 'like', $like)->orWhere('specifications', 'like', $like)->orWhere('faqs', 'like', $like))
            ->limit(20)->get(['id', 'name']), 'Descripción', fn ($id) => route('admin.products-v2.show', $id));
        $add('Blog', DB::table('blog_posts')->where('content', 'like', $like)->limit(20)->get(['id', 'title as name']), 'Contenido');
        $add('Plantilla de correo', DB::table('email_templates')->where(fn ($q) => $q->where('html_body', 'like', $like)->orWhere('blocks_json', 'like', $like))->limit(20)->get(['id', 'name']), 'Contenido');
        $add('Categoría', DB::table('product_categories')->where(fn ($q) => $q->where('description', 'like', $like)->orWhere('faqs', 'like', $like))->limit(20)->get(['id', 'name']), 'Descripción', fn ($id) => route('admin.categories-v2.show', $id));
        $add('Colección', DB::table('collections')->where(fn ($q) => $q->where('description', 'like', $like)->orWhere('faqs', 'like', $like))->limit(20)->get(['id', 'name']), 'Descripción');
        $add('Página de servicio', DB::table('service_pages')->where(fn ($q) => $q->where('description', 'like', $like)->orWhere('faqs', 'like', $like))->limit(20)->get(['id', 'name']), 'Descripción', fn ($id) => route('admin.service-pages.live-editor', $id));
        // De los ajustes solo se toma la clave: el valor puede ser privado.
        $add('Ajuste del sitio', DB::table('settings')->where('value', 'like', $like)->limit(20)->get(['id', 'key as name']), 'Valor');
        $add('Borrador de producto', DB::table('product_drafts')->where('payload', 'like', $like)->limit(20)->get(['id', DB::raw("concat('Borrador #', id) as name")]), 'Borrador');
        $add('Firma de correo', DB::table('email_accounts')->where('signature_html', 'like', $like)->limit(20)->get(['id', DB::raw("concat('Cuenta #', id) as name")]), 'Firma');
        $add('Usuario', DB::table('users')->where('avatar_url', 'like', $like)->limit(20)->get(['id', 'first_name as name']), 'Foto de perfil');
        $add('SEO', DB::table('seo_pages')->where('schema_json', 'like', $like)->limit(20)->get(['id', 'page_type as name']), 'Datos estructurados');
        $add('Automatización', DB::table('workflow_steps')->where('action_config', 'like', $like)->limit(20)->get(['id', DB::raw("concat('Paso #', id) as name")]), 'Contenido');

        return $out;
    }

    private function build(): void
    {
        foreach (DB::table('gallery_images as g')->leftJoin('users as u', 'u.id', '=', 'g.uploaded_by')->orderBy('g.id')
            ->get(['g.id', 'g.path', 'g.original_name', 'g.created_at', 'u.first_name', 'u.last_name']) as $g) {
            $k = self::norm($g->path);
            if ($k === '') {
                continue;
            }
            // La misma foto subida dos veces apunta al mismo archivo: una sola fila con todos sus registros.
            $ids = array_merge($this->rows[$k]['gallery_ids'] ?? [], [(int) $g->id]);
            $this->row($k, 0, (int) $g->id, $g->path, 'galeria', $g->created_at);
            $this->rows[$k]['gallery_ids'] = $ids;
            $this->rows[$k]['name'] = $g->original_name ?: ($this->rows[$k]['name'] ?? basename($k));
            $this->rows[$k]['who'] = Grid::userName($g) ?: '—';
        }

        $prod = fn ($id) => route('admin.products-v2.show', $id);
        foreach (DB::table('product_images as i')->join('products as p', 'p.id', '=', 'i.product_id')->orderBy('i.sort_order')->orderBy('i.id')
            ->get(['i.id', 'i.image_url', 'i.alt_text', 'i.sort_order', 'i.created_at', 'p.id as pid', 'p.name', 'p.sku', 'p.deleted_at']) as $i) {
            $this->use($i->image_url, 1, (int) $i->id, $i->deleted_at ? null : 'productos', 'Producto', $i->pid, $i->name, 'Galería del producto' . ($i->deleted_at ? ' (en la papelera)' : ''),
                $i->created_at, ['pos' => 'Orden ' . ((int) $i->sort_order), 'alt' => $i->alt_text, 'sku' => $i->sku, 'url' => $prod($i->pid)]);
        }
        foreach (DB::table('products')->where(fn ($q) => $q->where('cover_image_url', '!=', '')->orWhere('og_image', '!=', ''))
            ->get(['id', 'name', 'sku', 'cover_image_url', 'cover_image_alt', 'og_image', 'og_image_alt', 'created_at', 'deleted_at']) as $p) {
            $src = $p->deleted_at ? null : 'productos';
            $trash = $p->deleted_at ? ' (en la papelera)' : '';
            $this->use($p->cover_image_url, 2, $p->id, $src, 'Producto', $p->id, $p->name, 'Portada' . $trash, $p->created_at, ['alt' => $p->cover_image_alt, 'sku' => $p->sku, 'url' => $prod($p->id)]);
            $this->use($p->og_image, 3, $p->id, $src, 'Producto', $p->id, $p->name, 'Imagen para redes' . $trash, $p->created_at, ['alt' => $p->og_image_alt, 'sku' => $p->sku, 'url' => $prod($p->id)]);
        }
        foreach (DB::table('brands')->where('logo_url', '!=', '')->get(['id', 'name', 'logo_url', 'logo_alt', 'created_at']) as $b) {
            $this->use($b->logo_url, 4, $b->id, 'marcas', 'Marca', $b->id, $b->name, 'Logotipo', $b->created_at, ['alt' => $b->logo_alt, 'url' => route('admin.brands-v2.show', $b->id)]);
        }
        foreach (DB::table('product_categories')->where('image_url', '!=', '')->get(['id', 'name', 'image_url', 'created_at']) as $c) {
            $this->use($c->image_url, 5, $c->id, 'categorias', 'Categoría', $c->id, $c->name, 'Imagen', $c->created_at, ['url' => route('admin.categories-v2.show', $c->id)]);
        }
        foreach (DB::table('collections')->where(fn ($q) => $q->where('image_url', '!=', '')->orWhere('og_image_url', '!=', ''))
            ->get(['id', 'name', 'image_url', 'image_alt', 'og_image_url', 'og_image_alt', 'created_at']) as $c) {
            $url = Route::has('admin.collections-v2.show') ? route('admin.collections-v2.show', $c->id) : route('admin.collections.live-editor', $c->id);
            $this->use($c->image_url, 6, $c->id, 'colecciones', 'Colección', $c->id, $c->name, 'Imagen principal', $c->created_at, ['alt' => $c->image_alt, 'url' => $url]);
            $this->use($c->og_image_url, 7, $c->id, 'colecciones', 'Colección', $c->id, $c->name, 'Imagen para redes', $c->created_at, ['alt' => $c->og_image_alt, 'url' => $url]);
        }
        foreach (DB::table('home_section_slides')->where('image_url', '!=', '')->get(['id', 'title', 'image_url', 'home_section_id', 'sort_order', 'created_at']) as $s) {
            $this->use($s->image_url, 8, $s->id, 'banners', 'Slider', $s->id, $s->title ?: 'Slide', 'Slider principal', $s->created_at,
                ['pos' => 'Orden ' . (int) $s->sort_order, 'url' => $s->home_section_id ? route('admin.home-sections.edit', $s->home_section_id) : null]);
        }
        foreach (DB::table('home_sections')->where('config', 'like', '%.%')->get(['id', 'title', 'name', 'type', 'config', 'created_at']) as $s) {
            foreach (self::extract($s->config) as $n => $path) {
                $this->use($path, 9, $s->id * 100 + min($n, 99), 'banners', 'Sección de inicio', $s->id, $s->title ?: ($s->name ?: 'Sección'), 'Banner', $s->created_at, ['url' => route('admin.home-sections.edit', $s->id)]);
            }
        }

        // Usos fuera de los seis orígenes: no agregan filas, solo cuentan (y bloquean el borrado).
        $svc = fn ($id) => $id ? route('admin.service-pages.live-editor', $id) : null;
        foreach (DB::table('service_pages')->where(fn ($q) => $q->where('cover_image_url', '!=', '')->orWhere('og_image_url', '!=', ''))->get(['id', 'name', 'cover_image_url', 'og_image_url']) as $s) {
            $this->also($s->cover_image_url, 'Página de servicio', $s->id, $s->name, 'Portada', $svc($s->id));
            $this->also($s->og_image_url, 'Página de servicio', $s->id, $s->name, 'Imagen para redes', $svc($s->id));
        }
        foreach (DB::table('service_page_images as i')->leftJoin('service_pages as s', 's.id', '=', 'i.service_page_id')->get(['i.image_url', 's.id', 's.name']) as $i) {
            $this->also($i->image_url, 'Página de servicio', $i->id, $i->name, 'Galería', $svc($i->id));
        }
        foreach (DB::table('service_images')->get(['id', 'image_url', 'service_id']) as $i) {
            $this->also($i->image_url, 'Servicio', $i->service_id, 'Servicio #' . $i->service_id, 'Fotos');
        }
        foreach (DB::table('blog_posts')->where('cover_image_url', '!=', '')->get(['id', 'title', 'cover_image_url']) as $b) {
            $this->also($b->cover_image_url, 'Blog', $b->id, $b->title, 'Portada');
        }
        foreach (DB::table('seo_pages')->where('og_image_url', '!=', '')->get(['id', 'page_type', 'og_image_url']) as $s) {
            $this->also($s->og_image_url, 'SEO', $s->id, $s->page_type, 'Imagen para redes');
        }
        foreach (DB::table('payment_methods')->where('logo_url', '!=', '')->get(['id', 'name', 'logo_url']) as $m) {
            $this->also($m->logo_url, 'Método de pago', $m->id, $m->name, 'Logotipo');
        }
        foreach (Customer::supportsLogo() ? DB::table('customers')->where('logo_url', '!=', '')->get(['id', 'first_name', 'last_name', 'company', 'logo_url']) : [] as $c) {
            $this->also($c->logo_url, 'Cliente', $c->id, $c->company ?: trim($c->first_name . ' ' . $c->last_name), 'Logotipo', route('admin.clients-v2.show', $c->id));
        }
        foreach (DB::table('service_report_images')->where('path', 'like', 'uploads/%')->get(['path', 'service_report_id']) as $i) {
            $this->also($i->path, 'Reporte de servicio', $i->service_report_id, 'Reporte #' . $i->service_report_id, 'Fotos');
        }
        foreach (DB::table('material_delivery_report_images')->where('path', 'like', 'uploads/%')->get(['path', 'material_delivery_report_id']) as $i) {
            $this->also($i->path, 'Entrega de material', $i->material_delivery_report_id, 'Entrega #' . $i->material_delivery_report_id, 'Fotos');
        }
        foreach (DB::table('review_photos')->where('path', 'like', 'uploads/%')->get(['path', 'product_review_id']) as $i) {
            $this->also($i->path, 'Reseña', $i->product_review_id, 'Reseña #' . $i->product_review_id, 'Fotos');
        }
        foreach (DB::table('service_page_reviews')->where('photo_urls', 'like', '%.%')->get(['id', 'customer_name', 'photo_urls']) as $r) {
            foreach (self::extract($r->photo_urls) as $p) {
                $this->also($p, 'Opinión de servicio', $r->id, $r->customer_name, 'Fotos');
            }
        }
        foreach ([['category_sections', 'product_categories', 'category_id', 'Categoría', fn ($id) => route('admin.categories.live-editor', $id)],
            ['collection_sections', 'collections', 'collection_id', 'Colección', fn ($id) => route('admin.collections.live-editor', $id)],
            ['service_sections', 'service_pages', 'service_page_id', 'Página de servicio', $svc]] as [$table, $owner, $fk, $kind, $url]) {
            foreach (DB::table($table . ' as s')->join($owner . ' as o', 'o.id', '=', 's.' . $fk)->where('s.config', 'like', '%.%')->get(['s.config', 'o.id', 'o.name']) as $s) {
                foreach (self::extract($s->config) as $p) {
                    $this->also($p, $kind, $s->id, $s->name, 'Bloque del editor en vivo', $url($s->id));
                }
            }
        }

        $dups = [];
        foreach (ImageDuplicateGroup::where('status', 'pending')->with('images:id,group_id,image_url')->get() as $g) {
            $paths = $g->images->map(fn ($i) => self::norm($i->image_url))->unique()->values()->all();
            // Si de un grupo ya solo queda una imagen, no hay nada repetido.
            $paths = array_values(array_filter($paths, fn ($p) => isset($this->rows[$p]) || isset($this->other[$p])));
            foreach (count($paths) > 1 ? $paths : [] as $p) {
                $dups[$p] = ['group' => $g->id, 'paths' => $paths];
            }
        }

        $byId = [];
        foreach ($this->rows as $k => $r) {
            foreach ($this->other[$k] ?? [] as $u) {
                $r['uses'][] = $u;
            }
            $r['path'] = $k;
            $r['used'] = count(array_unique(array_column($r['uses'], 'key')));
            $r['dup'] = $dups[$k] ?? null;
            $byId[$r['id']] = $r;
        }
        uasort($byId, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']) ?: $b['id'] <=> $a['id']);
        $this->rows = $byId;
    }

    private function row(string $k, int $type, int $id, string $raw, string $src, ?string $date): void
    {
        if (! isset($this->rows[$k]) || $type === 0) {
            $this->rows[$k] = ($type === 0 ? [] : ($this->rows[$k] ?? [])) + [
                'id' => $type * self::TYPE_ID + $id, 'name' => rawurldecode(basename($k)), 'who' => '—', 'date' => $date, 'gallery_ids' => [], 'srcs' => [], 'uses' => [],
                'img' => preg_match('~^https?://~i', $raw) ? $raw : (string) UploadPath::url($k), 'alt' => '', 'sku' => '',
            ];
        }
        $this->rows[$k]['srcs'][$src] = self::ORIGINS[$src];
    }

    private function use(?string $raw, int $type, int $id, ?string $src, string $kind, $entity, ?string $name, string $field, ?string $date, array $x = []): void
    {
        $k = self::norm($raw);
        if ($k === '') {
            return;
        }
        if ($src === null) {
            // Producto en la papelera: no agrega fila, pero si se restaura necesita su foto.
            $this->also($raw, $kind, $entity, $name, $field, $x['url'] ?? null);

            return;
        }
        $this->row($k, $type, $id, trim((string) $raw), $src, $date);
        $r = &$this->rows[$k];
        $r['uses'][] = ['key' => $kind . ':' . $entity, 'kind' => $kind, 'name' => $name ?: '—', 'field' => $field, 'pos' => $x['pos'] ?? '—', 'url' => $x['url'] ?? null];
        if ($r['alt'] === '' && trim((string) ($x['alt'] ?? '')) !== '') {
            $r['alt'] = trim((string) $x['alt']);
        }
        if (! empty($x['sku'])) {
            $r['sku'] .= ' ' . $x['sku'];
        }
    }

    private function also(?string $raw, string $kind, $entity, ?string $name, string $field, ?string $url = null): void
    {
        $k = self::norm($raw);
        if ($k !== '') {
            $this->other[$k][] = ['key' => $kind . ':' . $entity, 'kind' => $kind, 'name' => $name ?: '—', 'field' => $field, 'pos' => '—', 'url' => $url];
        }
    }
}
