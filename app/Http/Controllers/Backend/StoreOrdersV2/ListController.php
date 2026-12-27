<?php

namespace App\Http\Controllers\Backend\StoreOrdersV2;

use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use App\Services\StoreOrders\StoreOrderStatusService;
use App\Support\LogisticsV2\Grid;
use App\Support\StoreOrderStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Órdenes v2 — «Índice de órdenes» (Ecommerce-orders.dc.html, aprobado el 26 dic 2026): hoja ALV de las compras del
 * checkout con indicadores, filtros, variantes, lote (Exportar, Cambiar estatus), menú de fila y Exportar. Las órdenes
 * no se crean ni se eliminan desde aquí: se cancelan con motivo.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'store-orders-v2';

    public function index(Request $request)
    {
        $base = url('/admin/ordenes-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Órdenes',
            'noun' => ['one' => 'orden', 'many' => 'órdenes'],
            'keyCol' => 'folio',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio, cliente, correo o teléfono…'],
                ['key' => 'est', 'label' => 'Estatus', 'all' => 'Todos los estatus', 'options' => array_merge(
                    array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], OrderCatalog::statusOptions()),
                    [['value' => 'pagadas', 'label' => 'Pagadas (de Pagado a Entregado)']],
                )],
                ['key' => 'from', 'label' => 'Creada desde', 'type' => 'date'],
                ['key' => 'to', 'label' => 'Creada hasta', 'type' => 'date'],
                ['key' => 'acct', 'label' => 'Tipo de cliente', 'all' => 'Cuenta e invitado', 'options' => [['value' => 'cuenta', 'label' => 'Con cuenta'], ['value' => 'invitado', 'label' => 'Invitado']]],
            ],
            'variants' => [
                ['slug' => 'todas', 'name' => 'Todas', 'desc' => 'Todas las órdenes de la tienda', 'query' => new \stdClass()],
                ['slug' => 'pendientes', 'name' => 'Pendientes de pago', 'desc' => 'El pago aún no se confirma', 'query' => ['est' => 'pendiente_pago']],
                ['slug' => 'pagadas', 'name' => 'Pagadas por surtir', 'desc' => 'Pago verificado, listas para almacén', 'query' => ['est' => 'pagado']],
                ['slug' => 'preparacion', 'name' => 'En preparación', 'desc' => 'Almacén surtiendo y empacando', 'query' => ['est' => 'en_preparacion']],
                ['slug' => 'enviadas', 'name' => 'Enviadas', 'desc' => 'Entregadas a paquetería', 'query' => ['est' => 'enviado']],
            ],
            'kpis' => OrderCatalog::kpis(),
            'bulk' => [
                ['id' => 'export', 'label' => 'Exportar', 'kind' => 'export', 'title' => 'CSV con las órdenes marcadas'],
                ['id' => 'status', 'label' => 'Cambiar estatus', 'kind' => 'status', 'permission' => ['orders', 'edit'], 'title' => 'Solo cambian las que admiten el nuevo estatus'],
            ],
            'status' => OrderCatalog::dialogConfig(),
            'export' => ExportController::catalog(),
            'emptyText' => 'Aún no hay órdenes. Nacen solas cuando un cliente compra en la tienda.',
            'urls' => [
                'data' => route('admin.store-orders-v2.data'),
                'layouts' => route('admin.store-orders-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'export' => route('admin.store-orders-v2.export'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => OrderCatalog::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Órdenes',
            'index' => 'Índice de órdenes',
            'subtitle' => 'Compras hechas en el checkout de la tienda en línea. Las requisiciones B2B que nacen de una cotización están en Requisiciones.',
            'classic' => route('admin.orders.index'),
            'scripts' => ['js/admin/sap/store-orders.js'],
            'styles' => ['css/admin/sap/store-orders.css'],
            'actions' => [
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['orders', 'edit'], 'tooltip' => 'Editar contacto, envío y datos fiscales (selecciona una fila)'],
                ['id' => 'order-status', 'label' => 'Cambiar estatus', 'icon' => 'flow', 'group' => 2, 'enabled' => 'any', 'permission' => ['orders', 'edit'], 'tooltip' => 'Solo transiciones válidas; cancelar pide motivo'],
                ['id' => 'order-cancel', 'label' => 'Cancelar orden', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['orders', 'edit'], 'tooltip' => 'Las órdenes no se eliminan: se cancelan con motivo'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio, cliente, correo o teléfono'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'mails', 'label' => 'Correos de pedidos', 'icon' => 'settings', 'group' => 5, 'href' => route('admin.order-emails-v2.index'), 'tooltip' => 'Qué correos salen y qué dicen'],
                ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 6, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar: alcance y columnas (CSV)'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 6, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = Grid::filterColumns(OrderCatalog::filteredRows($request), self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'folio' => 'folio', 'client' => 'client', 'acct' => 'acct_label', 'total' => 'total', 'pay' => 'pay', 'status' => 'status_label',
            'date' => '_date', 'email' => 'email', 'phone' => 'phone', 'items' => 'items',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Total', 'value' => Grid::money($rows->sum('total'))]],
            'kpis' => OrderCatalog::kpis(),
        ]);
    }

    /** «Cambiar estatus» (hoja, lote y ficha): {ids, status, motivo, note, from}. Salta las que no admiten la transición. */
    public function status(Request $request, StoreOrderStatusService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(array_keys(StoreOrderStatus::META))],
            'motivo' => ['nullable', Rule::in(array_keys(StoreOrderStatus::MOTIVOS)), Rule::requiredIf($request->input('status') === 'cancelado')],
            'note' => ['nullable', 'string', 'max:2000'],
            'from' => ['nullable', 'string'],
        ], [
            'status.required' => 'Elige el nuevo estatus.',
            'status.in' => 'El estatus no es válido.',
            'motivo.required' => 'Elige el motivo de cancelación.',
            'motivo.in' => 'El motivo no es válido.',
            'note.max' => 'La nota admite máximo 2000 caracteres.',
        ]);

        $done = $skipped = [];
        $one = count(array_unique($data['ids'])) === 1;
        foreach (StoreOrder::whereIn('id', $data['ids'])->get() as $o) {
            try {
                $service->change($o, $data['status'], $data['motivo'] ?? null, $data['note'] ?? null, auth()->id(), $one ? ($data['from'] ?? null) : null);
                $done[] = $o->id;
            } catch (InvalidArgumentException $e) {
                $skipped[] = ['id' => $o->id, 'label' => $o->order_number, 'reason' => $e->getMessage(), 'field' => [2 => 'motivo', 3 => 'note'][$e->getCode()] ?? 'status'];
            }
        }
        if (! $done) {
            $why = $skipped[0] ?? ['reason' => 'La orden ya no existe.', 'field' => 'status'];
            $msg = $one || ! $skipped ? $why['reason'] : 'Ninguna cambió. ' . $why['label'] . ': ' . $why['reason'];

            return response()->json(['message' => $msg, 'errors' => [$why['field'] => [$msg]], 'skipped' => $skipped], 422);
        }
        $label = OrderCatalog::label($data['status']);
        $n = count($done);
        $msg = $one ? 'Estatus actualizado a «' . $label . '».'
            : $n . ($n === 1 ? ' orden pasó' : ' órdenes pasaron') . ' a «' . $label . '»' . ($skipped ? '; ' . count($skipped) . ' sin cambio (' . $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . ')' : '.');

        return response()->json(['ok' => true, 'done' => $done, 'skipped' => $skipped, 'message' => $msg]);
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'folio', 'label' => 'Folio', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 130, 'mono' => true, 'bold' => true],
            ['key' => 'client', 'label' => 'Cliente / contacto', 'type' => 'text', 'width' => 250, 'bold' => true, 'titleKey' => 'client'],
            ['key' => 'acct', 'label' => 'Tipo', 'type' => 'enum', 'width' => 90, 'render' => 'pill', 'options' => [['value' => 'cuenta', 'label' => 'Cuenta'], ['value' => 'invitado', 'label' => 'Invitado']]],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'width' => 120, 'sum' => true],
            ['key' => 'pay', 'label' => 'Método de pago', 'type' => 'text', 'width' => 190, 'titleKey' => 'pay'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'width' => 140, 'render' => 'pill', 'options' => OrderCatalog::statusOptions()],
            ['key' => 'date', 'label' => 'Creada', 'type' => 'text', 'width' => 140, 'mono' => true],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'text', 'width' => 220, 'visible' => false],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'text', 'width' => 120, 'visible' => false],
            ['key' => 'items', 'label' => 'Partidas', 'type' => 'int', 'width' => 80, 'visible' => false],
        ]);
    }
}
