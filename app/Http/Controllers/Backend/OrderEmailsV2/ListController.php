<?php

namespace App\Http\Controllers\Backend\OrderEmailsV2;

use App\Http\Controllers\Controller;
use App\Services\LeadMailService;
use App\Services\StoreOrderMailService;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Correos de pedidos v2 — hoja con los seis correos automáticos de la tienda; en lote se encienden o se apagan. */
class ListController extends Controller
{
    public const GRID_KEY = 'order-emails-v2';

    public function __construct(private EventCatalog $events, private StoreOrderMailService $mail)
    {
    }

    public function index(Request $request, LeadMailService $smtp)
    {
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Correos de pedidos',
            'noun' => ['one' => 'correo', 'many' => 'correos'],
            'keyCol' => 'event',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por evento o asunto…'],
                ['key' => 'para', 'label' => 'Para', 'all' => 'Cliente y equipo', 'options' => [['value' => 'cliente', 'label' => 'Cliente'], ['value' => 'equipo', 'label' => 'Equipo']]],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => self::states()],
            ],
            'variants' => [
                ['slug' => 'todos', 'name' => 'Todos', 'desc' => 'Los seis correos de la tienda', 'query' => new \stdClass()],
                ['slug' => 'cliente', 'name' => 'Al cliente', 'desc' => 'Los que recibe quien compró', 'query' => ['para' => 'cliente']],
                ['slug' => 'apagados', 'name' => 'Apagados', 'desc' => 'No salen aunque cambie la orden', 'query' => ['est' => 'off']],
            ],
            'kpis' => $this->kpis(),
            'bulk' => [
                ['id' => 'enable', 'label' => 'Encender', 'kind' => 'post', 'action' => 'enable', 'permission' => ['orders', 'edit']],
                ['id' => 'disable', 'label' => 'Apagar', 'kind' => 'post', 'action' => 'disable', 'permission' => ['orders', 'edit']],
            ],
            'emptyText' => 'Ningún correo cumple con el filtro.',
            'urls' => [
                'data' => route('admin.order-emails-v2.data'),
                'layouts' => route('admin.order-emails-v2.layouts.index'),
                'show' => url('/admin/correos-de-pedidos-v2') . '/__ID__',
                'edit' => url('/admin/correos-de-pedidos-v2') . '/__ID__/editar',
                'bulk' => route('admin.order-emails-v2.bulk'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => $this->fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];
        $problem = $smtp->smtpProblem();

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => [
            'section' => 'Ecommerce',
            'title' => 'Correos de pedidos',
            'index' => 'Correos automáticos',
            'subtitle' => $problem ? 'Los correos no están saliendo: ' . $problem
                : ($this->mail->enabled() ? 'Correos que salen solos cuando entra una orden o cambia su estatus.' : 'Los correos al cliente están apagados en Ajustes generales; solo sale el aviso interno.'),
            'classic' => route('admin.order-emails.index'),
            'actions' => [
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['orders', 'edit'], 'tooltip' => 'Editar el texto (selecciona una fila)'],
                ['id' => 'orders', 'label' => 'Órdenes', 'icon' => 'layers', 'group' => 2, 'href' => route('admin.store-orders-v2.index'), 'tooltip' => 'Ir al índice de órdenes'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por evento o asunto'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 6, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ]]);
    }

    public function data(Request $request): JsonResponse
    {
        $f = $this->fieldFilters($request);
        $rows = Grid::search(collect($this->events->rows(Grid::can('orders', 'edit'))), $f['q'] ?? '');
        if (! empty($f['para'])) {
            $rows = $rows->where('to', $f['para']);
        }
        if (! empty($f['est'])) {
            $rows = $rows->where('state', $f['est']);
        }
        $rows = Grid::filterColumns($rows->values(), self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['event' => 'event', 'to' => 'to_label', 'subject' => 'subject', 'template' => 'template', 'sent' => 'sent',
            'failed' => 'failed', 'state' => 'state_label', 'last' => '_last', 'key' => 'key']);

        return Grid::respond($rows, $request, ['kpis' => $this->kpis()]);
    }

    /** Encender / Apagar los marcados. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['enable', 'disable'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', Rule::in(array_keys(EventCatalog::IDS))],
        ], ['action.in' => 'Acción en lote no válida.', 'ids.*.in' => 'Ese correo no existe.']);
        $on = $data['action'] === 'enable';
        $n = 0;
        foreach (array_unique($data['ids']) as $id) {
            $e = $this->events->find(EventCatalog::key((int) $id));
            if ($e['enabled'] !== $on) {
                $this->mail->saveSetting($e['staff'] ? 'staff_enabled' : $e['key'] . '.enabled', $on, 'boolean', auth()->id());
                $n++;
            }
        }
        $msg = $n === 0 ? 'Nada que cambiar: ya estaban ' . ($on ? 'encendidos.' : 'apagados.')
            : $n . ($n === 1 ? ' correo ' : ' correos ') . ($on ? 'encendido' : 'apagado') . ($n === 1 ? '.' : 's.');
        if ($on && ! $this->mail->enabled()) {
            $msg .= ' Los del cliente siguen en pausa: enciende «Correos al cliente» en Ajustes generales.';
        }

        return response()->json(['ok' => true, 'done' => $n, 'message' => $msg]);
    }

    private static function states(): array
    {
        return [['value' => 'on', 'label' => 'Encendido', 'tone' => 'ok'], ['value' => 'paused', 'label' => 'Pausado', 'tone' => 'warn'], ['value' => 'off', 'label' => 'Apagado', 'tone' => 'neu']];
    }

    private function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'para', 'est']), fn ($v) => is_string($v) && $v !== '');
    }

    private function kpis(): array
    {
        $rows = collect($this->events->rows(false));
        $kpi = fn ($key, $label, $value, $desc, $color, $filter) => ['key' => $key, 'label' => $label, 'value' => (string) $value, 'desc' => $desc, 'color' => $color, 'filter' => $filter === [] ? new \stdClass() : $filter];

        return [
            $kpi('total', 'Correos', $rows->count(), 'cinco al cliente y uno al equipo', '#c2410c', []),
            $kpi('on', 'Encendidos', $rows->where('state', 'on')->count(), 'salen solos', '#15803d', ['est' => 'on']),
            $kpi('sent', 'Enviados', number_format($rows->sum('sent')), 'desde que existe el registro', '#1d4ed8', false),
            $kpi('failed', 'Fallidos', number_format($rows->sum('failed')), 'revisa el registro y reenvía', '#b91c1c', false),
        ];
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'event', 'label' => 'Evento', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 250, 'bold' => true, 'titleKey' => 'event'],
            ['key' => 'to', 'label' => 'Para', 'type' => 'enum', 'width' => 90, 'render' => 'pill', 'options' => [['value' => 'cliente', 'label' => 'Cliente'], ['value' => 'equipo', 'label' => 'Equipo']]],
            ['key' => 'subject', 'label' => 'Asunto', 'type' => 'text', 'width' => 320, 'titleKey' => 'subject'],
            ['key' => 'template', 'label' => 'Plantilla', 'type' => 'text', 'width' => 130],
            ['key' => 'sent', 'label' => 'Enviados', 'type' => 'int', 'width' => 90, 'sum' => true],
            ['key' => 'failed', 'label' => 'Fallidos', 'type' => 'int', 'width' => 90, 'sum' => true],
            ['key' => 'state', 'label' => 'Estado', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => self::states()],
            ['key' => 'last', 'label' => 'Último envío', 'type' => 'text', 'width' => 140, 'mono' => true, 'visible' => false],
            ['key' => 'key', 'label' => 'Clave', 'type' => 'text', 'width' => 140, 'mono' => true, 'visible' => false],
        ]);
    }
}
