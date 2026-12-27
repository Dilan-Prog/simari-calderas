<?php

namespace App\Http\Controllers\Backend\SeoV2;

use App\Http\Controllers\Frontend\SitemapController;
use App\Models\Redirect;
use App\Models\SystemLog;
use App\Support\ActivityContext;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use App\Support\Seo\GlobalSeo;
use App\Support\Seo\RobotsTxt;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Los siete ajustes de SEO Global: lista fija, con su estado calculado de lo que el sitio publica de verdad
 * (lo guardado aquí más lo que el sitio ya trae escrito). También su historial, en Auditoría (system_logs).
 */
class SeoItems
{
    public const ENTITY = 'seo_global';

    public const GROUPS = [
        'meta' => ['Metadatos', 'brand'], 'index' => ['Indexación', 'info'], 'redir' => ['Redirecciones', 'warn'],
        'schema' => ['Datos estructurados', 'ok'], 'verif' => ['Verificación', 'neu'],
    ];

    /** id => [nombre, grupo, alcance, descripción, pestaña de la ficha] */
    public const ITEMS = [
        1 => ['Metadatos por defecto', 'meta', 'Todo el sitio', 'Plantilla de título, separador, dominio canónico y meta descripción de respaldo', 'metadatos'],
        2 => ['Indexación y robots.txt', 'index', 'Todo el sitio', 'Qué rutas rastrean los buscadores y si se indexan las URLs con filtros', 'indexacion'],
        3 => ['Sitemap XML', 'index', 'Productos, categorías, colecciones, servicios y blog', 'Sitemap que genera el sitio y cuántas URLs incluye', 'indexacion'],
        4 => ['Redirecciones 301', 'redir', 'URLs antiguas', 'Redirecciones manuales además de las de cambio de slug', 'redirecciones'],
        5 => ['Datos estructurados de la empresa', 'schema', 'Todo el sitio', 'Organization / LocalBusiness: razón social, teléfono y dirección', 'schema'],
        6 => ['Redes sociales (Open Graph)', 'meta', 'Todo el sitio', 'Imagen por defecto al compartir en WhatsApp y Facebook', 'metadatos'],
        7 => ['Verificación de buscadores', 'verif', 'Encabezado del sitio', 'Google Search Console y Bing Webmaster Tools', 'verificacion'],
    ];

    /** campo => [ajuste al que pertenece, cómo se cuenta en el historial] */
    public const FIELDS = [
        'title_template' => [1, 'la plantilla de título'], 'title_separator' => [1, 'el separador'], 'canonical_domain' => [1, 'el dominio canónico'],
        'default_description' => [1, 'la meta descripción de respaldo'], 'og_image' => [6, 'la imagen Open Graph'],
        'robots_txt' => [2, 'robots.txt'], 'noindex_filters' => [2, 'la indexación de URLs con filtros'],
        'org_legal_name' => [5, 'la razón social'], 'org_phone' => [5, 'el teléfono'], 'org_address' => [5, 'la dirección'],
        'org_publish_contact' => [5, 'el permiso de publicar teléfono y dirección'],
        'google_verification' => [7, 'el código de Google'], 'bing_verification' => [7, 'el código de Bing'],
    ];

    /** @return array{0: bool, 1: int, 2: string} [configurado, elementos, detalle] */
    public static function state(int $id): array
    {
        $has = fn (string $k) => GlobalSeo::get($k) !== '';

        switch ($id) {
            case 1:
                $missing = array_keys(array_filter([
                    'plantilla de título' => ! $has('title_template'), 'meta descripción de respaldo' => ! $has('default_description'), 'dominio canónico' => ! $has('canonical_domain'),
                ]));

                return [! $missing, 4, $missing ? 'Falta: ' . implode(', ', $missing) . ' (se usa lo que trae el sitio)' : 'Completo'];
            case 2:
                $rules = count(array_filter(explode("\n", RobotsTxt::normalize(RobotsTxt::current())), fn ($l) => $l !== '' && ! str_starts_with($l, '#')));
                $problem = RobotsTxt::problem(RobotsTxt::current());

                return [$problem === null, $rules, $problem ?? ($has('robots_txt') ? 'robots.txt propio' : 'robots.txt original del sitio') . ' · filtros ' . (GlobalSeo::noindexFilters() ? 'sin indexar' : 'indexados')];
            case 3:
                $n = array_sum(array_column(self::sitemap(), 1));

                return [$n > 0, $n, '/sitemap.xml con ' . number_format($n) . ' URLs'];
            case 4:
                $n = Redirect::count();

                return [$n > 0, $n, $n ? number_format($n) . ($n === 1 ? ' activa' : ' activas') : 'Ninguna todavía'];
            case 5:
                $contact = GlobalSeo::get('org_publish_contact') === '1';
                $n = 1 + ($contact && $has('org_phone') ? 1 : 0) + ($contact && $has('org_address') ? 1 : 0);

                return [true, $n, $n === 3 ? 'LocalBusiness con teléfono y dirección' : 'Organization' . ($contact ? '' : '; teléfono y dirección sin publicar')];
            case 6:
                $file = is_file(public_path(GlobalSeo::DEFAULT_OG_IMAGE));

                return [$has('og_image') || $file, 1, $has('og_image') ? 'Imagen propia' : ($file ? 'Imagen original del sitio' : 'La imagen original (' . GlobalSeo::DEFAULT_OG_IMAGE . ') no existe en el servidor')];
            default:
                return [$has('bing_verification'), 1 + ($has('bing_verification') ? 1 : 0), 'Google: ' . ($has('google_verification') ? 'configurado' : 'el código que trae el sitio') . ' · Bing: ' . ($has('bing_verification') ? 'configurado' : 'falta')];
        }
    }

