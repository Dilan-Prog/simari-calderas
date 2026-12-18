<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Customers\CustomerDeletionGuard;
use App\Support\ClientCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Diálogo Eliminar de Clientes v2 (diseño §7, M.eliminar: modo «definitivo» con la alternativa
 * «Cambiar el estado a Inactivo…»). Revisa «Dónde se usa» con CustomerDeletionGuard; el borrado
 * vuelve a revisar los bloqueos en el servidor y con un solo registro exige escribir el RFC.
 */
class DeleteController extends Controller
{
    /** Pestaña de la ficha a la que lleva «Ver →» de cada dependencia. */
    private const TAB = [
        'services' => 'servicios', 'service_reports' => 'servicios', 'receivables' => 'cobranza', 'payments' => 'cobranza',
        'orders' => 'pedidos', 'quotes' => 'cotizaciones', 'deals' => 'negocios', 'store_orders' => 'pedidos',
        'portal' => 'portal', 'water' => 'analisis', 'contacts' => 'contactos', 'addresses' => 'direcciones',
    ];

    private const EFFECT = [
        'orphan' => 'No impide; se conserva sin cliente ligado.',
        'cascade' => 'No impide; se borra junto con el cliente.',
    ];

    public function __construct(private CustomerDeletionGuard $guard)
    {
    }

    /** {ids[]} → {items:[{id,label,company,name,rfc,confirm,meta,status:[txt,tone],blockers,warnings,can_delete}]} */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $customers = Customer::whereIn('id', $ids)->get()->keyBy('id');

        $items = [];
        foreach ($ids as $id) {
            $c = $customers->get($id);
            if (!$c) {
                continue;
            }
            $url = ListController::fichaUrl($c->id);
            $blockers = array_map(fn ($b) => $b + ['url' => $url . '?tab=' . (self::TAB[$b['key']] ?? 'general')], $this->guard->blockers($c));
            $warnings = array_map(fn ($w) => $w + [
                'url' => $url . '?tab=' . (self::TAB[$w['key']] ?? 'general'),
                'effect_text' => self::EFFECT[$w['effect']] ?? 'No impide; se conserva como está.',
            ], $this->guard->warnings($c));

            $items[] = [
                'id' => $c->id,
                'label' => $this->label($c),
                'company' => (string) $c->company,
                'name' => $c->fullName(),
                'rfc' => (string) $c->rfc,
                'confirm' => $this->confirmValue($c),
                'meta' => implode(' · ', array_filter([$c->fullName(), trim((string) $c->email), trim((string) $c->phone), trim((string) $c->rfc)], fn ($x) => $x !== '')),
                'status' => ClientCatalogs::statusChip($c->status),
                'status_key' => (string) $c->status,
                'blockers' => $blockers,
                'warnings' => $warnings,
                'can_delete' => $blockers === [],
            ];
        }

        return response()->json(['items' => $items]);
    }

    /** Alternativa: estado → Inactivo. {ids[]} → {inactivated:[ids], undo:{ids, statuses}} */
    public function inactivate(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $statuses = [];
        $done = [];
        Customer::whereIn('id', $ids)->get()->each(function (Customer $c) use (&$statuses, &$done) {
            $statuses[$c->id] = (string) $c->status;
            if ($c->status !== 'inactive') {
                $c->status = 'inactive';
                $c->save();
            }
            $done[] = $c->id;
        });

        return response()->json(['inactivated' => $done, 'undo' => ['ids' => $done, 'statuses' => (object) $statuses]]);
    }

    /** Deshacer: {items:[{id, status}]} vuelve cada cliente a su estado anterior. */
    public function reactivate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:5000'],
            'items.*.id' => ['required', 'integer'],
            'items.*.status' => ['required', 'string', 'in:' . implode(',', array_keys(ClientCatalogs::STATUS))],
        ]);
        $want = collect($data['items'])->mapWithKeys(fn ($i) => [(int) $i['id'] => $i['status']]);
        $done = [];
        Customer::whereIn('id', $want->keys())->get()->each(function (Customer $c) use ($want, &$done) {
            $c->status = $want[$c->id];
            if ($c->isDirty('status')) {
                $c->save();
            }
            $done[] = $c->id;
        });

        return response()->json(['reactivated' => $done]);
    }

    /** Eliminar definitivamente: {ids[], confirm?}. 422 si alguno tiene bloqueos o la confirmación no coincide. */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $customers = Customer::whereIn('id', $ids)->get();
        if ($customers->isEmpty()) {
            return response()->json(['message' => 'Los clientes ya no existen.', 'deleted' => []], 404);
        }

        $blocked = [];
        foreach ($customers as $c) {
            $b = $this->guard->blockers($c);
            if ($b) {
                $blocked[] = ['id' => $c->id, 'label' => $this->label($c), 'blockers' => $b];
            }
        }
        if ($blocked) {
            $first = $blocked[0];

            return response()->json([
                'message' => 'No se puede eliminar definitivamente «' . $first['label'] . '»: ' . implode(' · ', array_column($first['blockers'], 'label')) . '. Resuélvelo primero o cambia el estado a Inactivo.',
                'blocked' => $blocked,
            ], 422);
        }

        if ($customers->count() === 1) {
            $c = $customers->first();
            $expected = $this->confirmValue($c);
            if (trim((string) $request->input('confirm', '')) !== $expected) {
                return response()->json([
                    'message' => 'Escribe «' . $expected . '» para confirmar',
                    'errors' => ['confirm' => ['Escribe exactamente «' . $expected . '»']],
                ], 422);
            }
        }

        $deleted = [];
        foreach ($customers as $c) {
            $this->guard->delete($c);
            $deleted[] = $c->id;
        }

        return response()->json(['deleted' => $deleted]);
    }

    /** Con un solo registro se confirma con el RFC exacto; sin RFC, con el nombre de la empresa (o del cliente). */
    private function confirmValue(Customer $c): string
    {
        $rfc = trim((string) $c->rfc);

        return $rfc !== '' ? $rfc : $this->label($c);
    }

    private function label(Customer $c): string
    {
        $company = trim((string) $c->company);

        return $company !== '' ? $company : $c->fullName();
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
