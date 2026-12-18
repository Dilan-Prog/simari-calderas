<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\ProductLock;
use App\Models\Products;
use App\Models\SystemLog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bloqueo completo de edición de la ficha v2 (fase 6).
 *
 * Entrar a Editar lo toma (FichaController::show). El JS manda un latido cada 30 s (con la pestaña
 * abierta y si hubo actividad) y lo suelta al salir (sendBeacon). Un administrador puede «Tomar el control».
 */
class LockController extends Controller
{
    public function status(string $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $other = ProductLock::heldByOther($product->id, (int) auth()->id());
        if ($other) {
            return response()->json($other->describe());
        }

        return response()->json([
            'locked'     => false,
            'mine'       => (bool) optional(ProductLock::find($product->id))->isLive() && (int) optional(ProductLock::find($product->id))->user_id === (int) auth()->id(),
            'updated_at' => optional($product->updated_at)->toIso8601String(),
            'last'       => $this->lastSaveBy($product),
        ]);
    }

    public function acquire(Request $request, string $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $other = ProductLock::acquire($product->id, (int) auth()->id(), $this->tab($request));
        if ($other) {
            return response()->json(['ok' => false] + $other->describe(), 423);
        }

        return response()->json(['ok' => true, 'locked' => false, 'mine' => true]);
    }

    /** Latido: renueva el bloqueo propio. Si otro lo tomó mientras tanto, avisa (owned=false). */
    public function heartbeat(Request $request, string $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $userId = (int) auth()->id();
        $lock = ProductLock::find($product->id);

        if ($lock && (int) $lock->user_id !== $userId && $lock->isLive()) {
            return response()->json(['ok' => false, 'owned' => false] + $lock->describe(), 423);
        }
        if (!$lock || (int) $lock->user_id !== $userId || !$lock->isLive()) {
            // Venció (p. ej. la compu durmió): se vuelve a tomar si sigue libre.
            $other = ProductLock::acquire($product->id, $userId, $this->tab($request));
            if ($other) {
                return response()->json(['ok' => false, 'owned' => false] + $other->describe(), 423);
            }

            return response()->json(['ok' => true, 'owned' => true, 'renewed' => true]);
        }

        $now = Carbon::now();
        $lock->heartbeat_at = $now;
        if ($request->boolean('active')) {
            $lock->activity_at = $now;
        }
        if ($tab = $this->tab($request)) {
            $lock->tab = $tab;
        }
        $lock->save();

        // Sin actividad por 30 min: se suelta solo aunque la pestaña siga abierta.
        if (!$lock->isLive()) {
            $lock->delete();

            return response()->json(['ok' => false, 'owned' => false, 'idle' => true, 'message' => 'El bloqueo se liberó por inactividad.'], 423);
        }

        return response()->json(['ok' => true, 'owned' => true]);
    }

    /** Suelta el bloqueo propio. Acepta sendBeacon (POST con _token en el cuerpo). */
    public function release(string $id): JsonResponse
    {
        ProductLock::where('product_id', (int) $id)->where('user_id', (int) auth()->id())->delete();

        return response()->json(['ok' => true]);
    }

    /** Solo administradores: toma el bloqueo de otro usuario y lo deja en la bitácora. */
    public function takeover(Request $request, string $id): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user && $user->isAdmin(), 403, 'Solo un administrador puede tomar el control.');
        $product = Products::findOrFail($id);

        $previous = ProductLock::heldByOther($product->id, (int) $user->id);
        $now = Carbon::now();
        ProductLock::updateOrCreate(['product_id' => $product->id], [
            'user_id' => $user->id, 'acquired_at' => $now, 'heartbeat_at' => $now, 'activity_at' => $now, 'tab' => $this->tab($request),
        ]);

        if ($previous) {
            SystemLog::create([
                'entity_type'          => 'product',
                'entity_id'            => $product->id,
                'action'               => 'lock_taken_over',
                'description'          => 'Tomó el control de la edición (estaba editando ' . $previous->holderName() . ')',
                'old_value'            => ['user_id' => $previous->user_id, 'since' => optional($previous->acquired_at)->toIso8601String()],
                'new_value'            => ['user_id' => $user->id],
                'performed_by_user_id' => $user->id,
                'performed_at'         => $now,
                'ip_address'           => $request->ip(),
                'user_agent'           => $request->userAgent(),
            ]);
        }

        return response()->json([
            'ok'       => true,
            'redirect' => route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'editar']),
        ]);
    }

    private function tab(Request $request): ?string
    {
        $tab = (string) $request->input('tab', '');

        return array_key_exists($tab, FichaController::TABS) ? $tab : null;
    }

    private function lastSaveBy(Products $product): ?array
    {
        $log = SystemLog::with('performedBy:id,first_name,last_name')
            ->where('entity_type', 'product')->where('entity_id', $product->id)
            ->latest('id')->first();
        if (!$log) {
            return null;
        }
        $u = $log->performedBy;

        return [
            'by' => $u ? trim($u->first_name . ' ' . $u->last_name) : null,
            'at' => optional($log->performed_at ?? $log->created_at)->format('H:i'),
        ];
    }
}
