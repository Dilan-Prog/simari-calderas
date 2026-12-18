<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Support\ActivityContext;
use App\Support\DealsV2\DealRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Papelera de Negocios (vista SAP, v2): lista, Restaurar (uno, varios o todos) y «Eliminar
 * definitivamente» (uno: escribir el folio; varios: escribir ELIMINAR). Los 30 días son
 * informativos: no hay purga automática de negocios.
 * El borrado definitivo usa forceDelete(): el modelo desliga las tareas; las llaves de cotizaciones,
 * etiquetas, contactos e historial se van en cascada y lead / WhatsApp / Google quedan en null.
 */
class TrashController extends Controller
{
    /** Palabra para confirmar el borrado definitivo de varios negocios. */
    public const CONFIRM_MANY = 'ELIMINAR';

    public function index()
    {
        $user = auth()->user();

        return view('admin.deals-v2.trash', [
            'canRestore' => $user && $user->hasPermission('deals', 'edit'),
            'canPurge' => $user && $user->hasPermission('deals', 'delete'),
            'days' => DeleteController::TRASH_DAYS,
            'trashCount' => Deal::onlyTrashed()->count(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $deals = DealRow::query(true)
            ->whereNotNull('deals.deleted_at')
            ->with('deletedBy:id,first_name,last_name')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
                $query->where(fn ($w) => $w->where('deals.folio', 'like', $like)->orWhere('deals.name', 'like', $like)
                    ->orWhere('deals.company_snapshot', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)));
            })
            ->orderByDesc('deals.deleted_at')
            ->orderByDesc('deals.id')
            ->limit(1000)
            ->get();

        $days = DeleteController::TRASH_DAYS;
        $rows = $deals->map(function (Deal $d) use ($days) {
            $row = DealRow::make($d);
            $by = $d->deletedBy ? trim($d->deletedBy->first_name . ' ' . $d->deletedBy->last_name) : null;
            $left = $d->deleted_at ? max(0, $days - (int) $d->deleted_at->copy()->startOfDay()->diffInDays(now()->startOfDay())) : $days;

            return [
                'id' => $d->id,
                'folio' => $row['folio'],
                'name' => $row['name'],
                'customer' => $row['customer'],
                'pipeline' => $row['pipeline'],
                'stage' => $row['stage'],
                'status_label' => $row['status_label'],
                'amount' => $row['amount'],
                'currency' => $row['currency'],
                'owner' => $row['owner'],
                'quotes_count' => $row['quotes_count'],
                'deleted_at' => $d->deleted_at?->toIso8601String(),
                'deleted_by' => $by,
                'days_left' => $left,
                'keep_until' => $d->deleted_at?->copy()->addDays($days)->toDateString(),
                'url' => $row['urls']['show'],
            ];
        })->values();

        return response()->json([
            'rows' => $rows,
            'total' => Deal::onlyTrashed()->count(),
            'days' => $days,
        ]);
    }

    /** POST ids[] (o all=1) → los regresa al listado tal como estaban. */
    public function restore(Request $request): JsonResponse
    {
        $ids = $request->boolean('all')
            ? Deal::onlyTrashed()->pluck('id')->all()
            : DeleteController::validIds($request);

        $deals = Deal::onlyTrashed()->whereIn('id', $ids)->get();
        ActivityContext::run('restaurado', function () use ($deals) {
            foreach ($deals as $deal) {
                $deal->restore();
            }
        });
        $n = $deals->count();

        return response()->json([
            'ok' => $n > 0,
            'count' => $n,
            'ids' => $deals->pluck('id')->values(),
            'message' => $n === 0
                ? 'No había nada que restaurar.'
                : ($n === 1 ? 'Restaurado: ' . $deals->first()->folio . ' · regresa a Negocios' : 'Se restauraron ' . $n . ' negocios'),
        ], $n === 0 ? 422 : 200);
    }

    /** POST ids[], confirm → borrado definitivo (folio exacto si es uno; ELIMINAR si son varios). */
    public function purge(Request $request): JsonResponse
    {
        $ids = DeleteController::validIds($request);
        $confirm = mb_strtoupper(trim((string) $request->input('confirm', '')));
        $deals = Deal::onlyTrashed()->whereIn('id', $ids)->get();

        if ($deals->isEmpty()) {
            return response()->json(['message' => 'Solo se elimina definitivamente lo que está en la papelera.', 'errors' => ['ids' => ['No está en la papelera.']]], 422);
        }
        $expected = $deals->count() === 1 ? mb_strtoupper((string) $deals->first()->folio) : self::CONFIRM_MANY;
        if ($confirm !== $expected) {
            $msg = $deals->count() === 1 ? 'Escribe el folio ' . $deals->first()->folio . ' para confirmar.' : 'Escribe ' . self::CONFIRM_MANY . ' para confirmar.';

            return response()->json(['message' => $msg, 'errors' => ['confirm' => [$msg]]], 422);
        }

        $done = [];
        DB::transaction(function () use ($deals, &$done) {
            foreach ($deals as $deal) {
                $done[] = ['id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name];
                $deal->forceDelete();
            }
        });
        $n = count($done);

        return response()->json([
            'ok' => true,
            'count' => $n,
            'deleted' => $done,
            'message' => $n === 1
                ? 'Eliminado definitivamente: ' . $done[0]['folio'] . ' · no se puede restaurar'
                : 'Se eliminaron definitivamente ' . $n . ' negocios',
        ]);
    }
}
