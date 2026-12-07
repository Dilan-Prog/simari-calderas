<?php

namespace App\Console\Commands;

use App\Support\Mail\LegacyInboxSettings;
use Illuminate\Console\Command;

/**
 * Crea el primer buzón de la Gestión de correos (EmailAccount) a partir del
 * "Buzón de la bandeja de leads" guardado en settings (mail.inbox.*), con los
 * servidores de Hostinger. Idempotente: si ya hay un buzón, no hace nada.
 */
class MailImportLegacySettings extends Command
{
    protected $signature = 'mail:import-legacy-settings';

    protected $description = 'Crea el buzón IMAP de Gestión de correos con los datos del buzón de leads (mail.inbox.*), si aún no existe';

    public function handle(): int
    {
        $result = LegacyInboxSettings::import();

        if ($result['status'] === 'missing') {
            $this->error($result['message']);

            return self::FAILURE;
        }

        if ($result['status'] === 'exists') {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $account = $result['account'];
        $this->info($result['message']);
        $this->line("  IMAP: {$account->imap_host}:{$account->imap_port} ({$account->imap_encryption})");
        $this->line("  SMTP: {$account->smtp_host}:{$account->smtp_port} ({$account->smtp_encryption})");
        $this->line('  Modo de recepción: N8N · historial: ' . ($account->import_days ? 'últimos ' . $account->import_days . ' días' : 'todo') . '.');
        $this->line('  Revísalo en Integraciones > Correo (buzón IMAP) y pulsa «Probar conexión».');

        return self::SUCCESS;
    }
}
