<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\DealService;
use App\Support\DealsV2\DealRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Negocios — vista SAP (v2): acciones de la Vista general. Todas pasan por DealService (historial de
 * etapas, Estado coherente con la etapa) y piden deals,edit (la ruta responde 403 JSON sin él).
 *   move  — arrastrar una tarjeta, el stepper del panel o «Mover a etapa» (también «Deshacer»).
 *   close — Ganado / Perdido (motivo obligatorio de config('deals.lost_reasons')), uno o en lote.
 *   bulk  — barra de lote: mover a etapa, asignar responsable, agregar o quitar etiqueta.
 */
class ActionsController extends Controller
{
    public function __construct(private DealService $deals)
    {
    }

    public function move(Request $request, int $deal): JsonResponse
    {
        $data = $request->validate(['to_stage_id' => ['required', 'integer']]);
        $model = $this->findDeal($deal);
        $to = PipelineStage::find($data['to_stage_id']);

        if (! $to || (int) $to->pipeline_id !== (int) $model->pipeline_id) {
            return $this->fail('La etapa elegida no pertenece al pipeline «' . ($model->pipeline?->name ?? '') . '».');
        }
        if ($to->is_won || $to->is_lost) {
            return $this->fail('Para cerrar ' . $model->folio . ' usa «Ganado» o «Perdido»: ' . ($to->is_lost ? 'te pedirá el motivo de pérdida.' : 'puedes dejar notas.'));
        }
        $fromId = (int) $model->pipeline_stage_id;
        if ($fromId === (int) $to->id) {
            return response()->json(['message' => $model->folio . ' ya está en «' . $to->name . '».', 'tone' => 'info', 'deal' => $this->row($model->id), 'previous_stage_id' => $fromId]);
        }
        if ($missing = $this->missingFields($model, $to)) {
            return $this->fail('No se movió ' . $model->folio . ' a «' . $to->name . '»: la etapa exige el campo ' . implode(', ', $missing) . '. Captúralo en la ficha y vuelve a intentarlo.', 'to_stage_id');
        }

        try {
            $this->deals->moveStage($model, $to, $this->user($request));
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first() ?: 'No se pudo mover el negocio.', 'to_stage_id');
        }

        $row = $this->row($model->id);
        $msg = $model->folio . ' pasó a «' . $to->name . '» · probabilidad ' . (int) $to->probability . ' % · ponderado ' . self::money($row['weighted']);
        $wip = $this->wip($to);
        $tone = 'ok';
        if ($wip['over']) {
            $msg .= ' · «' . $to->name . '» rebasa su límite WIP (' . $wip['count'] . '/' . $wip['limit'] . ')';
            $tone = 'warn';
        }

