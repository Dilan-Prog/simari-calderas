<?php

namespace App\Support\LogisticsV2;

use App\Models\SystemLog;
use App\Models\User;
use App\Support\SapDate;

/**
 * Pestaña «Historial» de las fichas («Desde Auditoría»): una línea por movimiento de system_logs de la entidad.
 * $labels = columna => etiqueta visible; $noun = «la categoría», «la marca»…
 */
class History
{
    public static function timeline(string $entity, int $id, array $labels, string $noun): array
    {
        $logs = SystemLog::where('entity_type', $entity)->where('entity_id', $id)->orderByDesc('performed_at')->orderByDesc('id')->limit(100)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $logs->map(function ($l) use ($users, $labels, $noun) {
            $u = $users[$l->performed_by_user_id] ?? null;
            $what = match ($l->action) {
                'created' => 'Creó ' . $noun,
                'deleted' => 'Eliminó ' . $noun,
                default => self::describe((array) ($l->new_value ?? []), $labels, $noun),
            };

            return [SapDate::dt($l->performed_at), $u ? Grid::userName($u) : 'Sistema', $what, $l->action === 'created' ? '#15803d' : '#2563eb'];
        })->all();
    }

    private static function describe(array $new, array $labels, string $noun): string
    {
        $keys = array_values(array_intersect(array_keys($labels), array_keys($new)));
        if ($keys === ['is_active']) {
            return (! empty($new['is_active']) ? 'Activó ' : 'Desactivó ') . $noun;
        }
        if (! $keys) {
            return 'Actualizó ' . $noun;
        }
        $names = array_map(fn ($k) => $labels[$k], $keys);

        return 'Cambió ' . (count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : $names[0]);
    }
}
