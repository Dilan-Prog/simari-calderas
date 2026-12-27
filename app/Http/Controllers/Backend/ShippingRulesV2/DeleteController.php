<?php

namespace App\Http\Controllers\Backend\ShippingRulesV2;

use App\Http\Controllers\Controller;
use App\Models\ShippingRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reglas de Envío v2 — Eliminar (definitivo): nada lo bloquea (como en la pantalla clásica), avisa qué productos dejan
 * de tomar la regla y ofrece «Desactivar en su lugar».
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $rules = ShippingRule::with(['brand', 'category'])->whereIn('id', $this->ids($request))->get();
        $one = $rules->count() === 1 ? $rules->first() : null;

        return response()->json([
            'items' => $rules->map(fn (ShippingRule $r) => [
                'id' => $r->id,
                'label' => ListController::label($r),
                'meta' => $r->is_active ? 'Activa' : 'Inactiva',
                'blockers' => [],
                'warnings' => $this->warnings($r),
            ])->values(),
            'note' => 'Los productos con costo de envío propio no cambian. Queda registrado en Auditoría.',
            'confirm' => null,
            'alternative' => $one && $one->is_active && $request->user()->hasPermission('shipping-rules', 'edit') ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.shipping-rules-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Regla desactivada: ya no se aplica al calcular el envío.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $rules = ShippingRule::whereIn('id', $this->ids($request))->get();
        if ($rules->isEmpty()) {
            return response()->json(['message' => 'Las reglas ya no existen.', 'deleted' => [], 'skipped' => []], 422);
        }
        $rules->each(fn (ShippingRule $r) => $r->delete());
        $n = $rules->count();

        return response()->json(['ok' => true, 'deleted' => $rules->pluck('id')->all(), 'skipped' => [], 'message' => $n === 1 ? 'Regla de envío eliminada.' : $n . ' reglas de envío eliminadas.']);
    }

    private function warnings(ShippingRule $r): array
    {
        if (! $r->is_active) {
            return ['Está inactiva: hoy no se aplica a ningún producto'];
        }
        $n = ListController::affected($r)->count();
        if (! $n) {
            return ['Hoy ningún producto toma esta regla'];
        }

        return [$n . ' ' . ($n === 1 ? 'producto deja' : 'productos dejan') . ' de tomar esta regla: '
            . ($r->brand_id ? 'se usa la regla activa de su categoría y, si no hay, el envío queda sin cargo' : 'su envío queda sin cargo')];
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