        return response()->json(['message' => $msg, 'tone' => $tone, 'deal' => $row, 'previous_stage_id' => $fromId, 'wip' => $wip]);
    }

    public function close(Request $request): JsonResponse
    {
        $reasons = array_values(config('deals.lost_reasons', []));
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'result' => ['required', Rule::in(['won', 'lost'])],
            'lost_reason' => ['nullable', 'required_if:result,lost', 'string', Rule::in($reasons)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'lost_reason.required_if' => 'Elige el motivo de pérdida.',
            'lost_reason.in' => 'El motivo de pérdida no está en la lista.',
        ]);
        $won = $data['result'] === 'won';
        $user = $this->user($request);

        $deals = $this->dealsFor($data['ids'])->where('status', 'open');
        $previous = [];
        DB::transaction(function () use ($deals, $data, $won, $user, &$previous) {
            foreach ($deals as $deal) {
                $previous[$deal->id] = (int) $deal->pipeline_stage_id;
                $attrs = ['status' => $data['result']];
                if (! $won) {
                    $attrs['lost_reason'] = $data['lost_reason'];
                }
                if (filled($data['notes'] ?? null)) {
                    $line = '[' . now()->format('d/m/Y') . '] ' . ($won ? 'Ganado' : 'Perdido') . ': ' . trim($data['notes']);
                    $attrs['notes'] = trim(($deal->notes ? $deal->notes . "\n" : '') . $line);
                }
                $this->deals->update($deal, $attrs, $user);
            }
        });

        $n = $deals->count();
        $what = $n === 1 ? $deals->first()->folio : $n . ' negocios';
        if ($n === 0) {
            $msg = 'No había negocios abiertos para cerrar en la selección.';
        } elseif ($won) {
            $sum = $deals->sum(fn ($d) => max(0, (float) $d->amount));
            $msg = $what . ' marcado' . ($n === 1 ? '' : 's') . ' como ganado' . ($n === 1 ? '' : 's') . ' · ' . self::money($sum) . ' suma a Ganados de ' . ListController::MONTHS[now()->month - 1];
        } else {
            $msg = $what . ' marcado' . ($n === 1 ? '' : 's') . ' como perdido' . ($n === 1 ? '' : 's') . ' · motivo: ' . $data['lost_reason'];
        }

        return response()->json([
            'message' => $msg, 'tone' => $n ? ($won ? 'ok' : 'warn') : 'info', 'closed' => $n,
            'skipped' => count($data['ids']) - $n, 'previous' => (object) $previous,
            'deals' => $deals->map(fn ($d) => $this->row($d->id))->values(),
        ]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['move_stage', 'assign_owner', 'add_tag', 'remove_tag'])],
            'stage_id' => ['required_if:action,move_stage', 'nullable', 'integer'],
            // assign_owner: owner_id null quita el responsable (lo usa «Deshacer» de una asignación).
            'owner_id' => ['present_if:action,assign_owner', 'nullable', 'integer', 'exists:users,id'],
            'tag_id' => ['required_if:action,add_tag,remove_tag', 'nullable', 'integer', 'exists:tags,id'],
        ]);
        $user = $this->user($request);
        $deals = $this->dealsFor($data['ids']);
        $previous = [];
        $tone = 'ok';

        switch ($data['action']) {
            case 'move_stage':
                $to = PipelineStage::find($data['stage_id']);
                if (! $to || $to->is_won || $to->is_lost) {
                    return $this->fail('Elige una etapa abierta; para cerrar usa «Ganados» o «Perdidos».', 'stage_id');
                }
                $moved = [];
                $blocked = [];
                $fieldsMissing = [];
                DB::transaction(function () use ($deals, $to, $user, &$moved, &$blocked, &$fieldsMissing, &$previous) {
                    foreach ($deals as $deal) {
                        if ($deal->status !== 'open' || (int) $deal->pipeline_id !== (int) $to->pipeline_id || (int) $deal->pipeline_stage_id === (int) $to->id) {
                            continue;
                        }
                        if ($missing = $this->missingFields($deal, $to)) {
                            $blocked[] = $deal->folio;
                            $fieldsMissing = array_unique(array_merge($fieldsMissing, $missing));
                            continue;
                        }
                        $previous[$deal->id] = (int) $deal->pipeline_stage_id;
                        $this->deals->moveStage($deal, $to, $user);
                        $moved[] = $deal;
                    }
                });
                $n = count($moved);
                if (! $n && $blocked) {
                    return $this->fail('No se movió ' . implode(', ', $blocked) . ' a «' . $to->name . '»: la etapa exige el campo ' . implode(', ', $fieldsMissing) . '. Captúralo en la ficha y vuelve a intentarlo.', 'stage_id');
                }
                $msg = $n === 1 ? $moved[0]->folio . ' pasó a «' . $to->name . '»' : $n . ' negocios pasaron a «' . $to->name . '»';
                $wip = $this->wip($to);
                if ($wip['over']) {
                    $msg .= ' · «' . $to->name . '» rebasa su límite WIP (' . $wip['count'] . '/' . $wip['limit'] . ')';
                    $tone = 'warn';
                }
                if ($blocked) {
                    $msg .= ' · sin mover ' . implode(', ', $blocked) . ': falta ' . implode(', ', $fieldsMissing);
                    $tone = 'warn';
                }
                $affected = $moved;
                break;

            case 'assign_owner':
                $owner = ! empty($data['owner_id']) ? User::find($data['owner_id']) : null;
                DB::transaction(function () use ($deals, $owner, &$previous) {
                    foreach ($deals as $deal) {
                        $previous[$deal->id] = $deal->owner_id;
                        $deal->update(['owner_id' => $owner?->id]);
                    }
                });
                $n = $deals->count();
                $msg = ($n === 1 ? '1 negocio' : $n . ' negocios') . ($owner
                    ? ($n === 1 ? ' asignado' : ' asignados') . ' a ' . trim($owner->first_name . ' ' . $owner->last_name)
                    : ' sin responsable');
                $affected = $deals->all();
                break;

            default: // add_tag | remove_tag
                $tag = \App\Models\Tag::find($data['tag_id']);
                DB::transaction(function () use ($deals, $tag, $data) {
                    foreach ($deals as $deal) {
                        $data['action'] === 'add_tag' ? $deal->tags()->syncWithoutDetaching([$tag->id]) : $deal->tags()->detach($tag->id);
                    }
                });
                $n = $deals->count();
                $msg = ($data['action'] === 'add_tag' ? 'Etiqueta «' . $tag->name . '» agregada a ' : 'Etiqueta «' . $tag->name . '» quitada de ') . ($n === 1 ? '1 negocio' : $n . ' negocios');
                $affected = $deals->all();
        }

        return response()->json([
            'message' => $msg, 'tone' => $tone, 'affected' => count($affected), 'previous' => (object) $previous,
            'deals' => collect($affected)->map(fn ($d) => $this->row($d->id))->values(),
        ]);
    }

    // ── Internos ───────────────────────────────────────────────────────────

    private function findDeal(int $id): Deal
    {
        $deal = Deal::query()->with(['pipeline:id,name,channel'])->findOrFail($id);
        abort_unless($deal->pipeline && $deal->pipeline->channel === Pipeline::CHANNEL_DEALS, 404);

        return $deal;
    }

    private function dealsFor(array $ids)
    {
        return Deal::query()->whereIn('id', array_map('intval', $ids))
            ->whereHas('pipeline', fn ($q) => $q->where('channel', Pipeline::CHANNEL_DEALS))
            ->orderBy('id')->get();
    }

    /**
     * Campos que la etapa exige (required_fields) y el negocio no tiene. A diferencia de DealService
     * (que solo revisa null), el monto en 0 cuenta como faltante: deals.amount nunca es null.
     */
    private function missingFields(Deal $deal, PipelineStage $to): array
    {
        $out = [];
        foreach ((array) ($to->required_fields ?? []) as $f) {
            $v = $deal->getAttribute($f);
            $empty = $v === null || (is_string($v) && trim($v) === '') || ($f === 'amount' && (float) $v <= 0);
            if ($empty) {
                $out[] = ListController::FIELD_LABELS[$f] ?? $f;
            }
        }

        return $out;
    }

    private function wip(PipelineStage $s): array
    {
        $count = Deal::query()->where('pipeline_stage_id', $s->id)->where('status', 'open')->count();
        $limit = $s->wip_limit !== null ? (int) $s->wip_limit : null;

        return ['count' => $count, 'limit' => $limit, 'over' => $limit !== null && $limit > 0 && $count > $limit];
    }

    private function row(int $id): array
    {
        return DealRow::make(DealRow::query()->whereKey($id)->firstOrFail());
    }

    private function fail(string $message, string $field = 'to_stage_id'): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    private function user(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }

    public static function money($n): string
    {
        return '$' . number_format(round((float) $n), 0, '.', ',');
    }
}
