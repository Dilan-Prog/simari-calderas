<?php

namespace App\Http\Controllers\Backend\ShipmentsV2;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\Logistics\ShipmentStatusService;
use App\Support\LogisticsV2\Grid;
use App\Support\ShipmentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Envíos v2 — Vista general «Índice de envíos» (Logistica-shipments.dc.html, pantalla listado): hoja ALV de solo
 * lectura con indicadores, filtros del diseño (Buscar, Estatus, Paquetería, Tipo), variantes, lote (Cambiar estatus,
 * Exportar, Imprimir etiquetas — propuesta —, Eliminar) y menú de fila. «Cambiar estatus» usa las mismas reglas que
 * el listado clásico (ShipmentStatusService).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'shipments-v2';

    public function index(Request $request)
    {
        $canEdit = Grid::can('shipments', 'edit');
        $base = url('/admin/envios-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Envíos',
            'noun' => ['one' => 'envío', 'many' => 'envíos'],
            'keyCol' => 'order',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'canEdit' => $canEdit,
            'canDelete' => Grid::can('shipments', 'delete'),
            'filters' => self::filterDefs(),
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los envíos', 'query' => new \stdClass()],
                ['slug' => 'preparando', 'name' => 'Por preparar', 'desc' => 'Guía generada, en almacén', 'query' => ['est' => 'preparando']],
                ['slug' => 'b2b', 'name' => 'Solo B2B', 'desc' => 'Requisiciones y cotizaciones', 'query' => ['kind' => 'b2b']],
                ['slug' => 'sin-transportista', 'name' => 'Sin transportista', 'desc' => 'Falta asignar paquetería', 'query' => ['car' => 'none']],
            ],
            'kpis' => ShipmentCatalog::kpis(),
            'bulk' => [
                ['id' => 'status', 'label' => 'Cambiar estatus', 'kind' => 'status', 'permission' => ['shipments', 'edit'], 'title' => 'Cambiar estatus: avanza el estatus de la orden si aplica'],
                ['id' => 'export', 'label' => 'Exportar', 'kind' => 'export', 'title' => 'CSV con los envíos marcados'],
                ['id' => 'labels', 'label' => 'Imprimir etiquetas', 'kind' => 'soon'],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['shipments', 'delete']],
            ],
            'status' => [
                'options' => array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], ShipmentCatalog::statusOptions()),
                'motivos' => collect(ShipmentStatus::MOTIVOS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all(),
                'requireMotivo' => ['incidencia'], 'requireNote' => ['incidencia'],
                'noteLabel' => 'Nota interna (obligatoria para incidencia)',
                'hint' => 'Al marcar «Entregado» la orden de tienda también avanza si aplica.',
            ],
            'export' => ExportController::catalog(),
            'emptyText' => 'Aún no hay envíos. Los de tienda se registran desde la orden; los B2B con «Crear».',
            'urls' => [
                'data' => route('admin.shipments-v2.data'),
                'layouts' => route('admin.shipments-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'status' => route('admin.shipments-v2.status'),
                'deps' => route('admin.shipments-v2.dependencies'),
                'destroy' => route('admin.shipments-v2.destroy'),
                'export' => route('admin.shipments-v2.export'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => ShipmentCatalog::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'Envíos',
            'index' => 'Índice de envíos',
            'subtitle' => 'Envíos de órdenes de tienda y requisiciones B2B: paquetería, guía, estatus y entrega estimada.',
            'classic' => route('admin.shipments.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Envío B2B', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['shipments', 'create'], 'href' => route('admin.shipments-v2.create'),
                    'tooltip' => 'Nuevo envío de requisición B2B o cotización (los de tienda se crean desde la orden)'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['shipments', 'edit'], 'tooltip' => 'Editar (selecciona una fila)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['shipments', 'delete'], 'tooltip' => 'Eliminar (solo en preparando o enviado; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio, cliente, guía o correo'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 5, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar: alcance y columnas (CSV)'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = self::filteredRows($request);
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'order' => 'number', 'dest' => 'dest', 'carrier_id' => 'carrier_label', 'guia' => 'guia', 'status' => 'status_label',
            'dates' => '_sent', 'eta' => '_eta', 'bultos' => 'bultos', 'peso' => 'peso', 'costo' => 'costo', 'kind' => 'kind', 'email' => 'email',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [
                ['label' => 'Bultos', 'value' => number_format($rows->sum('bultos'))],
                ['label' => 'Costo', 'value' => Grid::money($rows->sum('costo'))],
            ],
            'kpis' => ShipmentCatalog::kpis(),
        ]);
    }

    /** Filas con los filtros de campo del diseño (también lo usa Exportar «filtrados»). */
    public static function filteredRows(Request $request): Collection
    {
        $canEdit = Grid::can('shipments', 'edit');
        $canDelete = Grid::can('shipments', 'delete');
        $rows = ShipmentCatalog::query()->orderByDesc('id')->get()->map(fn ($s) => ShipmentCatalog::row($s, $canEdit, $canDelete));

        return ShipmentCatalog::filter($rows, ShipmentCatalog::fieldFilters($request));
    }

    /** «Cambiar estatus» (lote, menú de fila y ficha): {ids, status, motivo, note}. Salta los que no admiten la transición. */
    public function status(Request $request, ShipmentStatusService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(array_keys(ShipmentStatus::META))],
            'motivo' => ['nullable', Rule::in(array_keys(ShipmentStatus::MOTIVOS))],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'status.in' => 'El estatus no es válido.',
            'motivo.in' => 'El motivo no es válido.',
        ]);
        if ($data['status'] === 'incidencia') {
            $request->validate(['motivo' => ['required'], 'note' => ['required']], [
                'motivo.required' => 'Para marcar incidencia elige el motivo.',
                'note.required' => 'Describe la incidencia en la nota interna.',
            ]);
        }

        $done = [];
        $skipped = [];
        foreach (Shipment::with(['storeOrder', 'carrier'])->whereIn('id', $data['ids'])->get() as $s) {
            try {
                $service->change($s, $data['status'], $data['motivo'] ?? null, $data['note'] ?? null, auth()->id());
                $done[] = $s->id;
            } catch (InvalidArgumentException $e) {
                $skipped[] = ['id' => $s->id, 'label' => $s->documentNumber() ?: ('ENV-' . $s->id), 'reason' => $e->getMessage()];
            }
        }
        $label = ShipmentCatalog::label($data['status']);
        if (! $done && count($data['ids']) === 1 && $skipped) {
            return response()->json(['message' => $skipped[0]['reason'], 'errors' => ['status' => [$skipped[0]['reason']]]], 422);
        }
        $msg = count($done) === 1 && ! $skipped
            ? 'Estatus actualizado a «' . $label . '».'
            : count($done) . ' ' . (count($done) === 1 ? 'envío pasó' : 'envíos pasaron') . ' a «' . $label . '»' . ($skipped ? '; ' . count($skipped) . ' no admiten ese estatus' : '') . '.';

        return response()->json(['ok' => true, 'done' => $done, 'skipped' => $skipped, 'message' => $msg]);
    }

    public static function columns(): array
    {
        $carriers = ShipmentCatalog::carrierOptions();
        $carriers[] = ['value' => 'none', 'label' => 'Sin transportista'];

        return Grid::columns([
            ['key' => 'order', 'label' => 'Orden', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 170, 'mono' => true, 'bold' => true],
            ['key' => 'dest', 'label' => 'Cliente / destino', 'type' => 'text', 'width' => 300, 'titleKey' => 'dest'],
            ['key' => 'carrier_id', 'label' => 'Transportista', 'type' => 'enum', 'width' => 140, 'labelKey' => 'carrier_label', 'options' => $carriers],
            ['key' => 'guia', 'label' => 'Guía', 'type' => 'text', 'width' => 150, 'mono' => true],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'options' => ShipmentCatalog::statusOptions()],
            ['key' => 'dates', 'label' => 'Enviado / ETA', 'type' => 'text', 'width' => 180, 'mono' => true],
            ['key' => 'kind', 'label' => 'Tipo', 'type' => 'enum', 'width' => 80, 'visible' => false, 'labelKey' => 'kind_label',
                'options' => [['value' => 'tienda', 'label' => 'Tienda'], ['value' => 'b2b', 'label' => 'B2B']]],
            ['key' => 'bultos', 'label' => 'Bultos', 'type' => 'int', 'width' => 70, 'visible' => false, 'sum' => true],
            ['key' => 'peso', 'label' => 'Peso (kg)', 'type' => 'int', 'width' => 80, 'visible' => false],
            ['key' => 'costo', 'label' => 'Costo', 'type' => 'money', 'width' => 100, 'visible' => false, 'sum' => true],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'text', 'width' => 200, 'visible' => false],
        ]);
    }

    private static function filterDefs(): array
    {
        $cars = ShipmentCatalog::carrierOptions();
        $cars[] = ['value' => 'none', 'label' => 'Sin transportista'];

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio, cliente, guía o correo…'],
            ['key' => 'est', 'label' => 'Estatus', 'all' => 'Todos', 'options' => array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], ShipmentCatalog::statusOptions())],
            ['key' => 'car', 'label' => 'Paquetería', 'all' => 'Todas las paqueterías', 'options' => $cars],
            ['key' => 'kind', 'label' => 'Tipo', 'all' => 'Tienda y B2B', 'options' => [['value' => 'tienda', 'label' => 'Solo tienda'], ['value' => 'b2b', 'label' => 'Solo B2B']]],
        ];
    }
}
