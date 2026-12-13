<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Services\Deals\DealDependencies;
use App\Support\ActivityContext;
use App\Support\DealsV2\DealRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Eliminar de la vista SAP de Negocios (v2): «Dónde se usa» (solo avisos), mandar a la papelera
 * (borrado lógico uno por uno para que queden deleted_by y la bitácora) y «Deshacer».
 * La alternativa recomendada «Marcar como perdido» la hace el diálogo de cierre (LIST, deals-close.js).
 * El borrado definitivo vive en la Papelera (TrashController).
 */
class DeleteController extends Controller
{
    /** Máximo de negocios por petición. */
    public const MAX_IDS = 200;

    /** Minutos en los que «Deshacer» puede regresar lo que el usuario acaba de mandar a la papelera. */
    public const UNDO_MINUTES = 30;

    /** Días que se muestran para la papelera (solo informativo: no hay purga automática). */
    public const TRASH_DAYS = 30;

    public function __construct(private DealDependencies $dependencies)
    {
    }

    /** GET ids[] (+ papelera=1 para la revisión antes de eliminar definitivamente). */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = self::validIds($request);
        $purge = $request->boolean('papelera');

        $deals = DealRow::query(true)->whereIn('deals.id', $ids)
            ->when($purge, fn ($q) => $q->whereNotNull('deals.deleted_at'), fn ($q) => $q->whereNull('deals.deleted_at'))
            ->get()
            ->sortBy(fn ($d) => array_search($d->id, $ids))->values();
        $deps = $this->dependencies->for($deals, $purge);

        $rows = $deals->map(function (Deal $d) use ($deps) {
            $row = DealRow::make($d);

            return [
                'id' => $d->id,
                'folio' => $row['folio'],
                'name' => $row['name'],
                'label' => $row['folio'] . ' · ' . $row['name'],
                'status' => $row['status'],
                'status_label' => $row['status_label'],
                'stage' => $row['stage'],
                'amount' => $row['amount'],
                'currency' => $row['currency'],
                'customer' => $row['customer'],
                'owner' => $row['owner'],
                'meta' => self::meta($row),
                'deleted_at' => $row['deleted_at'],
                'blockers' => [],
                'warnings' => $deps[$d->id] ?? [],
            ];
        })->values();

        return response()->json([
            'deals' => $rows,
            'summary' => [
                'total' => $rows->count(),
                'blocked' => 0,
                'warnings' => $rows->sum(fn ($r) => count($r['warnings'])),
            ],
        ]);
    }

    /** POST ids[] → a la papelera, uno por uno ($deal->delete(): deleted_by + bitácora + flujos). */
    public function destroy(Request $request): JsonResponse
    {
        $ids = self::validIds($request);
        $deals = Deal::whereIn('id', $ids)->get();
        if ($deals->isEmpty()) {
            return response()->json(['message' => 'No se encontró ningún negocio para eliminar.'], 422);
        }

        $done = [];
        ActivityContext::run($deals->count() > 1 ? 'lote' : 'ficha', function () use ($deals, &$done) {
            foreach ($deals as $deal) {
                if ($deal->delete()) {
                    $done[] = ['id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name];
                }
            }
        });

        $n = count($done);
        $folios = collect($done)->pluck('folio')->implode(', ');

        return response()->json([
            'ok' => $n > 0,
            'count' => $n,
            'deleted' => $done,
            'ids' => array_column($done, 'id'),
            'days' => self::TRASH_DAYS,
            'message' => $n === 1
                ? $done[0]['folio'] . ' enviado a la papelera'
                : $n . ' negocios enviados a la papelera: ' . $folios,
        ], $n ? 200 : 422);
    }

    /** POST ids[] → «Deshacer»: regresa lo que este usuario mandó a la papelera hace poco. */
    public function undo(Request $request): JsonResponse
    {
        $ids = self::validIds($request);
        $deals = Deal::onlyTrashed()->whereIn('id', $ids)
            ->where('deleted_by', auth()->id())
            ->where('deleted_at', '>=', now()->subMinutes(self::UNDO_MINUTES))
            ->get();

        if ($deals->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Ya no se puede deshacer: pasó el tiempo o no los eliminaste tú. Búscalos en la papelera.'], 410);
        }

        ActivityContext::run('restaurado', function () use ($deals) {
            foreach ($deals as $deal) {
                $deal->restore();
            }
        });

        $n = $deals->count();

        return response()->json([
            'ok' => true,
            'count' => $n,
            'ids' => $deals->pluck('id')->values(),
            'message' => $n === 1 ? 'Se restauró de la papelera: ' . $deals->first()->folio : 'Se restauraron de la papelera ' . $n . ' negocios',
        ]);
    }

    // ── Compartidos con TrashController ─────────────────────────────────────

    /** @return int[] */
    public static function validIds(Request $request): array
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_IDS],
            'ids.*' => ['integer', 'min:1'],
        ], [
            'ids.required' => 'Elige al menos un negocio.',
            'ids.max' => 'Elige como máximo ' . self::MAX_IDS . ' negocios a la vez.',
        ]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }

    /** «Propuesta enviada · $1,486,200 MXN · Lácteos del Bajío», como la tarjeta del diseño. */
    public static function meta(array $row): string
    {
        $parts = [
            $row['stage'],
            $row['amount'] !== null ? '$' . number_format((float) $row['amount'], 0) . ' ' . $row['currency'] : null,
            $row['customer'] ?: null,
            $row['owner'] ?: null,
        ];

        return implode(' · ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
    }
}
