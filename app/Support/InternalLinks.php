<?php

namespace App\Support;

use App\Services\Catalog\CatalogCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaces internos que apuntan a una URL del sitio (p. ej. /coleccion/vieja).
 *
 * Al cambiar un slug, la URL vieja queda con un 301 pero los enlaces guardados
 * en menús, secciones, descripciones, SEO, etc. siguen apuntando a ella.
 * find() los cuenta y lista; replace() los reescribe a la URL nueva.
 *
 * Coincide con el path relativo (/coleccion/vieja) y con el absoluto del
 * dominio del sitio (https://equitermindustries.com.mx/coleccion/vieja, con o
 * sin www, y el host de APP_URL), también en su forma JSON escapada
 * (\/coleccion\/vieja). Solo slugs completos: /coleccion/vieja-extra, o el
 * mismo path en otro dominio, NO coinciden. Lo que siga al slug (/, ?, #)
 * se conserva.
 *
 * Escribe con el query builder (sin eventos de modelo), igual que
 * CanonicalUrls::syncDependents.
 */
class InternalLinks
{
    /** Dominios del sitio público además del de APP_URL. */
    public const SITE_HOSTS = ['equitermindustries.com.mx'];

    /** Máximo de filas que find() devuelve en 'items' (los conteos son totales). */
    public const MAX_ITEMS = 100;

    /**
     * Tablas/columnas que pueden guardar enlaces internos del sitio público.
     * type = etiqueta visible; name = columna o closure; edit = closure(row) → URL|null.
     */
    protected static function sources(): array
    {
        return [
            ['table' => 'menu_items', 'type' => 'Menú', 'columns' => ['url'], 'name' => 'title',
                'edit' => fn ($r) => self::route('admin.menus.edit', $r->menu_id ?? null)],
            ['table' => 'home_sections', 'type' => 'Sección de página', 'columns' => ['config', 'heading_link'],
                'name' => fn ($r) => ($r->title ?? null) ?: ($r->name ?? null) ?: 'Sección #' . $r->id,
                'edit' => fn ($r) => self::route('admin.home-sections.edit', $r->id)],
            ['table' => 'home_section_slides', 'type' => 'Slide', 'columns' => ['link_url', 'description'], 'name' => 'title',
                'edit' => fn ($r) => self::route('admin.home-sections.edit', $r->home_section_id ?? null)],
            ['table' => 'collections', 'type' => 'Colección', 'columns' => ['description', 'seo_description', 'faqs'], 'name' => 'name',
                'edit' => fn ($r) => self::route('admin.collections.live-editor', $r->id)],
            ['table' => 'collection_sections', 'type' => 'Sección de colección', 'columns' => ['config'], 'name' => 'title',
                'edit' => fn ($r) => self::route('admin.collections.live-editor', $r->collection_id ?? null)],
            ['table' => 'product_categories', 'type' => 'Categoría', 'columns' => ['description', 'seo_description', 'faqs'], 'name' => 'name',
                'edit' => fn ($r) => self::route('admin.categories.live-editor', $r->id)],
            ['table' => 'category_sections', 'type' => 'Sección de categoría', 'columns' => ['config'], 'name' => 'title',
                'edit' => fn ($r) => self::route('admin.categories.live-editor', $r->category_id ?? null)],
            ['table' => 'brands', 'type' => 'Marca', 'columns' => ['description', 'redirect_url', 'seo_description'], 'name' => 'name',
                'edit' => fn ($r) => self::route('admin.brands.edit', $r->id)],
            ['table' => 'products', 'type' => 'Producto',
                'columns' => ['short_description', 'description', 'warranty_text', 'faqs', 'seo_description', 'og_description', 'canonical_url'],
                'name' => 'name', 'edit' => fn ($r) => self::route('admin.products.edit', $r->id)],
            ['table' => 'service_pages', 'type' => 'Página de servicio',
                'columns' => ['short_description', 'description', 'faqs', 'seo_description', 'canonical_url'], 'name' => 'name',
                'edit' => fn ($r) => self::route('admin.service-pages.live-editor', $r->id)],
            ['table' => 'service_sections', 'type' => 'Sección de servicio', 'columns' => ['config'], 'name' => 'title',
                'edit' => fn ($r) => self::route('admin.service-pages.live-editor', $r->service_page_id ?? null)],
            ['table' => 'blog_posts', 'type' => 'Entrada de blog', 'columns' => ['content', 'excerpt', 'seo_description'], 'name' => 'title',
                'edit' => fn ($r) => null],
            ['table' => 'blog_categories', 'type' => 'Categoría de blog', 'columns' => ['description'], 'name' => 'name',
                'edit' => fn ($r) => null],
            ['table' => 'seo_pages', 'type' => 'SEO de página',
                'columns' => ['canonical_url', 'meta_description', 'og_description', 'schema_json'],
                'name' => fn ($r) => trim(($r->page_type ?? 'página') . ' #' . ($r->entity_id ?? $r->id)),
                'edit' => fn ($r) => null],
            ['table' => 'settings', 'type' => 'Configuración del sitio', 'columns' => ['value'], 'name' => 'key',
                'edit' => fn ($r) => self::route('admin.settings.index')],
            ['table' => 'email_templates', 'type' => 'Plantilla de correo', 'columns' => ['html_body', 'blocks_json'], 'name' => 'name',
                'edit' => fn ($r) => self::route('admin.email-templates.index')],
        ];
    }

    /**
     * Cuenta y lista los enlaces a $oldPath.
     * Devuelve ['path', 'links' (coincidencias), 'pages' (registros), 'items' => [[type,name,links,fields,edit_url]]].
     */
    public static function find(string $oldPath): array
    {
        $oldPath = self::normalize($oldPath);
        $links = 0;
        $pages = 0;
        $items = [];

        foreach (self::matchingRows($oldPath) as [$source, $row, $columns]) {
            $count = 0;
            $fields = [];
            foreach ($columns as $col) {
                $n = self::countIn((string) $row->{$col}, $oldPath);
                if ($n > 0) {
                    $count += $n;
                    $fields[] = $col;
                }
            }
            if ($count === 0) {
                continue;
            }

            $links += $count;
            $pages++;
            if (count($items) < self::MAX_ITEMS) {
                $name = $source['name'];
                $items[] = [
                    'type'     => $source['type'],
                    'table'    => $source['table'],
                    'id'       => $row->id,
                    'name'     => (string) (is_callable($name) ? $name($row) : ($row->{$name} ?? '')) ?: '#' . $row->id,
                    'links'    => $count,
                    'fields'   => $fields,
                    'edit_url' => ($source['edit'])($row),
                ];
            }
        }

        return ['path' => $oldPath, 'links' => $links, 'pages' => $pages, 'items' => $items];
    }

    /**
     * Reescribe los enlaces de $oldPath a $newPath (conserva dominio y lo que
     * siga al slug). Devuelve ['links' => reemplazos, 'pages' => registros actualizados].
     */
    public static function replace(string $oldPath, string $newPath): array
    {
        $oldPath = self::normalize($oldPath);
        $newPath = self::normalize($newPath);

        if ($oldPath === $newPath || $oldPath === '/') {
            return ['links' => 0, 'pages' => 0];
        }

        $links = 0;
        $pages = 0;

        DB::transaction(function () use ($oldPath, $newPath, &$links, &$pages) {
            foreach (self::matchingRows($oldPath) as [$source, $row, $columns]) {
                $changes = [];
                foreach ($columns as $col) {
                    $value = $row->{$col};
                    if ($value === null) {
                        continue;
                    }
                    [$new, $n] = self::replaceIn((string) $value, $oldPath, $newPath);
                    if ($n > 0) {
                        $changes[$col] = $new;
                        $links += $n;
                    }
                }
                if ($changes) {
                    DB::table($source['table'])->where('id', $row->id)->update($changes);
                    $pages++;
                }
            }
        });

        if ($links > 0 && class_exists(CatalogCache::class)) {
            CatalogCache::bump();
        }

        return ['links' => $links, 'pages' => $pages];
    }

    /** Número de enlaces a $path dentro de $text. */
    public static function countIn(string $text, string $path): int
    {
        $total = 0;
        foreach (self::patterns(self::normalize($path)) as $pattern) {
            $total += (int) preg_match_all($pattern, $text);
        }

        return $total;
    }

    /** [texto reescrito, reemplazos] */
    public static function replaceIn(string $text, string $oldPath, string $newPath): array
    {
        $oldPath = self::normalize($oldPath);
        $newPath = self::normalize($newPath);
        $total = 0;

        foreach (self::patterns($oldPath) as $escaped => $pattern) {
            $replacement = $escaped ? str_replace('/', '\\/', $newPath) : $newPath;
            $text = preg_replace_callback($pattern, fn ($m) => ($m[1] ?? '') . $replacement, $text, -1, $n);
            $total += $n;
        }

        return [$text, $total];
    }

    /**
     * Dos patrones (clave = ¿forma JSON escapada?). Grupo 1 = prefijo de
     * dominio del sitio (se conserva) o vacío si es relativo; en relativo,
     * lo anterior no puede ser parte de otro host o path.
     */
    protected static function patterns(string $path): array
    {
        $hosts = self::SITE_HOSTS;
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($appHost) {
            $hosts[] = $appHost;
        }
        $hosts = array_unique(array_map(fn ($h) => preg_replace('/^www\./i', '', strtolower($h)), $hosts));
        $hostAlt = implode('|', array_map(fn ($h) => preg_quote($h, '~'), $hosts));

        $out = [];
        foreach ([false, true] as $escaped) {
            $slash = $escaped ? '\\\\/' : '/';
            $pathRe = implode($slash, array_map(fn ($s) => preg_quote($s, '~'), explode('/', $path)));
            $prefix = '((?i:(?:https?:)?' . $slash . $slash . '(?:www\.)?(?:' . $hostAlt . ')(?::\d+)?))';
            $out[$escaped ? 1 : 0] = '~(?:' . $prefix . '|(?<![\w.\-/\\\\:]))' . $pathRe . '(?![\w\-])~';
        }

        return $out;
    }

    /**
     * Filas candidatas (prefiltro SQL por el último segmento del path; el
     * patrón en PHP decide). Genera [source, row, columnas existentes].
     */
    protected static function matchingRows(string $oldPath): \Generator
    {
        $segments = array_values(array_filter(explode('/', $oldPath), 'strlen'));
        if (!$segments) {
            return;
        }
        $needle = '%' . addcslashes(end($segments), '%_\\') . '%';

        foreach (self::sources() as $source) {
            if (!Schema::hasTable($source['table'])) {
                continue;
            }
            $existing = Schema::getColumnListing($source['table']);
            $columns = array_values(array_intersect($source['columns'], $existing));
            if (!$columns) {
                continue;
            }

            $query = DB::table($source['table'])->where(function ($q) use ($columns, $needle) {
                foreach ($columns as $col) {
                    $q->orWhere($col, 'like', $needle);
                }
            });
            if (in_array('deleted_at', $existing, true)) {
                $query->whereNull('deleted_at');
            }

            foreach ($query->orderBy('id')->get() as $row) {
                yield [$source, $row, $columns];
            }
        }
    }

    protected static function normalize(string $path): string
    {
        $p = parse_url(trim($path), PHP_URL_PATH);

        return '/' . trim(is_string($p) ? $p : $path, '/');
    }

    protected static function route(string $name, $param = null): ?string
    {
        if (!Route::has($name)) {
            return null;
        }
        try {
            return $param === null ? route($name) : route($name, $param);
        } catch (\Throwable) {
            return null;
        }
    }
}
