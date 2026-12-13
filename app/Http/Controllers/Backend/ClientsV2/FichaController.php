<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Customers\ClientFichaData;
use App\Services\Customers\ClientV2Form;
use App\Support\ActivityContext;
use App\Support\ClientCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ficha de Clientes estilo SAP (/admin/clientes-v2/{id}): Ver, Editar (?modo=editar) y Crear (/nuevo).
 * Porte de VentasCRM-clients.dc.html (pantallas ficha, editar y crear). Guardar usa ClientV2Form
 * (reglas y mensajes del diseño); la vista clásica, la API y la app móvil no cambian.
 */
class FichaController extends Controller
{
    /** Pestañas en orden: slug => [nombre, ícono del diseño]. */
    public const TABS = [
        'general' => ['General', 'info'],
        'direcciones' => ['Direcciones', 'globe'],
        'contactos' => ['Contactos', 'msg'],
        'cotizaciones' => ['Cotizaciones', 'doc'],
        'pedidos' => ['Pedidos y entregas', 'box'],
        'servicios' => ['Servicios', 'wrench'],
        'negocios' => ['Negocios', 'flow'],
        'cobranza' => ['Cobranza', 'sheet'],
        'analisis' => ['Análisis químico', 'filter'],
        'portal' => ['Portal', 'link'],
        'historial' => ['Historial', 'history'],
    ];

    public function show(Request $request, Customer $customer)
    {
        $user = $request->user();
        $mode = $request->query('modo') === 'editar' && $user->hasPermission('clients', 'edit') ? 'editar' : 'ver';
        $customer->load(['customer_addresses', 'tags']);

        return view('admin.clients-v2.ficha.show', $this->viewData($request, $customer, $mode, ClientV2Form::values($customer)));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->hasPermission('clients', 'create'), 403);
        $customer = new Customer(['status' => 'active']);
        $values = ClientV2Form::values(null);
        $from = null;
        if ($request->filled('copiar')) {
            $from = Customer::with(['customer_addresses', 'tags'])->find((int) $request->query('copiar'));
            if ($from) {
                $values = ClientV2Form::copyValues($from);
            }
        }
        $data = $this->viewData($request, $customer, 'crear', $values);
        $data['copiedFrom'] = $from;
        $data['openConstancia'] = $request->boolean('constancia');

        return view('admin.clients-v2.ficha.show', $data);
    }

    public function store(Request $request, ClientV2Form $form): JsonResponse
    {
        abort_unless($request->user()->hasPermission('clients', 'create'), 403);
        $c = ActivityContext::run('ficha', fn () => $form->create($request->all()));

        return response()->json($this->savedPayload($c, 'Cliente creado: «' . ($c->company ?: $c->fullName()) . '»'), 201);
    }

    public function update(Request $request, Customer $customer, ClientV2Form $form): JsonResponse
    {
        abort_unless($request->user()->hasPermission('clients', 'edit'), 403);
        $c = ActivityContext::run('ficha', fn () => $form->update($customer, $request->all(), $request->input('updated_at')));

        return response()->json($this->savedPayload($c, 'Cliente guardado'));
    }

    private function savedPayload(Customer $c, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'id' => $c->id,
            'company' => $c->company,
            'updated_at' => $c->updated_at?->toIso8601String(),
            'values' => ClientV2Form::values($c),
            'url' => route('admin.clients-v2.show', $c->id),
            'status' => ClientCatalogs::statusChip($c->status),
        ];
    }

    private function viewData(Request $request, Customer $customer, string $mode, array $values): array
    {
        $user = $request->user();
        $isCreate = $mode === 'crear';
        $data = $isCreate ? null : app(ClientFichaData::class)->build($customer, $user);

        $analysis = ['count' => 0];
        if (!$isCreate && class_exists(\App\Services\Customers\ClientWaterAnalysisData::class)) {
            try {
                $analysis = app(\App\Services\Customers\ClientWaterAnalysisData::class)->forCustomer($customer);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $counts = $data['counts'] ?? [];
        $counts['analisis'] = (int) ($analysis['count'] ?? 0);
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'general';

        return [
            'customer' => $customer,
            'mode' => $mode,
            'values' => $values,
            'data' => $data,
            'analysis' => $analysis,
            'tabs' => self::TABS,
            'counts' => $isCreate ? [] : $counts,
            'activeTab' => $tab,
            'openPreview' => !$isCreate && $request->query('vista') === 'portal',
            'openConstancia' => false,
            'copiedFrom' => null,
            'canEdit' => $user->hasPermission('clients', 'edit'),
            'canCreate' => $user->hasPermission('clients', 'create'),
            'canDelete' => $user->hasPermission('clients', 'delete'),
            'tabOf' => ClientV2Form::TAB_OF,
        ];
    }
}
