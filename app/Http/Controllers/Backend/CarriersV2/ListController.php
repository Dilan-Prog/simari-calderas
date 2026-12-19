<?php

namespace App\Http\Controllers\Backend\CarriersV2;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Pickup;
use App\Models\Shipment;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Paqueterías v2 — Vista general «Índice de paqueterías» (Logistica-carriers.dc.html): catálogo de transportistas
 * (tabla carriers, modelo Delivery) en hoja ALV con filtros (Buscar, Estado, URL de rastreo), variantes (Estándar,
 * Activas, Sin rastreo), lote (Activar, Desactivar, Eliminar) y menú de fila (Ver envíos, Probar URL de rastreo,
 * Abrir sitio web). Sin importar ni exportar (como el diseño).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'carriers-v2';

    public const SAMPLE_GUIA = '4471992031';

    public function index(Request $request)
    {
        $base = url('/admin/paqueterias-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Paqueterías',
            'noun' => ['one' => 'paquetería', 'many' => 'paqueterías'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre, código o teléfono…'],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todas', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
                ['key' => 'track', 'label' => 'URL de rastreo', 'all' => 'Todas', 'options' => [['value' => 'con', 'label' => 'Con rastreo'], ['value' => 'sin', 'label' => 'Sin rastreo']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las paqueterías', 'query' => new \stdClass()],
                ['slug' => 'activas', 'name' => 'Activas', 'desc' => 'Se pueden elegir en envíos', 'query' => ['est' => 'on']],
                ['slug' => 'sin-rastreo', 'name' => 'Sin rastreo', 'desc' => 'Falta la URL de rastreo', 'query' => ['track' => 'sin']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['carriers', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['carriers', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['carriers', 'delete']],
            ],
            'emptyText' => 'Aún no hay paqueterías. Agrega la primera con «Nueva paquetería».',
            'urls' => [
                'data' => route('admin.carriers-v2.data'),
                'layouts' => route('admin.carriers-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.carriers-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.carriers-v2.bulk'),
                'deps' => route('admin.carriers-v2.dependencies'),
                'destroy' => route('admin.carriers-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'Paqueterías',
            'index' => 'Índice de paqueterías',
            'subtitle' => 'Transportistas para envíos y recolecciones: código, colores de la insignia y URL de rastreo.',
            'classic' => route('admin.deliveries.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva paquetería', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['carriers', 'create'], 'href' => route('admin.carriers-v2.create'), 'tooltip' => 'Nueva paquetería'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['carriers', 'edit'], 'tooltip' => 'Editar la paquetería'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['carriers', 'create'], 'tooltip' => 'Nueva paquetería a partir de la seleccionada'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['carriers', 'delete'], 'tooltip' => 'Eliminar (no si tiene envíos; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre, código o teléfono'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $canEdit = Grid::can('carriers', 'edit');
        $canDelete = Grid::can('carriers', 'delete');
        $picks = self::pickupCounts();
        $ships = self::shipmentCounts();
        $rows = Delivery::query()->orderBy('name')->get()
            ->map(fn ($c) => self::row($c, (int) ($picks[$c->id] ?? 0), $canEdit, $canDelete, (int) ($ships[$c->id] ?? 0)));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'initials' => 'initials', 'name' => 'name', 'code' => 'code', 'phone' => 'phone', 'meta' => 'meta',
            'track' => 'track_label', 'ships' => 'ships', 'picks' => 'picks', 'state' => 'state_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activas', 'value' => (string) $rows->where('is_active', true)->count()], ['label' => 'Envíos', 'value' => number_format($rows->sum('ships'))]],
        ]);
    }

    /** Lote Activar / Desactivar: {action, ids}. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (Delivery::whereIn('id', $data['ids'])->get() as $c) {
            if ((bool) $c->is_active !== $on) {
                $c->update(['is_active' => $on]);
                $n++;
            }
        }
        $total = count($data['ids']);

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $total === 1
                ? ($on ? 'Paquetería activada.' : 'Paquetería desactivada: ya no aparece al crear envíos ni recolecciones.')
                : $n . ' ' . ($n === 1 ? 'paquetería' : 'paqueterías') . ($on ? ' activadas.' : ' desactivadas.') . ($n < $total ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    public static function shipmentCounts(): array
    {
        return Shipment::whereNotNull('carrier_id')->selectRaw('carrier_id, count(*) as c')->groupBy('carrier_id')->pluck('c', 'carrier_id')->all();
    }

    /** Recolecciones por paquetería (pickups.carrier_id no tiene llave foránea). */
    public static function pickupCounts(): array
    {
        return Pickup::whereNotNull('carrier_id')->selectRaw('carrier_id, count(*) as c')->groupBy('carrier_id')->pluck('c', 'carrier_id')->all();
    }

    public static function trackSample(?string $template): ?string
    {
        $t = trim((string) $template);
        if ($t === '') {
            return null;
        }

        return str_contains($t, '{guia}') ? str_replace('{guia}', self::SAMPLE_GUIA, $t) : $t . self::SAMPLE_GUIA;
    }

    public static function row(Delivery $c, int $picks, bool $canEdit, bool $canDelete, int $ships = 0): array
    {
        $show = route('admin.carriers-v2.show', $c->id);
        $track = self::trackSample($c->tracking_url_template);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($canEdit) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.carriers-v2.create', ['copy' => $c->id])];
        }
        $menu[] = ['id' => 'ships', 'label' => 'Ver envíos de la paquetería', 'url' => route('admin.shipments-v2.index', ['car' => $c->id])];
        $menu[] = ['id' => 'track', 'label' => 'Probar URL de rastreo', 'url' => $track, 'blank' => true, 'disabled' => $track ? null : 'Sin URL de rastreo'];
        $menu[] = ['id' => 'web', 'label' => 'Abrir sitio web', 'url' => $c->website ?: null, 'blank' => true, 'disabled' => $c->website ? null : 'Sin sitio web'];
        if ($canEdit) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $c->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.carriers-v2.bulk'),
                'body' => ['action' => $c->is_active ? 'deactivate' : 'activate', 'ids' => [$c->id]]];
        }
        if ($canDelete) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $c->id,
            'name' => $c->name,
            'sku' => $c->code,
            'initials' => $c->initials ?: mb_strtoupper(mb_substr($c->name, 0, 2)),
            'bg_color' => $c->bg_color ?: '#f0f1f3',
            'text_color' => $c->text_color ?: '#374151',
            'code' => $c->code,
            'phone' => (string) $c->phone,
            'meta' => (string) $c->meta_line,
            'website' => (string) $c->website,
            'track' => $c->tracking_url_template ? 'con' : 'sin',
            'track_label' => $c->tracking_url_template ? 'Con rastreo' : 'Sin rastreo',
            'track_tone' => $c->tracking_url_template ? 'ok' : 'warn',
            'is_active' => (bool) $c->is_active,
            'state' => $c->is_active ? 'on' : 'off',
            'state_label' => $c->is_active ? 'Activa' : 'Inactiva',
            'state_tone' => $c->is_active ? 'ok' : 'neu',
            'ships' => $ships,
            'picks' => $picks,
            'url' => $show,
            'row_class' => $c->is_active ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_search' => implode(' ', [$c->name, $c->code, $c->phone]),
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'track']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, $f['q'] ?? '');
        if (($f['est'] ?? '') === 'on' || ($f['est'] ?? '') === 'off') {
            $rows = $rows->where('is_active', $f['est'] === 'on');
        }
        if (in_array($f['track'] ?? '', ['con', 'sin'], true)) {
            $rows = $rows->where('track', $f['track']);
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'initials', 'label' => 'Insignia', 'type' => 'text', 'width' => 80, 'render' => 'badge', 'sortable' => false],
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 200, 'bold' => true],
            ['key' => 'code', 'label' => 'Código', 'type' => 'text', 'width' => 140, 'mono' => true],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'text', 'width' => 130, 'mono' => true],
            ['key' => 'meta', 'label' => 'Línea descriptiva', 'type' => 'text', 'width' => 260, 'visible' => false, 'titleKey' => 'meta'],
            ['key' => 'track', 'label' => 'Rastreo', 'type' => 'enum', 'width' => 130, 'render' => 'pill', 'options' => [['value' => 'con', 'label' => 'Con rastreo'], ['value' => 'sin', 'label' => 'Sin rastreo']]],
            ['key' => 'state', 'label' => 'Estado', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
            ['key' => 'ships', 'label' => 'Envíos', 'type' => 'int', 'width' => 90],
            ['key' => 'picks', 'label' => 'Recolecciones', 'type' => 'int', 'width' => 110, 'visible' => false],
        ]);
    }
}
