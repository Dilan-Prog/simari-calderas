<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DealService
{
    /**
     * Crea un Deal. Si no viene pipeline_stage_id pero sí pipeline_id, usa
     * la primera etapa (order más bajo) del pipeline como default. Escribe
     * también el registro inicial en deal_stage_history.
     *
     * $movedAt (opcional): hora real del alta (p. ej. hecha sin internet en la
     * app móvil y sincronizada después). Sin él se usa now(), como siempre.
     */
    public function create(array $data, ?\DateTimeInterface $movedAt = null): Deal
    {
        return DB::transaction(function () use ($data, $movedAt) {
            if (empty($data['pipeline_stage_id']) && !empty($data['pipeline_id'])) {
                $firstStage = PipelineStage::where('pipeline_id', $data['pipeline_id'])
                    ->orderBy('order')
                    ->first();

                if ($firstStage) {
                    $data['pipeline_stage_id'] = $firstStage->id;
                }
            }

            $deal = Deal::create($data);

            DealStageHistory::create([
                'deal_id'       => $deal->id,
                'from_stage_id' => null,
                'to_stage_id'   => $deal->pipeline_stage_id,
                // moved_by tiene FK a `users` -- auth()->id() a secas asume
                // que el principal autenticado siempre es un App\Models\User
                // de sesión web. Desde la API de integraciones (Fase 3, N8N)
                // el principal es un App\Models\ApiClient (auth:sanctum hace
                // Auth::shouldUse('sanctum'), así que auth()->id() ya no
                // resuelve al guard 'web'); guardar su id aquí violaría la FK
                // (o peor, se lo atribuiría por coincidencia numérica a un
                // User real). Mismo criterio que
                // App\Traits\LogsActivity::resolvePerformedByUserId().
                'moved_by'      => auth()->user() instanceof User ? auth()->id() : null,
                'moved_at'      => $movedAt ? Carbon::instance($movedAt) : now(),
            ]);

            return $deal;
        });
    }

    /**
     * Actualiza campos del deal. No permite cambiar pipeline_stage_id aquí
     * — eso es responsabilidad de moveStage().
     */
    public function update(Deal $deal, array $data, ?User $user = null): Deal
    {
        unset($data['pipeline_stage_id']);

        // Negocios v2 (fase 0, D5): cambiar de pipeline o de estado ya no deja Etapa y Estado
        // contradiciéndose ni se salta el historial: se resuelve como un movimiento de etapa.
        $targetStage = null;
        $newPipelineId = array_key_exists('pipeline_id', $data) && $data['pipeline_id'] !== null ? (int) $data['pipeline_id'] : null;
        $newStatus = array_key_exists('status', $data) ? $data['status'] : null;
        $pipelineId = $newPipelineId ?? (int) $deal->pipeline_id;

        if ($newStatus !== null && $newStatus !== $deal->status) {
            $targetStage = $this->stageForStatus($pipelineId, $newStatus);
        } elseif ($newPipelineId !== null && $newPipelineId !== (int) $deal->pipeline_id) {
            $targetStage = $this->stageForStatus($pipelineId, $deal->status ?: 'open')
                ?? PipelineStage::where('pipeline_id', $pipelineId)->orderBy('order')->first();
        }

        return DB::transaction(function () use ($deal, $data, $targetStage, $user) {
            if ($targetStage) {
                unset($data['pipeline_id']);
                $status = $data['status'] ?? null;
                unset($data['status']);
                $deal->fill($data);
                $this->moveStage($deal, $targetStage, $user ?? (auth()->user() instanceof User ? auth()->user() : null));
                // Pipeline sin etapa de cierre del tipo pedido: el estado se guarda igual que antes.
                if ($status !== null && $deal->status !== $status) {
                    $deal->update(['status' => $status]);
                }

                return $deal;
            }

            $deal->update($data);

            return $deal;
        });
    }

    /** Etapa del pipeline que corresponde a un estado: ganada, perdida o la primera abierta. */
    public function stageForStatus(int $pipelineId, string $status): ?PipelineStage
    {
        $q = PipelineStage::where('pipeline_id', $pipelineId)->orderBy('order');

        return match ($status) {
            'won'  => $q->where('is_won', true)->first(),
            'lost' => $q->where('is_lost', true)->first(),
            default => $q->where('is_won', false)->where('is_lost', false)->first(),
        };
    }

    /**
     * Mueve el deal a una nueva etapa, validando required_fields, calculando
     * la duración en la etapa anterior y registrando el historial.
     *
     * $movedAt (opcional): hora real del movimiento (p. ej. hecho sin internet
     * en la app móvil y sincronizado después). Sin él se usa now(), como
     * siempre. Nunca queda antes del último movimiento registrado, para que el
     * historial y las duraciones no salgan desordenados.
     */
    public function moveStage(Deal $deal, PipelineStage $toStage, ?User $user = null, ?\DateTimeInterface $movedAt = null): Deal
    {
        return DB::transaction(function () use ($deal, $toStage, $user, $movedAt) {
            if (!empty($toStage->required_fields)) {
                $missing = [];

                foreach ($toStage->required_fields as $field) {
                    if (!array_key_exists($field, $deal->getAttributes()) || is_null($deal->{$field})) {
                        $missing[] = $field;
                    }
                }

                if (!empty($missing)) {
                    throw ValidationException::withMessages([
                        'pipeline_stage_id' => 'Faltan los siguientes campos antes de mover a esta etapa: ' . implode(', ', $missing) . '.',
                    ]);
                }
            }

            $fromStageId = $deal->pipeline_stage_id;

            $lastHistory = DealStageHistory::where('deal_id', $deal->id)
                ->orderByDesc('moved_at')
                ->first();

            $at = $movedAt ? Carbon::instance($movedAt) : now();
            if ($movedAt && $lastHistory?->moved_at && $at->lt($lastHistory->moved_at)) {
                $at = Carbon::instance($lastHistory->moved_at);
            }

            $durationInPreviousStageSeconds = null;
            if ($lastHistory) {
                $durationInPreviousStageSeconds = $at->diffInSeconds($lastHistory->moved_at);
            }

            DealStageHistory::create([
                'deal_id'                              => $deal->id,
                'from_stage_id'                         => $fromStageId,
                'to_stage_id'                            => $toStage->id,
                'moved_by'                               => $user?->id,
                'moved_at'                               => $at,
                'duration_in_previous_stage_seconds'    => $durationInPreviousStageSeconds,
            ]);

            $deal->pipeline_stage_id = $toStage->id;
            // Una etapa de otro pipeline también cambia el pipeline (Etapa y Pipeline nunca se contradicen).
            $deal->pipeline_id = $toStage->pipeline_id;

            if ($toStage->is_won) {
                $deal->status = 'won';
                $deal->closed_at = $at;
            } elseif ($toStage->is_lost) {
                $deal->status = 'lost';
                $deal->closed_at = $at;
            } elseif (in_array($deal->status, ['won', 'lost'], true)) {
                // Salir de una etapa de cierre reabre el negocio.
                $deal->status = 'open';
                $deal->closed_at = null;
            }

            // TODO Fase 2: aquí se disparará el trigger de automatizaciones
            // (workflow events) asociado al cambio de etapa.

            $deal->save();

            return $deal;
        });
    }
}
