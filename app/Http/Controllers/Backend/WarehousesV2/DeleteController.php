<?php

namespace App\Http\Controllers\Backend\WarehousesV2;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Almacenes v2 — diálogo Eliminar (M.eliminar: definitivo, alternativa «Desactivar en su lugar», confirmar
 * escribiendo el nombre). A diferencia de InventoryController::warehousesDestroy (que solo revisa movimientos),
 * aquí se avisan antes todas las llaves que lo impiden (traspasos, conteos, documentos de inventario, saldos).
 * Las ubicaciones se borran en cascada. «Desactivar en su lugar» va por ListController::bulk.
 */
class DeleteController extends Controller
{
    public function dependencies(Warehouse $warehouse): JsonResponse
    {
        return response()->json(WarehouseCatalog::dependencies($warehouse));
    }

    public function destroy(Request $request, Warehouse $warehouse): JsonResponse
    {
        $data = $request->validate(['confirm' => ['nullable', 'string', 'max:200']]);
        if (trim((string) ($data['confirm'] ?? '')) !== $warehouse->name) {
            throw ValidationException::withMessages(['confirm' => 'Escribe exactamente «' . $warehouse->name . '» para confirmar.']);
        }

        $deps = WarehouseCatalog::dependencies($warehouse);
        if (! $deps['can_delete']) {
            $msg = 'No se puede eliminar «' . $warehouse->name . '»: tiene ' . implode(', ', array_column($deps['blockers'], 'label')) . '. Si ya no se usa, desactívalo.';

            return response()->json(['ok' => false, 'message' => $msg, 'dependencies' => $deps], 422);
        }

        $label = $warehouse->label;
        try {
            $warehouse->delete();
        } catch (QueryException $e) {
            // Red de seguridad: una llave foránea que no se avisó (FK restrict) deja el almacén como estaba.
            return response()->json(['ok' => false, 'message' => 'No se puede eliminar «' . $warehouse->name . '»: otro registro lo usa. Desactívalo en su lugar.'], 422);
        }

        return response()->json(['ok' => true, 'deleted' => $deps['id'], 'message' => '«' . $label . '» se eliminó.']);
    }
}
