<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Miembros manuales de una audiencia personalizada (Audience::TYPE_MANUAL), tabla audience_members.
 * Las audiencias dinámicas (por reglas) calculan sus miembros al vuelo y no aceptan miembros a mano.
 *
 * Contrato usado por el Inbox v2 («Agregar a audiencia…») y por Audiencias v2: no cambiar la firma.
 */
class AudienceMembership
{
    /**
     * Agrega leads a una audiencia personalizada.
     *
     * @param  array  $leadIds  ids de leads (se ignoran los repetidos, vacíos y los que no existen)
     * @param  string $source   inbox_entrada | inbox_correo | audiencias (ver AudienceMember::SOURCES)
     * @return array{added:int, already:int, skipped:int}
     *
     * @throws \DomainException si la audiencia no es personalizada manual
     */
    public static function add(Audience $a, array $leadIds, string $source, ?User $by): array
    {
        if (!$a->isManual()) {
            throw new \DomainException('Las audiencias dinámicas no aceptan miembros a mano');
        }

        $ids = [];
        $skipped = 0;
        foreach ($leadIds as $raw) {
            $id = is_numeric($raw) ? (int) $raw : 0;
            if ($id <= 0) {
                $skipped++;
                continue;
            }
            if (isset($ids[$id])) {
                continue; // repetido en la misma petición: no cuenta
            }
            $ids[$id] = true;
        }
        $ids = array_keys($ids);

        if (!$ids) {
            return ['added' => 0, 'already' => 0, 'skipped' => $skipped];
        }

        if (!array_key_exists($source, AudienceMember::SOURCES)) {
            $source = 'audiencias';
        }

        $existing = Lead::query()->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $skipped += count($ids) - count($existing);

        $already = AudienceMember::query()
            ->where('audience_id', $a->id)
            ->whereIn('lead_id', $existing)
            ->pluck('lead_id')->map(fn ($v) => (int) $v)->all();

        $new = array_values(array_diff($existing, $already));
        $added = 0;
        if ($new) {
            $now = now();
            $rows = array_map(fn ($leadId) => [
                'audience_id' => $a->id,
                'lead_id'     => $leadId,
                'source'      => $source,
                'added_by'    => $by ? $by->id : null,
                'created_at'  => $now,
                'updated_at'  => $now,
            ], $new);
            DB::transaction(function () use ($rows, &$added) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    // insertOrIgnore: si otra petición agregó el mismo lead en paralelo, la llave única lo descarta.
                    $added += DB::table('audience_members')->insertOrIgnore($chunk);
                }
            });
        }

        $alreadyCount = count($already) + (count($new) - $added);
        if ($added > 0) {
            static::touched($a);
        }

        return ['added' => $added, 'already' => $alreadyCount, 'skipped' => $skipped];
    }

    /**
     * Quita leads de una audiencia personalizada. Devuelve cuántos se quitaron.
     * En una audiencia dinámica no hay miembros manuales: devuelve 0.
     */
    public static function remove(Audience $a, array $leadIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn ($v) => is_numeric($v) ? (int) $v : 0,
            $leadIds
        ), fn ($v) => $v > 0)));
        if (!$ids || !$a->isManual()) {
            return 0;
        }

        $removed = AudienceMember::query()->where('audience_id', $a->id)->whereIn('lead_id', $ids)->delete();
        if ($removed > 0) {
            static::touched($a);
        }

        return (int) $removed;
    }

    /** Recalcula el conteo guardado y limpia el caché del conteo tras cambiar los miembros. */
    protected static function touched(Audience $a): void
    {
        Cache::forget('audiences.count.' . $a->id . '.' . $a->specHash());
        $count = AudienceMember::query()->where('audience_id', $a->id)->count();
        $a->forceFill(['last_count' => $count, 'last_computed_at' => now()])->saveQuietly();
    }
}
