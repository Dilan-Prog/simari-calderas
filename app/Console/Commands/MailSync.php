<?php

namespace App\Console\Commands;

use App\Models\Mail\EmailAccount;
use App\Services\Mail\MailSyncService;
use Illuminate\Console\Command;

/**
 * Sincroniza los buzones IMAP (Gestión de correos).
 *
 * Programado cada minuto (Kernel) con withoutOverlapping: cada corrida importa
 * hasta --max correos nuevos por carpeta (los más recientes primero), así la
 * importación inicial de un buzón grande avanza por tandas sin bloquear nada.
 *
 *   php artisan mail:sync                 # cuentas activas con sincronización habilitada
 *   php artisan mail:sync --account=1     # solo esa cuenta (aunque esté pausada)
 *   php artisan mail:sync --full          # ignora last_uid / import_days (no duplica)
 */
class MailSync extends Command
{
    protected $signature = 'mail:sync {--account= : ID de la cuenta} {--max=200 : Correos nuevos por carpeta en esta corrida} {--full : Revisar todo el buzón (ignora last_uid e import_days; no duplica)}';

    protected $description = 'Sincroniza los buzones de correo por IMAP (carpetas, correos nuevos, flags y borrados)';

    public function handle(MailSyncService $sync): int
    {
        $query = EmailAccount::query()->orderBy('id');
        if ($id = $this->option('account')) {
            $query->whereKey((int) $id);
        } else {
            $query->where('is_active', true)->where('sync_enabled', true);
        }
        $accounts = $query->get();
        if ($accounts->isEmpty()) {
            $this->line('No hay buzones para sincronizar.');

            return self::SUCCESS;
        }

        $max = max(1, (int) $this->option('max'));
        $sync->setFull((bool) $this->option('full'));
        $status = self::SUCCESS;

        foreach ($accounts as $account) {
            $t = microtime(true);
            $r = $sync->syncAccount($account, $max);
            $this->info(sprintf(
                '%s: %d carpetas, %d nuevos, %d actualizados, %d pendientes, %d errores (%.1f s)',
                $account->email, $r['folders'], $r['imported'], $r['updated'], $r['remaining'] ?? 0, count($r['errors']), microtime(true) - $t
            ));
            foreach (array_slice($r['errors'], 0, 20) as $e) {
                $this->warn('  - ' . $e);
            }
            if ($r['errors'] && $r['folders'] === 0) {
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
