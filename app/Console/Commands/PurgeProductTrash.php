<?php

namespace App\Console\Commands;

use App\Models\Products;
use App\Models\SystemLog;
use App\Services\Products\ProductDependencies;
use App\Services\Products\ProductTrash;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Borra en definitivo los productos que llevan más de 30 días en la papelera (vista SAP, fase 6).
 * Los que ahora tienen bloqueos (algún documento empezó a usarlos) se quedan y se anota por qué.
 */
class PurgeProductTrash extends Command
{
    protected $signature = 'products:purge-trash {--days=30 : Días en la papelera antes de borrar} {--dry-run : Solo muestra qué se borraría}';

    protected $description = 'Borra definitivamente los productos que llevan más de 30 días en la papelera';

    public function handle(ProductTrash $trash, ProductDependencies $dependencies): int
    {
        $days = max(1, (int) $this->option('days'));
        $dry = (bool) $this->option('dry-run');

        $ids = Products::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $purged = 0;
        $skipped = 0;
        foreach (array_chunk($ids, 100) as $chunk) {
            foreach ($dependencies->forIds($chunk, true) as $entry) {
                if (! $entry['deletable']) {
                    $skipped++;
                    $reason = collect($entry['blockers'])->pluck('label')->implode(', ');
                    $this->line("Omitido {$entry['sku']}: {$reason}");
                    if (! $dry) {
                        Log::info('products:purge-trash omitió un producto con bloqueos', ['id' => $entry['id'], 'blockers' => $reason]);
                        SystemLog::create([
                            'entity_type'  => 'product',
                            'entity_id'    => $entry['id'],
                            'action'       => 'purge_skipped',
                            'source'       => 'sistema',
                            'description'  => 'La purga de la papelera lo omitió: ' . $reason . '.',
                            'performed_at' => now(),
                        ]);
                    }
                    continue;
                }
                if ($dry) {
                    $this->line("Se borraría {$entry['sku']}");
                    $purged++;
                    continue;
                }
                $product = Products::onlyTrashed()->find($entry['id']);
                if (! $product) {
                    continue;
                }
                try {
                    $trash->purge($product);
                    $purged++;
                } catch (\Throwable $e) {
                    $skipped++;
                    report($e);
                }
            }
        }

        $this->info(($dry ? 'Se borrarían ' : 'Borrados: ') . $purged . ' · omitidos: ' . $skipped);

        return self::SUCCESS;
    }
}
