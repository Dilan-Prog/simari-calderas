<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Customer;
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
        return static::insert($a, Lead::class, 'lead_id', $leadIds, $source, $by);
    }

    /** Igual que add(), con clientes. */
    public static function addCustomers(Audience $a, array $customerIds, string $source, ?User $by): array
    {
        return static::insert($a, Customer::class, 'customer_id', $customerIds, $source, $by);
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private static function insert(Audience $a, string $model, string $column, array $rawIds, string $source, ?User $by): array
    {
        if (!$a->isManual()) {
            throw new \DomainException('Las audiencias dinámicas no aceptan miembros a mano');
        }

        $ids = [];
        $skipped = 0;
        foreach ($rawIds as $raw) {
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

        $existing = $model::query()->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $skipped += count($ids) - count($existing);

        $already = AudienceMember::query()
            ->where('audience_id', $a->id)
            ->whereIn($column, $existing)
            ->pluck($column)->map(fn ($v) => (int) $v)->all();

        $new = array_values(array_diff($existing, $already));
        $added = 0;
        if ($new) {
            $now = now();
            $rows = array_map(fn ($id) => [
                'audience_id' => $a->id,
                $column       => $id,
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
        return static::delete($a, 'lead_id', $leadIds);
    }

    public static function removeCustomers(Audience $a, array $customerIds): int
    {
        return AudienceMember::supportsCustomers() ? static::delete($a, 'customer_id', $customerIds) : 0;
    }

    /**
     * Agrega y quita al cliente de audiencias personalizadas. Al quitar salen también sus leads: son la misma persona.
     * Las que ya no existen o se arman con reglas se ignoran.
     */
    public static function changeCustomer(int $customerId, array $addIds, array $removeIds, string $source, ?User $by): void
    {
        $leadIds = Lead::where('customer_id', $customerId)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $add = array_diff($addIds, static::audienceIdsOf($customerId, $leadIds));

        DB::transaction(function () use ($customerId, $add, $removeIds, $leadIds, $source, $by) {
            foreach (Audience::query()->manual()->whereIn('id', array_merge($add, $removeIds))->get() as $a) {
                if (in_array((int) $a->id, $add, true)) {
                    static::addCustomers($a, [$customerId], $source, $by);
                } else {
                    static::remove($a, $leadIds);
                    static::removeCustomers($a, [$customerId]);
                }
            }
        });
    }

    /** @return int[] audiencias personalizadas donde está el cliente o alguno de estos leads */
    public static function audienceIdsOf(?int $customerId, array $leadIds): array
    {
        return AudienceMember::query()->where(function ($q) use ($customerId, $leadIds) {
            $q->whereIn('lead_id', $leadIds);
            if ($customerId && AudienceMember::supportsCustomers()) {
                $q->orWhere('customer_id', $customerId);
            }
        })->distinct()->pluck('audience_id')->map(fn ($v) => (int) $v)->all();
    }

    private static function delete(Audience $a, string $column, array $rawIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn ($v) => is_numeric($v) ? (int) $v : 0,
            $rawIds
        ), fn ($v) => $v > 0)));
        if (!$ids || !$a->isManual()) {
            return 0;
        }

        $removed = AudienceMember::query()->where('audience_id', $a->id)->whereIn($column, $ids)->delete();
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