    public static function rows(): Collection
    {
        $dates = SystemLog::where('entity_type', self::ENTITY)->selectRaw('entity_id, action, MAX(performed_at) as at')->groupBy('entity_id', 'action')->get()
            ->mapWithKeys(fn ($r) => [$r->entity_id . '.' . $r->action => (string) $r->at]);
        $canEdit = Grid::can('settings', 'edit');

        return collect(self::ITEMS)->map(function (array $it, int $id) use ($dates, $canEdit) {
            [$ok, $count, $detail] = self::state($id);
            $show = route('admin.seo-v2.show', $id);
            $changed = $dates[$id . '.updated'] ?? '';
            $reviewed = $dates[$id . '.reviewed'] ?? '';
            $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
            if ($canEdit) {
                $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
                $menu[] = ['id' => 'review', 'label' => 'Marcar como revisado', 'action' => 'bulk', 'bulk' => 'review'];
            }
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'rich', 'label' => 'Probar en Google (Rich Results)', 'url' => self::richResultsUrl(), 'blank' => true];
            $menu[] = ['id' => 'robots', 'label' => 'Ver robots.txt publicado', 'url' => url('/robots.txt'), 'blank' => true];

            return [
                'id' => $id, 'name' => $it[0], 'sku' => $it[0], 'grp' => $it[1], 'grp_label' => self::GROUPS[$it[1]][0], 'grp_tone' => self::GROUPS[$it[1]][1],
                'scope' => $it[2], 'desc' => $it[3], 'items' => $count, 'detail' => $detail,
                'est' => $ok ? 'ok' : 'pend', 'est_label' => $ok ? 'Configurado' : 'Pendiente', 'est_tone' => $ok ? 'ok' : 'warn',
                'changed' => $changed ? SapDate::dt($changed) : '—', 'changed_sort' => $changed,
                'reviewed' => $reviewed ? SapDate::dt($reviewed) : '—', 'reviewed_sort' => $reviewed,
                'url' => $show, 'menu' => $menu, '_search' => implode(' ', [$it[0], $it[2], $it[3], $detail]),
            ];
        })->values();
    }

    public static function richResultsUrl(): string
    {
        return 'https://search.google.com/test/rich-results?url=' . rawurlencode(GlobalSeo::get('canonical_domain') ?: url('/'));
    }

    /** Contenido real de /sitemap.xml por tipo de página: [[tipo, URLs], …]. */
    public static function sitemap(): array
    {
        $types = ['producto' => 'Productos', 'catalogo' => 'Catálogo y categorías', 'coleccion' => 'Colecciones', 'servicios' => 'Servicios', 'blog' => 'Blog'];
        $n = array_fill_keys([...array_values($types), 'Páginas fijas'], 0);
        foreach (SitemapController::build()->getTags() as $tag) {
            $first = explode('/', trim((string) parse_url($tag->url, PHP_URL_PATH), '/'))[0];
            $n[$types[$first] ?? 'Páginas fijas']++;
        }

        return array_map(null, array_keys($n), array_values($n));
    }

    // ── Historial ─────────────────────────────────────────────────────────────

    public static function log(int $item, string $action, string $what, ?array $old = null, ?array $new = null): void
    {
        SystemLog::create([
            'entity_type' => self::ENTITY, 'entity_id' => $item, 'action' => $action, 'source' => ActivityContext::source(), 'batch_id' => ActivityContext::batchId(),
            'description' => $what, 'old_value' => $old, 'new_value' => $new, 'performed_by_user_id' => auth()->id(), 'performed_at' => now(),
            'ip_address' => request()?->ip(), 'user_agent' => request()?->userAgent(),
        ]);
    }

    /** Qué cambió, con el valor de antes y el nuevo (robots.txt solo dice que cambió: es largo). */
    public static function describe(string $field, string $old, string $new): string
    {
        $what = 'Cambió ' . self::FIELDS[$field][1];
        if ($field === 'robots_txt') {
            return $new === '' ? 'Volvió al robots.txt original' : $what;
        }
        if (in_array($field, ['noindex_filters', 'org_publish_contact'], true)) {
            $on = $field === 'noindex_filters' ? $new !== '0' : $new === '1';

            return $what . ': ' . ($field === 'noindex_filters' ? ($on ? 'no se indexan' : 'se indexan') : ($on ? 'se publican' : 'no se publican'));
        }
        $q = fn (string $v) => $v === '' ? 'el valor del sitio' : '«' . Str::limit($v, 90) . '»';

        return $what . ': antes ' . $q($old) . ', ahora ' . $q($new);
    }

    public static function history(): array
    {
        return SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', self::ENTITY)->orderByDesc('id')->limit(100)->get()
            ->map(fn (SystemLog $l) => [SapDate::dt($l->performed_at), Grid::userName($l->performedBy) ?: 'Sistema', $l->description, $l->action === 'reviewed' ? '#15803d' : '#2563eb'])->all();
    }
}
