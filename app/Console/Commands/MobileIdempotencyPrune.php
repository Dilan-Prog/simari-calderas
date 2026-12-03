<?php

namespace App\Console\Commands;

use App\Models\MobileIdempotencyKey;
use Illuminate\Console\Command;

/**
 * Borra las claves de idempotencia de la app móvil con más de N días
 * (docs/api-movil-escrituras.md § 4). Programado diario en App\Console\Kernel.
 */
class MobileIdempotencyPrune extends Command
{
    protected $signature = 'mobile:idempotency-prune {--days=30 : Antigüedad mínima en días}';

    protected $description = 'Borra las claves de idempotencia de la app móvil más viejas que --days (30)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $total = 0;
        do {
            $deleted = MobileIdempotencyKey::query()
                ->where('created_at', '<', now()->subDays($days))
                ->limit(1000)
                ->delete();
            $total += $deleted;
        } while ($deleted > 0);

        $this->info("Claves de idempotencia borradas: {$total}.");

        return self::SUCCESS;
    }
}
