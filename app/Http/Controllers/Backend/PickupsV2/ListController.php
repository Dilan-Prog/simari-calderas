<?php

namespace App\Http\Controllers\Backend\PickupsV2;

use App\Http\Controllers\Controller;
use App\Models\Pickup;
use App\Services\PickupService;
use App\Support\LogisticsV2\Grid;
use App\Support\PickupStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Recolecciones v2 — Vista general «Índice de recolecciones» (Logistica-pickups.dc.html, pantalla listado): hoja ALV
 * de solo lectura con indicadores, filtros (Buscar, Estatus, Tipo, Chofer, Fecha), variantes (Estándar, Ruta del día,
 * Con incidencia, Sin chofer), lote (Asignar chofer, Cambiar estatus, Imprimir ruta del día, Eliminar) y menú de fila.
 * Cambiar estatus usa PickupService::changeStatus (mismas transiciones y bitácora que el clásico).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'pickups-v2';

    public function index(Request $request)
    {
        $base = url('/admin/recolecciones-v2');
        $drivers = PickupCatalog::driverOptions();
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Recolecciones',
            'noun' => ['one' => 'recolección', 'many' => 'recolecciones'],
            'keyCol' => 'number',
            'columns' => self::columns($drivers),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Folio, contacto o dirección…'],
                ['key' => 'est', 'label' => 'Estatus', 'all' => 'Todas', 'options' => array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], PickupCatalog::statusOptions())],
                ['key' => 'type', 'label' => 'Tipo', 'all' => 'Todos los tipos', 'options' => PickupCatalog::typeOptions()],
                ['key' => 'drv', 'label' => 'Chofer', 'all' => 'Todos los choferes', 'options' => array_merge($drivers, [['value' => 'none', 'label' => 'Sin chofer']])],
                ['key' => 'd', 'label' => 'Fecha', 'all' => 'Cualquier fecha', 'options' => [['value' => 'hoy', 'label' => 'Hoy'], ['value' => 'semana', 'label' => 'Esta semana'], ['value' => 'mes', 'label' => 'Este mes']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las recolecciones', 'query' => new \stdClass()],
                ['slug' => 'ruta', 'name' => 'Ruta del día', 'desc' => 'Programadas para hoy', 'query' => ['d' => 'hoy']],
                ['slug' => 'incidencia', 'name' => 'Con incidencia', 'desc' => 'Estatus incidencia', 'query' => ['est' => 'incidencia']],
                ['slug' => 'sin-chofer', 'name' => 'Sin chofer', 'desc' => 'Faltan por asignar', 'query' => ['drv' => 'none']],
            ],
            'kpis' => PickupCatalog::kpis(),
            'bulk' => [
                ['id' => 'driver', 'label' => 'Asignar chofer', 'kind' => 'driver', 'permission' => ['pickups', 'edit'], 'title' => 'Asignar chofer a las recolecciones abiertas marcadas'],
                ['id' => 'status', 'label' => 'Cambiar estatus', 'kind' => 'status', 'permission' => ['pickups', 'edit'], 'title' => 'Cambiar estatus (p. ej. programada → en ruta)'],
                ['id' => 'route', 'label' => 'Imprimir ruta del día', 'kind' => 'link', 'url' => route('admin.pickups.route'), 'title' => 'Ruta del día agrupada por chofer y paquetería'],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['pickups', 'delete']],
            ],
            'status' => [
                'options' => array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], PickupCatalog::statusOptions()),
                'motivos' => null,
                'requireNote' => ['incidencia'], 'requireMotivo' => [],
                'noteLabel' => 'Nota (obligatoria para incidencia)',
            ],
            'driver' => ['options' => $drivers],
            'emptyText' => 'Aún no hay recolecciones. Prográmalas con «Nueva recolección».',
            'urls' => [
                'data' => route('admin.pickups-v2.data'),
                'layouts' => route('admin.pickups-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'status' => route('admin.pickups-v2.status'),
                'bulk' => route('admin.pickups-v2.bulk'),
                'deps' => route('admin.pickups-v2.dependencies'),
                'destroy' => route('admin.pickups-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => PickupCatalog::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'Recolecciones',
            'index' => 'Índice de recolecciones',
            'subtitle' => 'Recolecciones con proveedores y clientes: chofer o paquetería, ruta del día, evidencia y firma.',
            'classic' => route('admin.pickups.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva recolección', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['pickups', 'create'], 'href' => route('admin.pickups-v2.create'), 'tooltip' => 'Programar una recolección'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['pickups', 'edit'], 'tooltip' => 'Editar (solo recolecciones abiertas)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['pickups', 'delete'], 'tooltip' => 'Eliminar (solo programadas o canceladas; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio, contacto o dirección'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $canEdit = Grid::can('pickups', 'edit');
        $canDelete = Grid::can('pickups', 'delete');
        $rows = Pickup::with(['customer', 'supplier', 'driver', 'carrier', 'items'])->withCount('evidences')
            ->orderByRaw('scheduled_date is null')->orderByDesc('scheduled_date')->orderByDesc('id')->get()
            ->map(fn ($p) => PickupCatalog::row($p, $canEdit, $canDelete));
        $rows = PickupCatalog::filter($rows, PickupCatalog::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(PickupCatalog::driverOptions()), $request);
        $rows = Grid::sort($rows, $request, [
            'number' => 'number', 'type' => 'type_label', 'what' => 'what', 'scheduled' => '_date', 'crew' => 'crew',
            'evidence' => 'evidence', 'status' => 'status_label', 'address' => 'address', 'items' => 'items',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Partidas', 'value' => number_format($rows->sum('items'))], ['label' => 'Fotos', 'value' => number_format($rows->sum('evidence'))]],
            'kpis' => PickupCatalog::kpis(),
        ]);
    }

    /** «Cambiar estatus» (lote, menú de fila y ficha): {ids, status, note}. Salta las que no admiten la transición. */
    public function status(Request $request, PickupService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(array_keys(PickupStatus::META))],
            'note' => [Rule::requiredIf($request->input('status') === 'incidencia'), 'nullable', 'string', 'max:2000'],
        ], [
            'status.in' => 'El estatus no es válido.',
            'note.required' => 'Para marcar incidencia escribe la nota de lo que pasó.',
        ]);

        $done = [];
        $skipped = [];
        foreach (Pickup::whereIn('id', $data['ids'])->get() as $p) {
            try {
                $service->changeStatus($p, $data['status'], $data['note'] ?? null, auth()->id());
                $done[] = $p->id;
            } catch (InvalidArgumentException $e) {
                $skipped[] = ['id' => $p->id, 'label' => $p->number, 'reason' => 'No se puede pasar de «' . PickupStatus::label($p->status) . '» a «' . PickupStatus::label($data['status']) . '».'];
            }
        }
        if (! $done && count($data['ids']) === 1 && $skipped) {
            return response()->json(['message' => $skipped[0]['reason'], 'errors' => ['status' => [$skipped[0]['reason']]]], 422);
        }
        $label = PickupStatus::label($data['status']);
        $msg = count($done) === 1 && ! $skipped
            ? 'Estatus actualizado a «' . $label . '».'
            : count($done) . ' ' . (count($done) === 1 ? 'recolección pasó' : 'recolecciones pasaron') . ' a «' . $label . '»' . ($skipped ? '; ' . count($skipped) . ' no admiten ese estatus' : '') . '.';

        return response()->json(['ok' => true, 'done' => $done, 'skipped' => $skipped, 'message' => $msg]);
    }

    /** Lote «Asignar chofer»: {action: driver, ids, driver_user_id}. Solo recolecciones abiertas. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['driver'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'driver_user_id' => ['nullable', 'exists:users,id'],
        ], ['action.in' => 'Acción en lote no válida.', 'driver_user_id.exists' => 'El chofer ya no existe.']);

        $done = [];
        $skipped = [];
        foreach (Pickup::whereIn('id', $data['ids'])->get() as $p) {
            if (! PickupStatus::isOpen($p->status)) {
                $skipped[] = ['id' => $p->id, 'label' => $p->number, 'reason' => 'Recolección cerrada'];
                continue;
            }
            $p->update(['driver_user_id' => $data['driver_user_id'] ?? null]);
            $done[] = $p->id;
        }
        $n = count($done);

        return response()->json([
            'ok' => true, 'done' => $done, 'skipped' => $skipped,
            'message' => ($data['driver_user_id'] ?? null ? 'Chofer asignado a ' : 'Chofer quitado de ') . $n . ' ' . ($n === 1 ? 'recolección' : 'recolecciones') . ($skipped ? '; ' . count($skipped) . ' cerradas no cambian' : '') . '.',
        ]);
    }

    public static function columns(array $drivers): array
    {
        return Grid::columns([
            ['key' => 'number', 'label' => 'Folio', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 140, 'mono' => true, 'bold' => true],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'width' => 110, 'labelKey' => 'type_label', 'options' => PickupCatalog::typeOptions()],
            ['key' => 'what', 'label' => 'Qué se recolecta', 'type' => 'text', 'width' => 320, 'titleKey' => 'what'],
            ['key' => 'scheduled', 'label' => 'Programada', 'type' => 'text', 'width' => 180, 'mono' => true],
            ['key' => 'crew', 'label' => 'Chofer / paquetería', 'type' => 'text', 'width' => 160],
            ['key' => 'evidence', 'label' => 'Evidencia', 'type' => 'int', 'width' => 100, 'render' => 'pill', 'dot' => false],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'options' => PickupCatalog::statusOptions()],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'text', 'width' => 260, 'visible' => false, 'titleKey' => 'address'],
            ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text', 'width' => 200, 'visible' => false],
            ['key' => 'items', 'label' => 'Partidas', 'type' => 'int', 'width' => 80, 'visible' => false, 'sum' => true],
        ]);
    }
}
