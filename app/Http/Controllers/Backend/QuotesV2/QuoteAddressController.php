<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Direcciones del cliente desde la lupa «Dirección de entrega / del servicio» de Cotizaciones v2 (18 dic 2026):
 * Crear / Editar / Eliminar. Una dirección usada en cotizaciones o pedidos no se elimina.
 * Las administran quienes crean o editan cotizaciones (el administrador siempre).
 */
class QuoteAddressController extends Controller
{
    public const KINDS = ['envio' => 'Envío', 'fiscal' => 'Fiscal', 'servicio' => 'Servicio', 'otra' => 'Otra'];

    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasPermission('quotes', 'create') || $user->hasPermission('quotes', 'edit'));
    }

    public static function row($a): array
    {
        return [
            'id' => $a->id,
            'label' => trim(($a->label ? (self::KINDS[$a->label] ?? ucfirst($a->label)) . ' · ' : '') . $a->address_line1 . ($a->city ? ', ' . $a->city : '')),
            'kind' => self::KINDS[$a->label] ?? ucfirst((string) $a->label),
            'line' => $a->address_line1,
            'city' => trim(($a->city ?? '') . ($a->state ? ', ' . $a->state : ''), ', '),
            'zip' => $a->postal_code,
            'default' => $a->is_default ? 'Sí' : '',
            // Valores del formulario de la lupa (Editar los llena con estas llaves).
            'f_kind' => $a->label ?: 'envio', 'f_line1' => $a->address_line1, 'f_line2' => $a->address_line2,
            'f_city' => $a->city, 'f_state' => $a->state, 'f_zip' => $a->postal_code, 'f_ref' => $a->reference,
            'f_recipient' => $a->recipient_name, 'f_phone' => $a->phone, 'f_default' => $a->is_default ? '1' : '0',
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'f_kind', 'label' => 'Tipo', 'required' => true, 'options' => array_map(fn ($k, $t) => ['v' => $k, 't' => $t], array_keys(self::KINDS), self::KINDS)],
            ['key' => 'f_line1', 'label' => 'Calle y número', 'required' => true, 'maxlength' => 255],
            ['key' => 'f_line2', 'label' => 'Colonia', 'maxlength' => 255],
            ['key' => 'f_city', 'label' => 'Ciudad', 'maxlength' => 100],
            ['key' => 'f_state', 'label' => 'Estado', 'maxlength' => 100],
            ['key' => 'f_zip', 'label' => 'C.P.', 'maxlength' => 20],
            ['key' => 'f_ref', 'label' => 'Referencias', 'maxlength' => 255],
            ['key' => 'f_recipient', 'label' => 'Recibe', 'maxlength' => 150],
            ['key' => 'f_phone', 'label' => 'Teléfono', 'maxlength' => 30],
            ['key' => 'f_default', 'label' => 'Principal', 'options' => [['v' => '0', 't' => 'No'], ['v' => '1', 't' => 'Sí']]],
        ];
    }

    private function data(Request $request): array
    {
        $v = $request->validate([
            'f_kind' => 'required|in:' . implode(',', array_keys(self::KINDS)),
            'f_line1' => 'required|string|max:255', 'f_line2' => 'nullable|string|max:255',
            'f_city' => 'nullable|string|max:100', 'f_state' => 'nullable|string|max:100', 'f_zip' => 'nullable|string|max:20',
            'f_ref' => 'nullable|string|max:255', 'f_recipient' => 'nullable|string|max:150', 'f_phone' => 'nullable|string|max:30',
            'f_default' => 'nullable|in:0,1',
        ], [], ['f_line1' => 'calle y número', 'f_kind' => 'tipo']);

        return [
            'label' => $v['f_kind'], 'address_line1' => $v['f_line1'], 'address_line2' => $v['f_line2'] ?? null,
            'city' => $v['f_city'] ?? null, 'state' => $v['f_state'] ?? null, 'postal_code' => $v['f_zip'] ?? null,
            'reference' => $v['f_ref'] ?? null, 'recipient_name' => $v['f_recipient'] ?? null, 'phone' => $v['f_phone'] ?? null,
            'is_default' => ($v['f_default'] ?? '0') === '1',
        ];
    }

    private function guard(Request $request): void
    {
        abort_unless(self::canManage($request->user()), 403);
    }

    public function store(Request $request, int $customer): JsonResponse
    {
        $this->guard($request);
        abort_unless(DB::table('customers')->where('id', $customer)->exists(), 404);
        $data = $this->data($request);
        $first = ! CustomerAddress::where('customer_id', $customer)->exists();
        $data['is_default'] = $data['is_default'] || $first;
        $data['country'] = 'México';
        $a = DB::transaction(function () use ($customer, $data) {
            if ($data['is_default']) {
                CustomerAddress::where('customer_id', $customer)->update(['is_default' => false]);
            }

            return CustomerAddress::create(array_merge($data, ['customer_id' => $customer]));
        });

        return response()->json(['row' => self::row($a->fresh()), 'message' => 'Dirección agregada.'], 201);
    }

    public function update(Request $request, int $address): JsonResponse
    {
        $this->guard($request);
        $a = CustomerAddress::findOrFail($address);
        $data = $this->data($request);
        DB::transaction(function () use ($a, $data) {
            if ($data['is_default']) {
                CustomerAddress::where('customer_id', $a->customer_id)->where('id', '<>', $a->id)->update(['is_default' => false]);
            }
            $a->fill($data)->save();
        });

        return response()->json(['row' => self::row($a->fresh()), 'message' => 'Dirección actualizada.']);
    }

    public function destroy(Request $request, int $address): JsonResponse
    {
        $this->guard($request);
        $a = CustomerAddress::findOrFail($address);
        $used = DB::table('quotes')->where(fn ($q) => $q->where('shipping_address_id', $a->id)->orWhere('service_address_id', $a->id))->count()
            + DB::table('orders')->where(fn ($q) => $q->where('shipping_address_id', $a->id)->orWhere('billing_address_id', $a->id))->count();
        if ($used > 0) {
            return response()->json(['deleted' => false, 'message' => "La dirección se usa en {$used} " . ($used === 1 ? 'documento' : 'documentos') . ' (cotizaciones o pedidos): no se puede eliminar, edítala.'], 422);
        }
        $a->delete();

        return response()->json(['deleted' => true, 'message' => 'Dirección eliminada.']);
    }
}
