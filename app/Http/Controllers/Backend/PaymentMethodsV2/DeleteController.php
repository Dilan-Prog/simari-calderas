<?php

namespace App\Http\Controllers\Backend\PaymentMethodsV2;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Métodos de Pago v2 — diálogo Eliminar. Las llaves foráneas son «set null»: borrar un método usado dejaría pedidos y
 * cobros sin su forma de pago, así que con registros se impide y se ofrece desactivarlo (ListController::bulk).
 */
class DeleteController extends Controller
{
    public function dependencies(PaymentMethod $method): JsonResponse
    {
        return response()->json(PaymentMethodsData::dependencies($method));
    }

    public function destroy(Request $request, PaymentMethod $method): JsonResponse
    {
        if (trim((string) $request->input('confirm')) !== trim($method->name)) {
            throw ValidationException::withMessages(['confirm' => 'Escribe exactamente «' . $method->name . '» para confirmar.']);
        }
        $deps = PaymentMethodsData::dependencies($method);
        if (! $deps['can_delete']) {
            return response()->json(['ok' => false, 'dependencies' => $deps,
                'message' => 'No se puede eliminar «' . $method->name . '»: tiene ' . implode(', ', array_column($deps['blockers'], 'label')) . '. Desactívalo en su lugar.'], 422);
        }
        $method->delete();

        return response()->json(['ok' => true, 'deleted' => $deps['id'], 'message' => '«' . $deps['name'] . '» se eliminó.']);
    }
}
