<?php

namespace App\Http\Controllers\Backend\BrandsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Marcas v2 — «Índice de marcas» (Ecommerce-brands.dc.html, aprobado el 26 dic 2026): hoja ALV con logotipo, filtros
 * (Buscar, Estado, Mostrar en el sitio, ALT del logotipo), variantes, lote (Edición masiva, Rellenar ALT, Activar,
 * Desactivar, Eliminar) y menú de fila (Ver productos de la marca, Ver en el sitio). Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'brands-v2';

    public function index(Request $request)
    {
        $base = url('/admin/marcas-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Marcas',
            'noun' => ['one' => 'marca', 'many' => 'marcas'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre o slug…'],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
                ['key' => 'site', 'label' => 'Mostrar en el sitio', 'all' => 'Todas', 'options' => [['value' => 'si', 'label' => 'Sí, mostrar'], ['value' => 'no', 'label' => 'No, ocultar']]],
                ['key' => 'alt', 'label' => 'ALT del logotipo', 'all' => 'Todas', 'options' => [['value' => 'con', 'label' => 'Con ALT'], ['value' => 'sin', 'label' => 'Sin ALT']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las marcas', 'query' => new \stdClass()],
                ['slug' => 'sin-alt', 'name' => 'Logos sin ALT', 'desc' => 'Falta el texto alternativo del logotipo', 'query' => ['alt' => 'sin']],
                ['slug' => 'ocultas', 'name' => 'Ocultas en el sitio', 'desc' => 'No salen en carruseles ni filtros', 'query' => ['site' => 'no']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'mass-edit', 'label' => 'Edición masiva', 'kind' => 'link', 'url' => route('admin.brands.bulk-edit'), 'permission' => ['brands', 'edit'], 'title' => 'Abrir la tabla editable de marcas'],
                ['id' => 'fill-alt', 'label' => 'Rellenar ALT del logotipo', 'kind' => 'post', 'action' => 'fill-alt', 'permission' => ['brands', 'edit'], 'title' => 'Pone «Logotipo de {marca}» donde hay logotipo sin ALT'],
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['brands', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['brands', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['brands', 'delete']],
            ],
            'emptyText' => 'Aún no hay marcas. Agrega la primera con «Nueva marca».',
            'urls' => [
                'data' => route('admin.brands-v2.data'),
                'layouts' => route('admin.brands-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.brands-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.brands-v2.bulk'),
                'deps' => route('admin.brands-v2.dependencies'),
                'destroy' => route('admin.brands-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Marcas',
            'index' => 'Índice de marcas',
            'subtitle' => 'Fabricantes y marcas que se venden en la tienda; su logotipo aparece en carruseles y en /catalogo.',
            'classic' => route('admin.brands.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva marca', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['brands', 'create'], 'href' => route('admin.brands-v2.create'), 'tooltip' => 'Nueva marca'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['brands', 'edit'], 'tooltip' => 'Editar la marca'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['brands', 'create'], 'tooltip' => 'Nueva marca a partir de la seleccionada (queda inactiva)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['brands', 'delete'], 'tooltip' => 'Eliminar (no si tiene productos; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre o slug'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('brands', 'edit'), 'create' => Grid::can('brands', 'create'), 'delete' => Grid::can('brands', 'delete')];
        $rows = Brand::withCount('products')->orderBy('name')->get()->map(fn ($b) => self::row($b, $can));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'slug' => 'slug', 'desc' => 'desc', 'site' => 'site_label', 'alt' => 'alt_label', 'prods' => 'prods', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activas', 'value' => (string) $rows->where('est', 'on')->count()]],
        ]);
    }

    /** Lote: activar, desactivar o rellenar el ALT vacío de los logotipos ({action, ids}). */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'fill-alt'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $brands = Brand::whereIn('id', $data['ids'])->get();
        $n = 0;

        if ($data['action'] === 'fill-alt') {
            foreach ($brands as $b) {
                if ($b->logo_url && trim((string) $b->logo_alt) === '') {
                    $b->update(['logo_alt' => 'Logotipo de ' . $b->name]);
                    $n++;
                }
            }

            return response()->json(['ok' => true, 'done' => $n, 'message' => $n === 0
                ? 'Nada que rellenar: ya tienen ALT o no tienen logotipo.'
                : 'Se rellenó el ALT de ' . $n . ' ' . ($n === 1 ? 'logotipo.' : 'logotipos.')]);
        }

        $on = $data['action'] === 'activate';
        foreach ($brands as $b) {
            if ((bool) $b->is_active !== $on) {
                $b->update(['is_active' => $on]);
                $n++;
            }
        }
        $total = count($data['ids']);

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $total === 1
                ? ($on ? 'Marca activada.' : 'Marca desactivada: deja de verse en la tienda.')
                : $n . ' ' . ($n === 1 ? 'marca' : 'marcas') . ($on ? ' activadas.' : ' desactivadas.') . ($n < $total ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    /** ¿Se muestra en el sitio? Sin la columna (migración pendiente) todas se muestran. */
    public static function onSite(Brand $b): bool
    {
        return ! Brand::supportsSiteVisibility() || (bool) $b->show_on_site;
    }

    /** Página pública de la marca: su redirección o el catálogo filtrado. */
    public static function publicUrl(Brand $b): string
    {
        $r = trim((string) $b->redirect_url);

        return $r !== '' ? url($r) : route('catalog.index', ['marca' => [$b->id]]);
    }

    public static function initials(?string $name): string
    {
        return mb_strtoupper(mb_substr(trim((string) $name), 0, 2)) ?: '—';
    }

    public static function row(Brand $b, array $can): array
    {
        $show = route('admin.brands-v2.show', $b->id);
        $site = self::onSite($b);
        $alt = trim((string) $b->logo_alt) !== '';
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.brands-v2.create', ['copy' => $b->id])];
        }
        $menu[] = ['id' => '-'];
        $menu[] = ['id' => 'products', 'label' => 'Ver productos de la marca', 'url' => route('admin.products-v2.index', ['brand_id' => $b->id])];
        $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => self::publicUrl($b), 'blank' => true, 'disabled' => $b->is_active ? null : 'Está inactiva: no se ve en la tienda'];
        if ($can['edit']) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $b->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.brands-v2.bulk'),
                'body' => ['action' => $b->is_active ? 'deactivate' : 'activate', 'ids' => [$b->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $b->id,
            'name' => $b->name,
            'sku' => $b->slug,
            'logo' => '',
            'thumb' => $b->logo_url,
            'initials' => self::initials($b->name),
            'slug' => $b->slug,
            'desc' => trim((string) $b->description) ?: '—',
            'site' => $site ? 'si' : 'no',
            'site_label' => $site ? 'Sí, se muestra' : 'No, oculta',
            'site_tone' => $site ? 'ok' : 'neu',
            'alt' => $alt ? 'con' : 'sin',
            'alt_label' => $alt ? 'Con ALT' : 'Sin ALT',
            'alt_tone' => $alt ? 'ok' : 'warn',
            'prods' => (int) $b->products_count,
            'est' => $b->is_active ? 'on' : 'off',
            'est_label' => $b->is_active ? 'Activa' : 'Inactiva',
            'est_tone' => $b->is_active ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => $b->is_active ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_search' => $b->name . ' ' . $b->slug,
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'site', 'alt']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['est', 'site', 'alt'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'logo', 'label' => 'Logo', 'type' => 'text', 'width' => 80, 'render' => 'thumb', 'sortable' => false, 'filterable' => false],
            ['key' => 'name', 'label' => 'Marca', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 190, 'bold' => true],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'width' => 170, 'mono' => true, 'titleKey' => 'slug'],
            ['key' => 'desc', 'label' => 'Descripción', 'type' => 'text', 'width' => 320, 'titleKey' => 'desc'],
            ['key' => 'site', 'label' => 'Sitio web', 'type' => 'enum', 'width' => 130, 'render' => 'pill', 'options' => [['value' => 'si', 'label' => 'Sí, se muestra'], ['value' => 'no', 'label' => 'No, oculta']]],
            ['key' => 'alt', 'label' => 'ALT del logo', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => [['value' => 'con', 'label' => 'Con ALT'], ['value' => 'sin', 'label' => 'Sin ALT']]],
            ['key' => 'prods', 'label' => 'Productos', 'type' => 'int', 'width' => 90, 'visible' => false],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
        ]);
    }
}
