<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Models\Pipeline;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Historial de un pipeline (pestaña «Historial», «Desde Auditoría»): system_logs con entity_type 'pipeline'
 * (el pipeline) y 'pipeline_stage' (sus etapas; las borradas se encuentran por el pipeline_id guardado en
 * old_value/new_value). Cada movimiento se describe en una frase como la línea de tiempo del diseño.
 */
class PipelineHistory
{
    public static function items(Pipeline $pipeline, int $limit = 200): array
    {
        $stageIds = $pipeline->stages()->pluck('id')->all();

        $logs = SystemLog::query()
            ->where(function ($q) use ($pipeline, $stageIds) {
                $q->where(fn ($w) => $w->where('entity_type', 'pipeline')->where('entity_id', $pipeline->id))
                    ->orWhere(function ($w) use ($pipeline, $stageIds) {
                        $w->where('entity_type', 'pipeline_stage')->where(function ($s) use ($pipeline, $stageIds) {
                            if ($stageIds) {
                                $s->whereIn('entity_id', $stageIds);
                            }
                            $s->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(new_value, '$.pipeline_id')) = ?", [(string) $pipeline->id])
                                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(old_value, '$.pipeline_id')) = ?", [(string) $pipeline->id]);
                        });
                    });
            })
            ->orderByDesc('performed_at')->orderByDesc('id')->limit($limit)->get();

        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $stageNames = self::stageNames($logs);

        $out = [];
        foreach ($logs as $log) {
            foreach (self::describe($log, $stageNames) as [$what, $dot]) {
                $u = $users[$log->performed_by_user_id] ?? null;
                $out[] = [
                    'id' => $log->id,
                    'what' => $what,
                    'dot' => $dot,
                    'who' => $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema',
                    'when' => optional($log->performed_at)->toIso8601String(),
                    'when_label' => $log->performed_at ? self::dateLabel($log->performed_at) : '',
                ];
            }
        }

        return $out;
    }

    /** «03 dic 2026 · 10:42» */
    public static function dateLabel($dt): string
    {
        $m = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $d = \Illuminate\Support\Carbon::parse($dt);

        return $d->format('d') . ' ' . $m[$d->month - 1] . ' ' . $d->format('Y') . ' · ' . $d->format('H:i');
    }

    private static function stageNames(Collection $logs): array
    {
        $names = [];
        foreach ($logs->where('entity_type', 'pipeline_stage')->sortBy('id') as $l) {
            $n = $l->new_value['name'] ?? $l->old_value['name'] ?? null;
            if ($n && ! isset($names[$l->entity_id])) {
                $names[$l->entity_id] = $n;
            }
        }
        // Nombre vigente de las etapas que siguen existiendo.
        foreach (\App\Models\PipelineStage::whereIn('id', $logs->where('entity_type', 'pipeline_stage')->pluck('entity_id')->unique())->get(['id', 'name']) as $s) {
            $names[$s->id] = $names[$s->id] ?? $s->name;
        }

        return $names;
    }

    /** @return list<array{0:string,1:string}> [frase, color del punto] */
    private static function describe(SystemLog $log, array $stageNames): array
    {
        $old = is_array($log->old_value) ? $log->old_value : [];
        $new = is_array($log->new_value) ? $log->new_value : [];
        $gray = '#9ca3af';
        $orange = '#f97316';
        $green = '#16a34a';
        $red = '#dc2626';

        if ($log->entity_type === 'pipeline') {
            if ($log->action === 'created') {
                return [['Creó el pipeline', $green]];
            }
            if ($log->action === 'deleted') {
                return [['Eliminó el pipeline', $red]];
            }
            $out = [];
            if (array_key_exists('name', $new)) {
                $out[] = ['Cambió el nombre a «' . $new['name'] . '»', $orange];
            }
            if (array_key_exists('is_active', $new)) {
                $out[] = [$new['is_active'] ? 'Activó el pipeline' : 'Desactivó el pipeline', $new['is_active'] ? $green : $gray];
            }
            if (array_key_exists('is_default', $new)) {
                $out[] = [$new['is_default'] ? 'Lo marcó como predeterminado' : 'Dejó de ser el predeterminado', $orange];
            }

            return $out ?: [['Actualizó el pipeline', $gray]];
        }

        $name = $new['name'] ?? $old['name'] ?? ($stageNames[$log->entity_id] ?? 'Etapa');
        if ($log->action === 'created') {
            return [['Agregó la etapa «' . $name . '»', $green]];
        }
        if ($log->action === 'deleted') {
            return [['Quitó la etapa «' . ($old['name'] ?? $name) . '»', $red]];
        }
        $cur = $stageNames[$log->entity_id] ?? $name;
        $out = [];
        if (array_key_exists('name', $new)) {
            $out[] = ['Renombró la etapa «' . ($old['name'] ?? '') . '» a «' . $new['name'] . '»', $orange];
            $cur = $new['name'];
        }
        if (array_key_exists('probability', $new)) {
            $out[] = ['Cambió la probabilidad de «' . $cur . '» a ' . (int) $new['probability'] . ' %', $orange];
        }
        if (array_key_exists('wip_limit', $new)) {
            $out[] = [$new['wip_limit'] ? 'Puso límite WIP de ' . (int) $new['wip_limit'] . ' en «' . $cur . '»' : 'Quitó el límite WIP de «' . $cur . '»', $orange];
        }
        if (array_key_exists('is_won', $new) || array_key_exists('is_lost', $new)) {
            $kind = ! empty($new['is_won']) ? 'Ganada' : (! empty($new['is_lost']) ? 'Perdida' : 'Abierta');
            $out[] = ['Cambió el tipo de cierre de «' . $cur . '» a ' . $kind, $orange];
        }
        if (array_key_exists('required_fields', $new)) {
            $f = self::fields($new['required_fields']);
            $out[] = [$f ? 'Exige ' . $f . ' para entrar a «' . $cur . '»' : 'Quitó los campos obligatorios de «' . $cur . '»', $orange];
        }

        return $out ?: [['Actualizó la etapa «' . $cur . '»', $gray]];
    }

    private static function fields($v): string
    {
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        $labels = array_map(fn ($k) => PipelineCatalog::REQUIRED_FIELDS[$k] ?? $k, (array) $v);

        return implode(', ', $labels);
    }
}
