<?php

namespace App\Console\Commands;

use App\Models\ExportRun;
use App\Models\ImportBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Productos v2 · fase 6. Borra los archivos de exportación con más de 7 días
 * (y su fila del historial) y las instantáneas de «Deshacer importación» con
 * más de 7 días (ya no se pueden deshacer: el plazo es de 15 minutos).
 */
class PurgeExports extends Command
{
    protected $signature = 'exports:purge';

    protected $description = 'Borra exportaciones de Productos con más de 7 días y lotes de importación viejos';

    public function handle(): int
    {
        $limit = now()->subDays(ExportRun::KEEP_DAYS);
        $runs = 0;
        if (Schema::hasTable('export_runs')) {
            ExportRun::where('created_at', '<', $limit)->chunkById(200, function ($chunk) use (&$runs) {
                foreach ($chunk as $run) {
                    if ($run->file_path) {
                        Storage::disk('local')->delete($run->file_path);
                    }
                    $run->delete();
                    $runs++;
                }
            });
        }

        $batches = Schema::hasTable('import_batches')
            ? ImportBatch::where('created_at', '<', $limit)->delete()
            : 0;

        $this->info("Exportaciones borradas: {$runs}. Lotes de importación borrados: {$batches}.");

        return self::SUCCESS;
    }
}
