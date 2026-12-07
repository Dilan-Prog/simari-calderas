<?php

namespace App\Console\Commands;

use App\Models\WhatsappAccount;
use App\Services\WhatsappBaileysService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Mantiene despierto el servicio de WhatsApp QR (whatsapp-qr-service/).
 *
 * Hostinger (Web Apps de Node.js) apaga la app cuando pasa 300 s sin recibir una
 * petición HTTP ("lsnode: no request in 300 seconds, exit"), y al apagarse se caen
 * las sesiones de WhatsApp. Este comando corre cada minuto desde el scheduler y
 * llama a GET /health (respuesta inmediata, no toca las sesiones), así nunca llega
 * a los 5 minutos sin actividad.
 */
class WhatsappQrKeepalive extends Command
{
    protected $signature = 'whatsapp-qr:keepalive';

    protected $description = 'Hace ping al servicio de WhatsApp QR para que el hosting no lo apague por inactividad';

    public function handle(WhatsappBaileysService $qr): int
    {
        if (blank(config('services.whatsapp_qr.url'))) {
            return self::SUCCESS; // sin servicio QR configurado no hay nada que mantener
        }

        $health = $qr->health();

        if (! $health['ok']) {
            // Un aviso por hora como mucho: si el servicio está caído no se llena el log cada minuto.
            if (Cache::add('whatsapp-qr:keepalive:warned', true, 3600)) {
                Log::warning('whatsapp-qr:keepalive: el servicio de WhatsApp QR no respondió', ['message' => $health['message']]);
            }
            $this->warn((string) $health['message']);

            return self::FAILURE;
        }

        Cache::forget('whatsapp-qr:keepalive:warned');

        $this->healSessions($qr);

        return self::SUCCESS;
    }

    /**
     * Sincroniza el estado guardado con el real y retoma sesiones caídas.
     *
     * El panel muestra session_status de la BD; si el servicio Node se reinició o agotó sus
     * reintentos, la BD podía seguir diciendo «Conectado» mientras los envíos fallaban
     * ("La sesión no está conectada"). Aquí se consulta el estado real de cada cuenta QR
     * activa y, si está caída pero tiene la vinculación guardada, se retoma (sin pedir QR).
     * Un intento de retomar por cuenta cada 5 minutos como mucho.
     */
    private function healSessions(WhatsappBaileysService $qr): void
    {
        $accounts = WhatsappAccount::qr()
            ->where('is_active', true)
            ->whereNotNull('session_id')
            ->whereIn('session_status', ['connected', 'disconnected'])
            ->get();

        foreach ($accounts as $account) {
            try {
                $live = $qr->sessionStatus($account); // también guarda el estado real en la BD
                if (! $live['reachable'] || $live['status'] !== 'disconnected' || ($live['has_credentials'] ?? null) !== true) {
                    continue;
                }
                if (! Cache::add('whatsapp-qr:resume:' . $account->id, true, 300)) {
                    continue;
                }
                $result = $qr->startSession($account->fresh());
                Log::info('whatsapp-qr:keepalive: sesión retomada', ['account_id' => $account->id, 'status' => $result['status']]);
            } catch (\Throwable $e) {
                Log::warning('whatsapp-qr:keepalive: no se pudo revisar la sesión', ['account_id' => $account->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
